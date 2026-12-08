<?php

namespace DaftPlug\Snapshotify\Features\Backup;

use DaftPlug\Snapshotify\Helpers\Utils;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Backup orchestrator.
 *
 * Drives a state machine across multiple HTTP ticks. Each tick advances the
 * work until the per-tick deadline is hit, then returns. After each tick the
 * caller is expected to fire a non-blocking loopback request to keep the
 * chain going server-side.
 *
 * Steps: init → dump_db → scan_files → archive → finalize
 *
 * Concurrency: ticks acquire an exclusive flock on the job lock file. Overlapping
 * loopbacks return immediately without doing work.
 *
 * State is persisted to a random directory under the private storage root.
 */
class Builder {
    const TICK_BUDGET_SECONDS = 20;

    const INLINE_TICK_BUDGET_SECONDS = 8;

    // shorter budget when called from a polling request
    const ARCHIVE_FILES_PER_TICK_BYTES = 67108864;

    // 64MB per tick max
    const FILE_EXTENSION = 'zip';

    const MAX_LOG_ENTRIES = 200;

    protected $backupId;

    protected $tempDir;

    protected $statePath;

    protected $lockPath;

    protected $cancelFlagPath;

    protected $state;

    public function __construct( $backupId ) {
        $this->backupId = (int) $backupId;
        $this->tempDir = Storage::workDir( $this->backupId );
        $this->statePath = $this->tempDir . Storage::STATE_BASENAME;
        $this->lockPath = $this->tempDir . 'tick.php';
        $this->cancelFlagPath = $this->tempDir . 'cancel.flag.php';
    }

    /**
     * @param array $exclusions Exclusion flags. 'excludeCore' doubles as the
     *                          scope switch: absent/false means snapshot the
     *                          whole ABSPATH tree (core + root files), true
     *                          means wp-content only. The remaining flags prune
     *                          within whichever scope that picks.
     */
    public static function start(
        $name,
        array $exclusions,
        $kind = Backuper::KIND_MANUAL,
        $location = 'local'
    ) {
        if ( !class_exists( '\\ZipArchive' ) ) {
            throw new \RuntimeException(esc_html( __( 'PHP ZipArchive extension is required to create backups.', 'snapshotify' ) ));
        }
        Backuper::ensureBackupDir();
        global $wpdb;
        $table = Backuper::tableName();
        $fullSite = empty( $exclusions['excludeCore'] );
        $contents = self::deriveContents( $exclusions );
        $fileName = Storage::generateArchiveFileName( self::sanitizeName( $name ) );
        $kind = ( in_array( $kind, [
            Backuper::KIND_MANUAL,
            Backuper::KIND_AUTOMATIC,
            Backuper::KIND_UPLOADED,
            Backuper::KIND_PRE_UPDATE
        ], true ) ? $kind : Backuper::KIND_MANUAL );
        $location = ( in_array( $location, [
            'local',
            'google-drive',
            'onedrive',
            'dropbox',
            's3',
            'sftp'
        ], true ) ? $location : 'local' );
        // The row carries the TARGET location from the start so the list shows
        // the right destination while the backup is still building/uploading.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inserts a new row into the plugin's custom backup table.
        $wpdb->insert( $table, [
            'name'       => $name,
            'file_name'  => $fileName,
            'size'       => 0,
            'contents'   => wp_json_encode( $contents ),
            'location'   => $location,
            'exclusions' => wp_json_encode( $exclusions ),
            'kind'       => $kind,
            'status'     => 'in_progress',
            'created_at' => current_time( 'mysql', true ),
        ], [
            '%s',
            '%s',
            '%d',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s'
        ] );
        $backupId = (int) $wpdb->insert_id;
        Storage::assignWorkDir( $backupId );
        $builder = new self($backupId);
        $builder->initialize(
            $name,
            $fileName,
            $exclusions,
            $contents,
            $location,
            $fullSite
        );
        return $builder;
    }

    public function backupId() {
        return $this->backupId;
    }

    public function runToken() {
        return $this->state['run_token'] ?? null;
    }

    public function statePayload() {
        return $this->payload();
    }

    public function loadState() {
        if ( !is_file( $this->statePath ) && is_file( $this->tempDir . 'state.json' ) ) {
            $this->statePath = $this->tempDir . 'state.json';
        }
        if ( !is_file( $this->statePath ) ) {
            return null;
        }
        $this->state = ( Storage::readJsonFile( $this->statePath ) ?: [] );
        return $this->state;
    }

    public function logs() {
        $this->loadState();
        return (array) ($this->state['logs'] ?? []);
    }

    protected function saveState() {
        // Defence: re-create the temp dir if something nuked it between ticks
        // (e.g. a stale cancel cleanup that lost a race). Without this guard
        // file_put_contents-style writes silently fail with a "no such file
        // or directory" warning that breaks the JSON response.
        if ( !Utils::ensureDir( $this->tempDir ) ) {
            throw new \RuntimeException(esc_html( 'Cannot create backup temp directory: ' . $this->tempDir ));
        }
        Storage::writeJsonFile( $this->statePath, ( is_array( $this->state ) ? $this->state : [] ) );
    }

    protected function initialize(
        $name,
        $fileName,
        array $exclusions,
        array $contents,
        $location = 'local',
        $fullSite = false
    ) {
        if ( !Utils::ensureDir( $this->tempDir ) ) {
            throw new \RuntimeException(esc_html( 'Cannot create backup temp directory: ' . $this->tempDir ));
        }
        $this->state = [
            'backup_id'       => $this->backupId,
            'name'            => $name,
            'file_name'       => $fileName,
            'location'        => $location,
            'remote_session'  => null,
            'remote_offset'   => 0,
            'remote_attempts' => 0,
            'remote_id'       => null,
            'archive_path'    => $this->tempDir . 'archive.bin.php',
            'final_path'      => Storage::archivePath( $fileName ),
            'sql_path'        => $this->tempDir . 'database.sql.php',
            'list_path'       => $this->tempDir . 'files.list.php',
            'manifest_path'   => $this->tempDir . 'manifest.json.php',
            'exclusions'      => $exclusions,
            'contents'        => $contents,
            'full_site'       => (bool) $fullSite,
            'step'            => 'init',
            'progress'        => 0,
            'message'         => __( 'Initializing backup', 'snapshotify' ),
            'db_state'        => null,
            'scan_state'      => null,
            'archive_offset'  => 0,
            'files_total'     => 0,
            'files_archived'  => 0,
            'files_skipped'   => 0,
            'started_at'      => time(),
            'last_tick_at'    => 0,
            'run_token'       => wp_generate_password( 24, false, false ),
            'logs'            => [],
        ];
        $this->log( __( 'Backup queued', 'snapshotify' ) );
        $this->saveState();
    }

    /**
     * Run one tick. Acquires an exclusive lock; if another worker is already
     * ticking, returns the current state without doing work.
     *
     * @param int|null $budgetSeconds  Override TICK_BUDGET_SECONDS (used by the
     *                                 inline-poll fallback when loopback is
     *                                 broken — keeps the request short).
     */
    public function tick( $budgetSeconds = null ) {
        if ( $this->loadState() === null ) {
            return null;
        }
        if ( !is_file( $this->lockPath ) ) {
            Storage::writeGuarded( $this->lockPath, '' );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Native handle is required for flock(); WP_Filesystem does not expose advisory locks.
        $lock = @fopen( $this->lockPath, 'cb' );
        if ( !$lock ) {
            return $this->payload();
        }
        if ( !@flock( $lock, LOCK_EX | LOCK_NB ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the flock() lock handle opened above.
            fclose( $lock );
            return $this->payload();
        }
        // Re-read state under lock (another worker might have just finished).
        $this->loadState();
        if ( in_array( $this->state['step'], ['done', 'failed', 'cancelled'], true ) ) {
            flock( $lock, LOCK_UN );
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the flock() lock handle opened above.
            fclose( $lock );
            return $this->payload();
        }
        if ( $this->cancelRequested() ) {
            $this->log( __( 'Cancellation requested', 'snapshotify' ) );
            $this->cancel();
            flock( $lock, LOCK_UN );
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the flock() lock handle opened above.
            fclose( $lock );
            return $this->payload();
        }
        $this->state['last_tick_at'] = time();
        $budget = ( $budgetSeconds !== null ? (int) $budgetSeconds : self::TICK_BUDGET_SECONDS );
        $deadline = microtime( true ) + $budget;
        try {
            $this->advance( $deadline );
        } catch ( \Throwable $e ) {
            $this->fail( $e->getMessage() );
            flock( $lock, LOCK_UN );
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the flock() lock handle opened above.
            fclose( $lock );
            return $this->payload();
        }
        $this->saveState();
        flock( $lock, LOCK_UN );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the flock() lock handle opened above.
        fclose( $lock );
        return $this->payload();
    }

    public function requestCancel() {
        if ( !file_exists( $this->statePath ) ) {
            // No state file — backup might have already finished or been removed.
            // Drop any DB row for safety.
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cancelling a missing state removes the matching custom backup row.
            $wpdb->delete( Backuper::tableName(), [
                'id'     => $this->backupId,
                'status' => 'in_progress',
            ], ['%d', '%s'] );
            return true;
        }
        // Touch a separate flag file. Doing this OUTSIDE the lock is safe — the
        // running tick reads the flag at the top of every advance() iteration and
        // can never accidentally overwrite it (it lives in its own file).
        if ( !is_file( $this->cancelFlagPath ) ) {
            Storage::writeGuarded( $this->cancelFlagPath, '1' );
        } else {
            Utils::touchFile( $this->cancelFlagPath );
        }
        // If no tick is currently running, acquire the lock and clean up now so
        // the row disappears immediately even if the loopback is broken.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Native handle is required for flock(); WP_Filesystem does not expose advisory locks.
        $lock = @fopen( $this->lockPath, 'cb' );
        if ( $lock && @flock( $lock, LOCK_EX | LOCK_NB ) ) {
            if ( $this->loadState() !== null && !in_array( $this->state['step'], ['done', 'failed', 'cancelled'], true ) ) {
                $this->log( __( 'Cancellation requested', 'snapshotify' ) );
                $this->cancel();
            }
            flock( $lock, LOCK_UN );
        }
        if ( $lock ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the flock() lock handle opened above.
            fclose( $lock );
        }
        return true;
    }

    protected function cancelRequested() {
        return file_exists( $this->cancelFlagPath );
    }

    protected function cancel() {
        $this->state['step'] = 'cancelled';
        $this->state['message'] = __( 'Backup cancelled', 'snapshotify' );
        $this->log( __( 'Backup cancelled by user', 'snapshotify' ) );
        if ( !empty( $this->state['archive_path'] ) && file_exists( $this->state['archive_path'] ) ) {
            Utils::deleteFile( $this->state['archive_path'] );
        }
        // Cancelled during a remote upload: the archive was already moved to its
        // final path — remove that too, the job as a whole is abandoned.
        if ( ($this->state['step'] ?? '') !== 'done' && !empty( $this->state['final_path'] ) && file_exists( $this->state['final_path'] ) ) {
            Utils::deleteFile( $this->state['final_path'] );
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cancelling deletes the in-progress row from the plugin's custom backup table.
        $wpdb->delete( Backuper::tableName(), [
            'id' => $this->backupId,
        ], ['%d'] );
        $this->saveState();
        $this->cleanupTemp();
    }

    protected function advance( $deadline ) {
        do {
            if ( $this->cancelRequested() ) {
                $this->log( __( 'Cancellation requested', 'snapshotify' ) );
                $this->cancel();
                return;
            }
            switch ( $this->state['step'] ) {
                case 'init':
                    $this->writeManifest();
                    $this->state['step'] = 'dump_db';
                    $this->state['progress'] = 5;
                    $this->state['message'] = __( 'Dumping database', 'snapshotify' );
                    $this->log( $this->state['message'] );
                    break;
                case 'dump_db':
                    if ( !empty( $this->state['exclusions']['excludeDatabase'] ) ) {
                        Storage::writeGuarded( $this->state['sql_path'], '' );
                        $this->state['step'] = 'scan_files';
                        $this->state['progress'] = 25;
                        $this->state['message'] = __( 'Scanning files', 'snapshotify' );
                        $this->log( __( 'Database excluded; skipping dump', 'snapshotify' ) );
                        $this->log( $this->state['message'] );
                        break;
                    }
                    $db = new Database($this->state['sql_path'], (array) $this->state['exclusions']);
                    if ( $this->state['db_state'] === null ) {
                        $this->state['db_state'] = $db->initState();
                    }
                    $this->state['db_state'] = $db->tick( $this->state['db_state'], $deadline );
                    if ( !empty( $this->state['db_state']['completed'] ) ) {
                        $this->state['step'] = 'scan_files';
                        $this->state['progress'] = 25;
                        $this->state['message'] = __( 'Scanning files', 'snapshotify' );
                        $this->log( __( 'Database dump complete', 'snapshotify' ) );
                        $this->log( $this->state['message'] );
                    } else {
                        return;
                    }
                    break;
                case 'scan_files':
                    $scanner = new Scanner($this->state['list_path'], (array) $this->state['exclusions']);
                    if ( $this->state['scan_state'] === null ) {
                        $this->state['scan_state'] = $scanner->initState();
                    }
                    $this->state['scan_state'] = $scanner->tick( $this->state['scan_state'], $deadline );
                    if ( !empty( $this->state['scan_state']['completed'] ) ) {
                        $this->state['files_total'] = (int) $this->state['scan_state']['count'];
                        $this->state['step'] = 'archive';
                        $this->state['progress'] = 35;
                        $this->state['message'] = __( 'Archiving files', 'snapshotify' );
                        // translators: %d: number of files found to archive.
                        $this->log( sprintf( __( 'Found %d files to archive', 'snapshotify' ), $this->state['files_total'] ) );
                    } else {
                        return;
                    }
                    break;
                case 'archive':
                    $this->archiveTick( $deadline );
                    if ( $this->state['archive_offset'] === -1 ) {
                        $this->state['step'] = 'finalize';
                        $this->state['progress'] = 90;
                        $this->state['message'] = __( 'Finalizing backup', 'snapshotify' );
                        $this->log( $this->state['message'] );
                    } else {
                        $ratio = ( $this->state['files_total'] > 0 ? $this->state['files_archived'] / $this->state['files_total'] : 1 );
                        $this->state['progress'] = (int) min( 89, 35 + $ratio * 54 );
                        return;
                    }
                    break;
                case 'finalize':
                    $this->finalizeArchive();
                    if ( ($this->state['location'] ?? 'local') !== 'local' && \DaftPlug\Snapshotify\snapshotify_pro()->can_use_premium_code__premium_only() ) {
                        $this->state['step'] = 'upload_remote';
                        $this->state['progress'] = 90;
                        // translators: %s: storage provider name (e.g. Google Drive).
                        $this->state['message'] = sprintf( __( 'Uploading to %s', 'snapshotify' ), RemoteStorage::label( $this->state['location'] ) );
                        $this->log( $this->state['message'] );
                        break;
                    }
                    $this->completeBackup( 'local', null );
                    $this->finishDone();
                    return;
                case 'upload_remote':
                    $this->completeBackup( 'local', null );
                    $this->finishDone();
                    return;
                case 'done':
                case 'failed':
                case 'cancelled':
                    return;
            }
        } while ( microtime( true ) < $deadline );
    }

    protected function archiveTick( $deadline ) {
        $archive = new Archive($this->state['archive_path']);
        $archive->open();
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- The archive file list is streamed from an offset across ticks.
        $list = Storage::openPayload( $this->state['list_path'] );
        if ( !$list ) {
            $archive->close();
            throw new \RuntimeException('Cannot read file list');
        }
        if ( $this->state['archive_offset'] > 0 ) {
            fseek( $list, $this->state['archive_offset'] );
        }
        $bytesThisTick = 0;
        $absRoot = wp_normalize_path( untrailingslashit( ABSPATH ) );
        try {
            while ( microtime( true ) < $deadline && $bytesThisTick < self::ARCHIVE_FILES_PER_TICK_BYTES ) {
                $line = fgets( $list );
                if ( $line === false ) {
                    $this->state['archive_offset'] = -1;
                    break;
                }
                $rel = trim( $line );
                if ( $rel === '' ) {
                    continue;
                }
                $abs = $absRoot . '/' . $rel;
                if ( !is_file( $abs ) || !is_readable( $abs ) ) {
                    // Skip rather than fail the whole backup — common reasons are
                    // permissions, deleted-since-scan, or symlink dangling. Log first
                    // few; cap so we don't blow the log buffer on huge missing trees.
                    $this->state['files_skipped']++;
                    if ( $this->state['files_skipped'] <= 20 ) {
                        // translators: %s: relative path of the unreadable file.
                        $this->log( sprintf( __( 'Skipped unreadable file: %s', 'snapshotify' ), $rel ) );
                    } elseif ( $this->state['files_skipped'] === 21 ) {
                        $this->log( __( 'More unreadable files were skipped (further entries suppressed)', 'snapshotify' ) );
                    }
                    $this->state['archive_offset'] = ftell( $list );
                    continue;
                }
                // Path inside the zip mirrors the WordPress structure relative to
                // ABSPATH (e.g. wp-content/plugins/akismet/akismet.php). Restore is
                // then "unzip over the WP root" — partial restore is "unzip just
                // the wp-content/plugins/ subtree".
                $bytesThisTick += $archive->addFile( $abs, $rel );
                $this->state['files_archived']++;
                $this->state['archive_offset'] = ftell( $list );
            }
        } finally {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the streamed file-list handle.
            fclose( $list );
            // Closing the zip flushes the central directory so a partial archive on
            // disk between ticks is still a valid (smaller) zip.
            $archive->close();
        }
    }

    /**
     * Complete the zip (embed SQL dump + manifest) and move it to its final
     * local path. Does NOT mark the row completed — a remote upload may still
     * follow; completeBackup() does the bookkeeping.
     */
    protected function finalizeArchive() {
        // Row counts are only known once the dump has finished. Rewrite the
        // manifest so a restore can check the imported tables before swapping.
        $this->writeManifest();
        $archive = new Archive($this->state['archive_path']);
        $archive->open();
        if ( empty( $this->state['exclusions']['excludeDatabase'] ) ) {
            $sql = Storage::readPayload( $this->state['sql_path'] );
            $archive->addFromString( $sql, 'database.sql' );
        }
        $manifest = Storage::readPayload( $this->state['manifest_path'] );
        $archive->addFromString( $manifest, 'manifest.json' );
        $archive->close();
        if ( !Storage::copyAsGuarded( $this->state['archive_path'], $this->state['final_path'] ) ) {
            throw new \RuntimeException('Could not move archive to final location');
        }
    }

    /**
     * Mark the row completed at its final location and clean up. For remote
     * locations the local copy is kept unless snapshotify_keep_local_copy is
     * filtered to false (off-site copy only).
     */
    protected function completeBackup( $location, $remoteId ) {
        $size = Storage::payloadSize( $this->state['final_path'] );
        $verification = $this->verifyFinishedArchive();
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Marks the plugin's custom backup row complete.
        $wpdb->update(
            Backuper::tableName(),
            [
                'status'       => 'completed',
                'size'         => $size,
                'location'     => $location,
                'remote_id'    => $remoteId,
                'verification' => wp_json_encode( $verification ),
            ],
            [
                'id' => $this->backupId,
            ],
            [
                '%s',
                '%d',
                '%s',
                '%s',
                '%s'
            ],
            ['%d']
        );
        if ( $location !== 'local' && !apply_filters( 'snapshotify_keep_local_copy', true ) && file_exists( $this->state['final_path'] ) ) {
            Utils::deleteFile( $this->state['final_path'] );
            $this->log( __( 'Local copy removed after upload (keep-local disabled)', 'snapshotify' ) );
        }
        $this->cleanupTemp();
    }

    /**
     * Check the finished local archive before a remote upload is allowed to
     * delete it. A failed check is stored and logged. The archive is kept.
     *
     * @return array{status:string,archive_opens:bool,file_count:int,files_match:bool,database:string,message:string}
     */
    protected function verifyFinishedArchive() {
        try {
            $verification = Verifier::verifyStoredArchive( $this->state['final_path'], (int) ($this->state['files_archived'] ?? 0), empty( $this->state['exclusions']['excludeDatabase'] ) );
        } catch ( \Throwable $e ) {
            $verification = [
                'status'        => 'failed',
                'archive_opens' => false,
                'file_count'    => 0,
                'files_match'   => false,
                'database'      => 'missing',
                'message'       => $e->getMessage(),
            ];
        }
        $this->log( $verification['message'] );
        return $verification;
    }

    protected function finishDone() {
        $this->state['step'] = 'done';
        $this->state['progress'] = 100;
        $this->state['message'] = __( 'Backup complete', 'snapshotify' );
        $skipped = (int) $this->state['files_skipped'];
        $summary = sprintf( 
            // translators: %1$d: number of archived files, %2$s: optional skipped-files note (e.g. ", 3 skipped") or empty string.
            __( 'Backup complete — %1$d files archived%2$s', 'snapshotify' ),
            (int) $this->state['files_archived'],
            // translators: %d: number of skipped files.
            ( $skipped > 0 ? sprintf( __( ', %d skipped', 'snapshotify' ), $skipped ) : '' )
         );
        $this->log( $summary );
        $this->emit( 'snapshotify_backup_completed', [
            'files_archived' => (int) ($this->state['files_archived'] ?? 0),
            'files_skipped'  => $skipped,
        ] );
    }

    /**
     * Fire a backup lifecycle action for listeners (email notifications, and
     * anything a site adds on top). Listener failures are contained: a broken
     * mail setup must never turn a finished backup into a failed one, and never
     * mask the original error on the failure path.
     *
     * @param string $hook    Action name. Receives (int $backupId, array $context).
     * @param array  $context Event details, merged with the common fields below.
     */
    protected function emit( $hook, array $context = [] ) {
        $context = array_merge( [
            'name'      => $this->state['name'] ?? '',
            'file_name' => $this->state['file_name'] ?? '',
            'location'  => $this->state['location'] ?? 'local',
            'duration'  => max( 0, time() - (int) ($this->state['started_at'] ?? time()) ),
        ], $context );
        try {
            do_action( $hook, $this->backupId, $context );
        } catch ( \Throwable $e ) {
            // Deliberately swallowed — see the docblock.
        }
    }

    protected function fail( $message ) {
        $this->state['step'] = 'failed';
        $this->state['message'] = $message;
        $this->log( 'ERROR: ' . $message );
        $this->saveState();
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Records failure state in the plugin's custom backup table.
        $wpdb->update(
            Backuper::tableName(),
            [
                'status' => 'failed',
                'error'  => $message,
            ],
            [
                'id' => $this->backupId,
            ],
            ['%s', '%s'],
            ['%d']
        );
        if ( !empty( $this->state['archive_path'] ) && file_exists( $this->state['archive_path'] ) ) {
            Utils::deleteFile( $this->state['archive_path'] );
        }
        $this->emit( 'snapshotify_backup_failed', [
            'error' => $message,
        ] );
    }

    protected function cleanupTemp() {
        foreach ( ( glob( $this->tempDir . '*' ) ?: [] ) as $f ) {
            Utils::deleteFile( $f );
        }
        Utils::deleteDir( $this->tempDir );
    }

    public function payload() {
        return [
            'backup_id'      => $this->backupId,
            'token'          => (string) $this->backupId,
            'step'           => $this->state['step'] ?? 'unknown',
            'progress'       => (int) ($this->state['progress'] ?? 0),
            'message'        => $this->state['message'] ?? '',
            'files_total'    => (int) ($this->state['files_total'] ?? 0),
            'files_archived' => (int) ($this->state['files_archived'] ?? 0),
            'files_skipped'  => (int) ($this->state['files_skipped'] ?? 0),
            'last_tick_at'   => (int) ($this->state['last_tick_at'] ?? 0),
            'done'           => in_array( $this->state['step'] ?? '', ['done', 'failed', 'cancelled'], true ),
            'failed'         => ($this->state['step'] ?? '') === 'failed',
            'cancelled'      => ($this->state['step'] ?? '') === 'cancelled',
        ];
    }

    protected function log( $message ) {
        $this->state['logs'][] = [
            't' => time(),
            'm' => $message,
        ];
        if ( count( $this->state['logs'] ) > self::MAX_LOG_ENTRIES ) {
            $this->state['logs'] = array_slice( $this->state['logs'], -self::MAX_LOG_ENTRIES );
        }
    }

    protected function writeManifest() {
        global $wp_version;
        $manifest = [
            'plugin'         => 'snapshotify',
            'plugin_version' => ( defined( 'SNAPSHOTIFY_VERSION' ) ? SNAPSHOTIFY_VERSION : null ),
            'format_version' => 2,
            'site_url'       => site_url(),
            'home_url'       => home_url(),
            'wp_version'     => $wp_version,
            'php_version'    => PHP_VERSION,
            'abspath'        => wp_normalize_path( ABSPATH ),
            'content_dir'    => wp_normalize_path( WP_CONTENT_DIR ),
            'uploads_rel'    => self::uploadsRelPath(),
            'table_prefix'   => $GLOBALS['wpdb']->prefix,
            'table_rows'     => (array) ($this->state['db_state']['row_counts'] ?? []),
            'multisite'      => is_multisite(),
            'name'           => $this->state['name'],
            'contents'       => $this->state['contents'],
            'exclusions'     => $this->state['exclusions'],
            'full_site'      => !empty( $this->state['full_site'] ),
            'created_at'     => gmdate( 'c' ),
        ];
        Storage::writeGuarded( $this->state['manifest_path'], wp_json_encode( $manifest, JSON_PRETTY_PRINT ) );
    }

    protected static function deriveContents( array $exclusions ) {
        $contents = [];
        if ( empty( $exclusions['excludeCore'] ) ) {
            $contents[] = 'core';
        }
        if ( empty( $exclusions['excludeMediaLibrary'] ) ) {
            $contents[] = 'media';
        }
        if ( empty( $exclusions['excludePlugins'] ) ) {
            $contents[] = 'plugins';
        }
        if ( empty( $exclusions['excludeThemes'] ) ) {
            $contents[] = 'themes';
        }
        if ( empty( $exclusions['excludeDatabase'] ) ) {
            $contents[] = 'database';
        }
        return $contents;
    }

    /**
     * Uploads basedir relative to ABSPATH, matching the paths the Scanner writes
     * into the archive. Returns the conventional path when the real basedir is
     * unresolvable or lives outside ABSPATH (in which case it isn't in the
     * archive at all — archive paths are ABSPATH-relative).
     */
    protected static function uploadsRelPath() {
        $default = 'wp-content/uploads';
        $uploads = wp_get_upload_dir();
        if ( empty( $uploads['basedir'] ) ) {
            return $default;
        }
        $baseDir = wp_normalize_path( untrailingslashit( $uploads['basedir'] ) );
        $absRoot = wp_normalize_path( untrailingslashit( ABSPATH ) );
        if ( strpos( $baseDir . '/', $absRoot . '/' ) !== 0 ) {
            return $default;
        }
        $rel = ltrim( substr( $baseDir, strlen( $absRoot ) ), '/' );
        return ( $rel !== '' ? $rel : $default );
    }

    protected static function sanitizeName( $name ) {
        $clean = sanitize_file_name( $name );
        return ( $clean !== '' ? $clean : 'snapshot' );
    }

}
