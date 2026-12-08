<?php

namespace DaftPlug\Snapshotify\Features\Restore;

use DaftPlug\Snapshotify\Features\Backup\Backuper;
use DaftPlug\Snapshotify\Features\Backup\Storage;
use DaftPlug\Snapshotify\Helpers\Utils;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Restore orchestrator.
 *
 * Drives a state machine across multiple ticks. Same lifecycle pattern as
 * Backup\Builder (state file, flock, loopback, fetch-driven inline tick).
 *
 * Steps:
 *   prepare         → free-space preflight, extract zip to
 *                     tmp/restore/{id}/extracted/, validate manifest
 *                     (cancel allowed only here — past this, file copies
 *                     start replacing directories.)
 *   restore_db      → import SQL into a temporary prefix, check it, then
 *                     swap it in with one atomic RENAME TABLE. The previous
 *                     tables stay until the restore finishes. Any failure
 *                     renames them back and drops the import.
 *   migrate         → rewrite source URLs/paths (skipped when no DB was
 *                     imported, or when source and target already match)
 *   restore_uploads → wipe the uploads basedir, copy from extracted
 *   restore_plugins → wipe wp-content/plugins, copy from extracted
 *   restore_themes  → wipe wp-content/themes, copy from extracted
 *   restore_other   → merge other wp-content files (mu-plugins, languages…)
 *   restore_core    → merge everything outside wp-content (core, root files);
 *                     only does work for full-site archives, no-ops otherwise
 *   finalize        → cleanup, mark backup row back to completed
 *
 * wp-config.php and root .htaccess are intentionally NOT restored — they're
 * site-specific (DB creds, host config) and restoring them across
 * environments is the #1 footgun. UpdraftPlus and AI1WM both skip them.
 */
class Restorer {
    const TICK_BUDGET_SECONDS = 20;

    const INLINE_TICK_BUDGET_SECONDS = 8;

    const COPY_BYTES_PER_TICK = 67108864;

    const MAX_LOG_ENTRIES = 200;

    // Steps during which the live site is mid-swap and must show a maintenance
    // page to ordinary visitors. 'prepare' (extraction) is non-destructive and
    // excluded; cancel is still allowed there.
    const DESTRUCTIVE_STEPS = [
        'restore_db',
        'migrate',
        'restore_uploads',
        'restore_plugins',
        'restore_themes',
        'restore_other',
        'restore_core',
        'finalize'
    ];

    // Safety valve: if a restore crashes hard between enabling maintenance and a
    // terminal step, the flag would otherwise pin the site offline forever. The
    // guard treats a flag older than this (and not refreshed by a live tick) as
    // stale and self-heals. Live ticks touch it every ~20s, well under this.
    const MAINTENANCE_MAX_SECONDS = 1800;

    // Host-bound wp-content drop-ins that must never be restored from another
    // site. object-cache.php / db.php load before plugins on every request and
    // expect server services + wp-config constants the target lacks; importing
    // one downs the whole site (e.g. "Error establishing a Redis connection").
    // Skipped on restore even if an older backup still contains them; the target
    // keeps whatever drop-in (if any) it already had. Mirrors Scanner.
    const SKIP_DROPINS = [
        'object-cache.php',
        'advanced-cache.php',
        'db.php',
        'sunrise.php'
    ];

    // Root files that belong to the server rather than the site, and must never
    // be written onto a restore target. Mirrors Scanner::SKIP_ROOT_FILES — new
    // archives no longer carry these, but older ones do, and this is the layer
    // that decides whether the target site still boots.
    //
    // .user.ini is the one that matters most: Wordfence and friends write an
    // auto_prepend_file line pointing at an absolute path on the SOURCE host.
    // Restoring it means PHP tries to require a nonexistent file on every single
    // request, before WordPress loads — a fatal error on every page, including
    // wp-admin, so there is no way to undo it from inside WordPress.
    const SKIP_ROOT_FILES = [
        'wp-config.php',
        '.htaccess',
        '.user.ini',
        'php.ini',
        '.php.ini',
        'web.config',
        'wordfence-waf.php',
        '.maintenance'
    ];

    // Must-use plugins injected by the SOURCE host. mu-plugins load automatically
    // and cannot be deactivated from wp-admin, so one that expects its own host's
    // services or constants takes the target site down with no way back in.
    //
    // Entries are the top-level name inside wp-content/mu-plugins (file or
    // directory). List follows All-in-One WP Migration, which skips exactly these
    // on import after years of support tickets.
    const SKIP_MUPLUGINS = [
        // Bluehost / Endurance
        'endurance-page-cache.php',
        'endurance-php-edge.php',
        'endurance-browser-cache.php',
        // GoDaddy
        'gd-system-plugin.php',
        // WP Engine
        'mu-plugin.php',
        'wpe-wp-sign-on-plugin.php',
        'wpengine-security-auditor.php',
        // wordpress.com / Atomic
        'wpcomsh-loader.php',
        'wpcomsh',
        // Other host / stack shims
        'wp-stack-cache.php',
        'aaa-wp-cerber.php',
        'sqlite-database-integration',
        '0-sqlite.php',
        'eos-deactivate-plugins.php',
    ];

    // Active plugins that make a MIGRATED site unreachable. Matched by plugin
    // directory, and only ever applied when the restore is a genuine cross-site
    // migration — never when someone restores their own site onto itself.
    //
    // Login-URL changers are the dangerous ones: they move wp-login.php to a
    // secret slug stored in the source database, so after a migration the new
    // site has a login page whose address the operator has no way to discover.
    const DEACTIVATE_ON_MIGRATION = [
        'wps-hide-login',
        'rename-wp-login',
        'hide-my-wp',
        'hide-my-wordpress',
        'lockdown-wp-admin',
        'wp-simple-firewall',
        'invisible-recaptcha',
        'wordpress-mu-domain-mapping'
    ];

    // Plugins that force HTTPS. Harmless on an SSL target, a redirect loop on one
    // without a certificate — which is the normal state of a fresh test site.
    const DEACTIVATE_WHEN_NOT_SSL = [
        'really-simple-ssl',
        'wordpress-https',
        'wp-force-ssl',
        'force-https-littlebizzy'
    ];

    // How long the one-time re-login token stays valid. The window only needs to
    // cover a single restore, after which the operator either has a fresh session
    // or logs in normally.
    const RELOGIN_TTL_SECONDS = 1800;

    protected $backupId;

    protected $tempDir;

    protected $extractDir;

    protected $statePath;

    protected $lockPath;

    protected $cancelFlagPath;

    protected $state;

    // Set only while we deliberately rewrite active_plugins (ensureSelfActive),
    // so guardActivePlugins lets that transition through instead of treating it
    // as a removal to block.
    protected static $allowActivePluginsRewrite = false;

    public function __construct( $backupId ) {
        $this->backupId = (int) $backupId;
        $this->tempDir = Storage::workDir( $this->backupId );
        $this->extractDir = $this->tempDir . 'extracted/';
        $this->statePath = $this->tempDir . Storage::STATE_BASENAME;
        $this->lockPath = $this->tempDir . 'tick.php';
        $this->cancelFlagPath = $this->tempDir . 'cancel.flag.php';
    }

    public static function start( $backupId ) {
        if ( !class_exists( '\\ZipArchive' ) ) {
            throw new \RuntimeException(esc_html( __( 'PHP ZipArchive extension is required to restore backups.', 'snapshotify' ) ));
        }
        // Refuse before anything destructive happens. Restoring a single-site
        // archive onto a network (or a network archive anywhere) would drop the
        // target's tables and import a set that cannot boot it.
        $unsupported = Backuper::unsupportedInstallReason();
        if ( $unsupported !== null ) {
            throw new \RuntimeException(esc_html( $unsupported ));
        }
        global $wpdb;
        $snapshotify_tbl = Backuper::tableName();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the plugin's custom backup row before restoring.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $snapshotify_tbl, $backupId ) );
        if ( !$row ) {
            throw new \RuntimeException(esc_html( __( 'Backup not found.', 'snapshotify' ) ));
        }
        if ( $row->status !== 'completed' ) {
            throw new \RuntimeException(esc_html( __( 'Backup is not in a completed state and cannot be restored.', 'snapshotify' ) ));
        }
        $zipPath = Storage::resolveArchivePath( $row->file_name );
        if ( $zipPath === null ) {
            $legacyZip = SNAPSHOTIFY_UPLOAD_DIR . $row->file_name;
            if ( is_file( $legacyZip ) ) {
                $zipPath = $legacyZip;
            } else {
                $zipPath = Storage::archivePath( $row->file_name );
            }
        }
        $fetchRemote = null;
        if ( !is_file( $zipPath ) ) {
            // No local copy. If the archive lives with a cloud provider, download
            // it as the first restore step; otherwise the backup is genuinely gone.
            $canFetch = false;
            if ( !empty( $row->remote_id ) && \DaftPlug\Snapshotify\snapshotify_pro()->can_use_premium_code__premium_only() ) {
                $canFetch = \DaftPlug\Snapshotify\Features\Backup\RemoteStorage::isRemoteLocation( $row->location ?? 'local' );
            }
            if ( !$canFetch ) {
                throw new \RuntimeException(esc_html( __( 'Backup file is missing on disk.', 'snapshotify' ) ));
            }
            $fetchRemote = [
                'location'  => (string) $row->location,
                'remote_id' => (string) $row->remote_id,
                'size'      => (int) $row->size,
            ];
        }
        // Flip the row's status to 'restoring' so the list shows progress.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Marks the plugin's custom backup row as restoring.
        $wpdb->update(
            Backuper::tableName(),
            [
                'status' => 'restoring',
            ],
            [
                'id' => (int) $backupId,
            ],
            ['%s'],
            ['%d']
        );
        Storage::assignWorkDir( (int) $backupId );
        $contents = ( json_decode( ( $row->contents ?: '[]' ), true ) ?: [] );
        $restorer = new self((int) $backupId);
        $restorer->initialize( $zipPath, $contents, $fetchRemote );
        return $restorer;
    }

    public function backupId() {
        return $this->backupId;
    }

    public function runToken() {
        return $this->state['run_token'] ?? null;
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

    public function payload() {
        return [
            'kind'           => 'restore',
            'backup_id'      => $this->backupId,
            'step'           => $this->state['step'] ?? 'unknown',
            'progress'       => (int) ($this->state['progress'] ?? 0),
            'message'        => $this->state['message'] ?? '',
            'cancel_allowed' => in_array( $this->state['step'] ?? '', ['fetch_remote', 'prepare'], true ),
            'last_tick_at'   => (int) ($this->state['last_tick_at'] ?? 0),
            'done'           => in_array( $this->state['step'] ?? '', ['done', 'failed', 'cancelled'], true ),
            'failed'         => ($this->state['step'] ?? '') === 'failed',
            'cancelled'      => ($this->state['step'] ?? '') === 'cancelled',
        ];
    }

    /**
     * Detects whether job state for the given backupId belongs to a
     * restore session. Used by Backup\Handler to dispatch shared endpoints.
     */
    public static function isRestoreState( $backupId ) {
        $path = Storage::statePath( (int) $backupId );
        if ( $path === '' || !file_exists( $path ) ) {
            return false;
        }
        $state = Storage::readJsonFile( $path );
        return is_array( $state ) && ($state['kind'] ?? '') === 'restore';
    }

    protected function initialize( $zipPath, array $contents, $fetchRemote = null ) {
        if ( !Utils::ensureDir( $this->tempDir ) ) {
            throw new \RuntimeException(esc_html( 'Cannot create restore temp directory: ' . $this->tempDir ));
        }
        if ( !Utils::ensureDir( $this->extractDir ) ) {
            throw new \RuntimeException(esc_html( 'Cannot create restore extract directory: ' . $this->extractDir ));
        }
        $storedPath = $zipPath;
        if ( is_file( $zipPath ) ) {
            $cleanPath = $this->tempDir . 'archive.bin.php';
            if ( !Storage::writeCleanZip( $zipPath, $cleanPath ) ) {
                throw new \RuntimeException(esc_html( __( 'Could not read the backup archive.', 'snapshotify' ) ));
            }
            $zipPath = $cleanPath;
        }
        $this->state = [
            'kind'          => 'restore',
            'backup_id'     => $this->backupId,
            'zip_path'      => $zipPath,
            'stored_path'   => $storedPath,
            'extract_dir'   => $this->extractDir,
            'contents'      => $contents,
            'manifest'      => null,
            'fetch_remote'  => $fetchRemote,
            'fetch_offset'  => 0,
            'step'          => ( $fetchRemote ? 'fetch_remote' : 'prepare' ),
            'progress'      => 0,
            'message'       => ( $fetchRemote ? sprintf( __( 'Downloading backup from %s…', 'snapshotify' ), \DaftPlug\Snapshotify\Helpers\Utils::getLocationLabel( $fetchRemote['location'] ) ) : __( 'Extracting archive…', 'snapshotify' ) ),
            'extract_state' => null,
            'db_state'      => null,
            'db_imported'   => false,
            'migrate_state' => null,
            'copy_state'    => null,
            'started_at'    => time(),
            'last_tick_at'  => 0,
            'run_token'     => wp_generate_password( 24, false, false ),
            'logs'          => [],
        ];
        $this->log( __( 'Restore queued', 'snapshotify' ) );
        $this->saveState();
    }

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
        // Keep the maintenance gate alive while we're in (or about to enter) a
        // destructive step. Touching every tick refreshes the flag's mtime so the
        // stale-detection safety valve only trips on a genuinely dead restore.
        if ( in_array( $this->state['step'], self::DESTRUCTIVE_STEPS, true ) ) {
            self::enableMaintenance();
        }
        $this->state['last_tick_at'] = time();
        $deadline = microtime( true ) + (( $budgetSeconds !== null ? (int) $budgetSeconds : self::TICK_BUDGET_SECONDS ));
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
            return false;
        }
        $this->loadState();
        if ( !in_array( $this->state['step'], ['fetch_remote', 'prepare'], true ) ) {
            // Past the safe window — refuse so the UI can surface a clear message.
            return false;
        }
        if ( !is_file( $this->cancelFlagPath ) ) {
            Storage::writeGuarded( $this->cancelFlagPath, '1' );
        } else {
            Utils::touchFile( $this->cancelFlagPath );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Native handle is required for flock(); WP_Filesystem does not expose advisory locks.
        $lock = @fopen( $this->lockPath, 'cb' );
        if ( $lock && @flock( $lock, LOCK_EX | LOCK_NB ) ) {
            $this->loadState();
            if ( in_array( $this->state['step'], ['fetch_remote', 'prepare'], true ) ) {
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
        $this->state['message'] = __( 'Restore cancelled', 'snapshotify' );
        $this->log( __( 'Restore cancelled by user', 'snapshotify' ) );
        // Restore the backup row's status; the backup itself is unchanged.
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore cancellation returns the plugin's custom backup row to completed.
        $wpdb->update(
            Backuper::tableName(),
            [
                'status' => 'completed',
            ],
            [
                'id' => $this->backupId,
            ],
            ['%s'],
            ['%d']
        );
        // Cancel is only reachable during 'prepare', so maintenance normally isn't
        // on yet — clear it anyway to be defensive against any stale flag.
        self::disableMaintenance();
        // Cancel happens before the users table is touched, so the operator's
        // session is still valid — the relogin token is no longer needed.
        $this->clearRelogin();
        $this->saveState();
        $this->cleanupTemp();
    }

    protected function advance( $deadline ) {
        do {
            // Cancel only before tables are swapped. A failure after that rolls the
            // database back; it does not abort a swap that has already committed.
            if ( in_array( $this->state['step'], ['fetch_remote', 'prepare'], true ) && $this->cancelRequested() ) {
                $this->log( __( 'Cancellation requested', 'snapshotify' ) );
                $this->cancel();
                return;
            }
            switch ( $this->state['step'] ) {
                case 'fetch_remote':
                    throw new \RuntimeException(esc_html( __( 'Backup file is missing on disk.', 'snapshotify' ) ));
                case 'prepare':
                    $this->prepareTick( $deadline );
                    break;
                case 'restore_db':
                    if ( !$this->shouldRestore( 'database' ) ) {
                        $this->log( __( 'Database not included in this backup; keeping the current one', 'snapshotify' ) );
                        $this->advanceTo( 'migrate', 50, __( 'Checking for migration', 'snapshotify' ) );
                        break;
                    }
                    $this->dbRestoreTick( $deadline );
                    break;
                case 'migrate':
                    if ( empty( $this->state['db_imported'] ) ) {
                        // Nothing was imported, so the live database is still the target's
                        // own. Rewriting the source site's URLs and paths through it would
                        // scan every table to (almost certainly) change nothing.
                        $this->log( __( 'No database was imported; skipping migration', 'snapshotify' ) );
                        $this->advanceTo( 'restore_uploads', 60, __( 'Restoring uploads', 'snapshotify' ) );
                        break;
                    }
                    $this->migrateTick( $deadline );
                    break;
                case 'restore_uploads':
                    if ( !$this->shouldRestore( 'media' ) ) {
                        $this->advanceTo( 'restore_plugins', 65, __( 'Restoring plugins', 'snapshotify' ) );
                        break;
                    }
                    $this->copyTick(
                        $deadline,
                        $this->uploadsRel(),
                        'restore_plugins',
                        65,
                        __( 'Restoring plugins', 'snapshotify' )
                    );
                    break;
                case 'restore_plugins':
                    if ( !$this->shouldRestore( 'plugins' ) ) {
                        $this->advanceTo( 'restore_themes', 80, __( 'Restoring themes', 'snapshotify' ) );
                        break;
                    }
                    $this->copyTick(
                        $deadline,
                        'wp-content/plugins',
                        'restore_themes',
                        80,
                        __( 'Restoring themes', 'snapshotify' )
                    );
                    break;
                case 'restore_themes':
                    if ( !$this->shouldRestore( 'themes' ) ) {
                        $this->advanceTo( 'restore_other', 90, __( 'Restoring other content', 'snapshotify' ) );
                        break;
                    }
                    $this->copyTick(
                        $deadline,
                        'wp-content/themes',
                        'restore_other',
                        90,
                        __( 'Restoring other content', 'snapshotify' )
                    );
                    break;
                case 'restore_other':
                    $this->mergeOtherContent( $deadline );
                    break;
                case 'restore_core':
                    $this->mergeRootFiles( $deadline );
                    break;
                case 'finalize':
                    $this->finalize();
                    $this->state['step'] = 'done';
                    $this->state['progress'] = 100;
                    $this->state['message'] = __( 'Restore complete', 'snapshotify' );
                    $this->log( $this->state['message'] );
                    $this->emit( 'snapshotify_restore_completed' );
                    return;
                case 'done':
                case 'failed':
                case 'cancelled':
                    return;
            }
        } while ( microtime( true ) < $deadline );
    }

    protected function prepareTick( $deadline ) {
        $extractor = new Extractor($this->state['zip_path'], $this->extractDir);
        if ( $this->state['extract_state'] === null ) {
            $this->state['extract_state'] = $extractor->initState();
            // Check free space BEFORE writing anything. Extraction is the last
            // non-destructive step, so failing here leaves the site untouched —
            // running out of room later means a half-copied site stuck behind the
            // maintenance gate with no rollback.
            $this->assertEnoughFreeSpace( (int) ($this->state['extract_state']['uncompressed'] ?? 0) );
            // translators: %d: total number of entries in the zip archive.
            $this->log( sprintf( __( 'Extracting %d entries…', 'snapshotify' ), $this->state['extract_state']['total'] ) );
        }
        $this->state['extract_state'] = $extractor->tick( $this->state['extract_state'], $deadline );
        $total = max( 1, (int) $this->state['extract_state']['total'] );
        $done = (int) $this->state['extract_state']['next_index'];
        // Extraction takes 0–35% of overall progress.
        $this->state['progress'] = (int) min( 35, $done / $total * 35 );
        if ( !empty( $this->state['extract_state']['completed'] ) ) {
            // Validate manifest before continuing.
            $manifestPath = $this->extractDir . 'manifest.json';
            if ( !file_exists( $manifestPath ) ) {
                throw new \RuntimeException(esc_html( __( 'Backup is missing manifest.json — cannot restore.', 'snapshotify' ) ));
            }
            $manifest = json_decode( (string) Utils::getContent( $manifestPath ), true );
            if ( !is_array( $manifest ) || ($manifest['plugin'] ?? '') !== 'snapshotify' ) {
                throw new \RuntimeException(esc_html( __( 'Backup manifest is invalid — refusing to restore.', 'snapshotify' ) ));
            }
            $this->state['manifest'] = $manifest;
            // translators: %1$s: source site URL, %2$s: backup creation date/time.
            $this->log( sprintf( __( 'Extracted from %1$s (created %2$s)', 'snapshotify' ), $manifest['site_url'] ?? '?', $manifest['created_at'] ?? '?' ) );
            // An archive written by an older build on a network install carries only
            // one blog's tables and blog-keyed capabilities. Importing it would drop
            // this site's tables and replace them with a set that cannot boot.
            if ( !empty( $manifest['multisite'] ) ) {
                throw new \RuntimeException(esc_html( __( 'This backup was taken on a WordPress multisite network, which Snapshotify does not support. It holds only one site of the network and cannot be restored safely.', 'snapshotify' ) ));
            }
            $this->resolveContents( $manifest );
            $this->warnOnVersionMismatch( $manifest );
            // Visitors see a maintenance page while files are replaced. The database
            // itself stays on the old tables until the imported copy has been checked.
            self::enableMaintenance();
            $this->advanceTo( 'restore_db', 35, __( 'Restoring database', 'snapshotify' ) );
        }
    }

    protected function dbRestoreTick( $deadline ) {
        $sqlPath = $this->extractDir . 'database.sql';
        if ( !file_exists( $sqlPath ) ) {
            $this->log( __( 'No database.sql in archive; skipping DB restore', 'snapshotify' ) );
            $this->advanceTo( 'restore_uploads', 50, __( 'Restoring uploads', 'snapshotify' ) );
            return;
        }
        global $wpdb;
        $sourcePrefix = $this->state['manifest']['table_prefix'] ?? $wpdb->prefix;
        if ( empty( $this->state['db_temp_prefix'] ) ) {
            $this->rememberLiveSite();
            $this->state['db_temp_prefix'] = $this->freshRelationPrefix( 's' );
            $this->state['db_bak_prefix'] = $this->freshRelationPrefix( 'b' );
            $this->state['db_swapped'] = false;
            $this->state['db_bak_dropped'] = false;
            $this->assertRewrittenNamesFit( $sqlPath, $sourcePrefix, $this->state['db_temp_prefix'] );
            // translators: %s: temporary table prefix used for the import.
            $this->log( sprintf( __( 'Importing database into temporary tables (%s)', 'snapshotify' ), $this->state['db_temp_prefix'] ) );
            if ( $sourcePrefix !== $wpdb->prefix ) {
                // translators: %1$s: source table prefix, %2$s: target table prefix.
                $this->log( sprintf( __( 'Rewriting table prefix %1$s → %2$s', 'snapshotify' ), $sourcePrefix, $wpdb->prefix ) );
            }
        }
        $importer = new SQLImporter($sqlPath, $this->state['db_temp_prefix'], $sourcePrefix);
        if ( $this->state['db_state'] === null ) {
            $this->state['db_state'] = $importer->initState();
        }
        $this->state['db_state'] = $importer->tick( $this->state['db_state'], $deadline );
        $totalSize = max( 1, (int) $this->state['db_state']['total_size'] );
        $offset = (int) $this->state['db_state']['offset'];
        // DB restore takes 35–50% of overall progress.
        $this->state['progress'] = (int) min( 50, 35 + $offset / $totalSize * 15 );
        // translators: %d: number of SQL statements executed so far.
        $this->state['message'] = sprintf( __( 'Restoring database (%d statements)', 'snapshotify' ), (int) $this->state['db_state']['statements'] );
        if ( !empty( $this->state['db_state']['completed'] ) ) {
            // translators: %d: total number of SQL statements executed.
            $this->log( sprintf( __( 'Temporary import finished (%d statements)', 'snapshotify' ), (int) $this->state['db_state']['statements'] ) );
            $this->assertImportedRowCounts( $sourcePrefix );
            $this->swapImportedTables( $sourcePrefix );
            // The swap replaced wp_options with the SOURCE site's active_plugins,
            // which may not list Snapshotify (it might not have been active there, or
            // sat under a different path). The loopback runner that drives the rest of
            // this restore only fires if Snapshotify loads, and Snapshotify only loads
            // if it's in active_plugins — so the very next request would boot WP
            // without us and the restore would stall here forever (the #1 way restores
            // died at the 50% DB→migrate boundary). Re-assert ourselves now, while
            // this process still has the plugin loaded.
            // Table names were rewritten to the target prefix during import, but the
            // prefix also appears INSIDE the data as option/meta key names. Fix those
            // before anything asks WordPress about capabilities.
            $this->restoreLiveAddressesAndSession();
            $this->repairPrefixedKeys( $sourcePrefix );
            $this->ensureSelfActive();
            $this->state['db_imported'] = true;
            $this->saveState();
            $this->advanceTo( 'migrate', 50, __( 'Checking for migration', 'snapshotify' ) );
        }
    }

    /**
     * Remember the address and session of the site we are restoring onto.
     * Importing the dump replaces wp_options and wp_usermeta; these values are
     * written back onto the new tables so siteurl, home, and the operator's
     * session survive the swap the same way a same-site restore already does.
     */
    protected function rememberLiveSite() {
        $this->state['target_site_url'] = site_url();
        $this->state['target_home_url'] = home_url();
        $this->state['target_siteurl'] = get_option( 'siteurl' );
        $this->state['target_home'] = get_option( 'home' );
    }

    /**
     * A short prefix that does not overlap the live WordPress prefix and matches
     * no existing table. Used for the import copy and for the renamed originals.
     */
    protected function freshRelationPrefix( $letter ) {
        global $wpdb;
        $live = (string) $wpdb->prefix;
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $prefix = $letter . substr( bin2hex( random_bytes( 3 ) ), 0, 5 ) . '_';
            if ( $prefix === $live || strpos( $live, $prefix ) === 0 || strpos( $prefix, $live ) === 0 ) {
                continue;
            }
            $like = $wpdb->esc_like( $prefix ) . '%';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks that a generated restore prefix is unused.
            $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
            if ( !$found ) {
                return $prefix;
            }
        }
        throw new \RuntimeException(esc_html__( 'Could not allocate a temporary table prefix.', 'snapshotify' ));
    }

    /**
     * The SQL rewriter keeps the table suffix and only swaps the prefix, so the
     * temporary name has to fit MySQL's 64-character identifier limit.
     */
    protected function assertRewrittenNamesFit( $sqlPath, $sourcePrefix, $tempPrefix ) {
        $contents = (string) Utils::getContent( $sqlPath );
        if ( !preg_match_all( '/CREATE TABLE `([^`]+)`/i', $contents, $matches ) ) {
            return;
        }
        foreach ( $matches[1] as $name ) {
            if ( strpos( $name, $sourcePrefix ) !== 0 ) {
                throw new \RuntimeException(esc_html( sprintf( 'Dump table %s does not use the backup prefix.', $name ) ));
            }
            $rewritten = $tempPrefix . substr( $name, strlen( $sourcePrefix ) );
            if ( strlen( $rewritten ) > 64 ) {
                throw new \RuntimeException(esc_html( sprintf( 'Table %s is too long to import under a temporary name.', $name ) ));
            }
        }
    }

    /**
     * Compare imported base tables with the counts recorded at backup time.
     * A mismatch means the temporary copy is incomplete, so the live tables
     * must stay where they are.
     */
    protected function assertImportedRowCounts( $sourcePrefix ) {
        $expected = (array) ($this->state['manifest']['table_rows'] ?? []);
        if ( !$expected ) {
            $this->log( __( 'This backup has no row-count manifest; continuing without that check', 'snapshotify' ) );
            return;
        }
        global $wpdb;
        $tempPrefix = (string) $this->state['db_temp_prefix'];
        $wpdb->last_error = '';
        foreach ( $expected as $table => $count ) {
            $table = (string) $table;
            if ( $table === '' || strpos( $table, $sourcePrefix ) !== 0 ) {
                continue;
            }
            $temp = $tempPrefix . substr( $table, strlen( $sourcePrefix ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts rows in one temporary import table before it replaces the live table.
            $actual = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $temp ) );
            if ( $actual === null || $wpdb->last_error ) {
                throw new \RuntimeException(esc_html( sprintf( 'Imported table %s could not be checked.', $table ) ));
            }
            if ( (int) $actual !== (int) $count ) {
                throw new \RuntimeException(esc_html( sprintf(
                    'Row count mismatch for %1$s: imported %2$d, backup has %3$d.',
                    $table,
                    (int) $actual,
                    (int) $count
                ) ));
            }
        }
        // translators: %d: number of tables whose row counts matched the manifest.
        $this->log( sprintf( __( 'Checked row counts for %d tables', 'snapshotify' ), count( $expected ) ) );
    }

    /**
     * Atomically rename every live prefixed table out of the way and move the
     * checked import into its place. Snapshotify's own job tables are left
     * alone so this restore can still finish.
     */
    protected function swapImportedTables( $sourcePrefix ) {
        if ( !empty( $this->state['db_swapped'] ) ) {
            return;
        }
        global $wpdb;
        $livePrefix = (string) $wpdb->prefix;
        $tempPrefix = (string) $this->state['db_temp_prefix'];
        $bakPrefix = (string) $this->state['db_bak_prefix'];
        $protected = [$livePrefix . Backuper::TABLE, $livePrefix . Storage::TABLE];
        $imported = $this->relationsWithPrefix( $tempPrefix );
        if ( !$imported ) {
            throw new \RuntimeException(esc_html__( 'The import did not create any tables.', 'snapshotify' ));
        }
        $map = [];
        $seenLive = [];
        foreach ( $imported as $relation ) {
            $suffix = substr( $relation['name'], strlen( $tempPrefix ) );
            $live = $livePrefix . $suffix;
            if ( in_array( $live, $protected, true ) ) {
                continue;
            }
            if ( strlen( $bakPrefix . $suffix ) > 64 ) {
                throw new \RuntimeException(esc_html( sprintf( 'Table %s is too long to keep aside during the swap.', $live ) ));
            }
            $seenLive[$live] = true;
            $map[] = [
                'live'    => $live,
                'temp'    => $relation['name'],
                'bak'     => $bakPrefix . $suffix,
                'existed' => $this->relationExists( $live ),
            ];
        }
        // Live tables the backup does not contain are moved aside too. That matches
        // the previous importer, which dropped every prefixed table before import.
        foreach ( $this->relationsWithPrefix( $livePrefix ) as $relation ) {
            $live = $relation['name'];
            if ( in_array( $live, $protected, true ) || isset( $seenLive[$live] ) ) {
                continue;
            }
            if ( strpos( $live, $tempPrefix ) === 0 || strpos( $live, $bakPrefix ) === 0 ) {
                continue;
            }
            $suffix = substr( $live, strlen( $livePrefix ) );
            $map[] = [
                'live'    => $live,
                'temp'    => null,
                'bak'     => $bakPrefix . $suffix,
                'existed' => true,
            ];
        }
        $parts = [];
        foreach ( $map as $item ) {
            if ( empty( $item['existed'] ) ) {
                continue;
            }
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Both identifiers are passed to prepare below.
            $parts[] = $wpdb->prepare( '%i TO %i', $item['live'], $item['bak'] );
        }
        foreach ( $map as $item ) {
            if ( empty( $item['temp'] ) ) {
                continue;
            }
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Both identifiers are passed to prepare below.
            $parts[] = $wpdb->prepare( '%i TO %i', $item['temp'], $item['live'] );
        }
        if ( !$parts ) {
            throw new \RuntimeException(esc_html__( 'Nothing to swap into place.', 'snapshotify' ));
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One session flag for the atomic rename that follows.
        $wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' );
        $rename = 'RENAME TABLE ' . implode( ', ', $parts );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Atomic multi-table rename; each identifier was passed through wpdb::prepare %i.
        $result = $wpdb->query( $rename );
        if ( $result === false || $wpdb->last_error ) {
            throw new \RuntimeException(esc_html( 'Could not swap in the imported tables: ' . $wpdb->last_error ));
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore the session flag after the swap.
        $wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1' );
        $this->state['db_swap_map'] = $map;
        $this->state['db_swapped'] = true;
        $this->saveState();
        $this->dropRelationsWithPrefix( $tempPrefix );
        $this->retargetSwappedViews( $tempPrefix, $livePrefix );
        // translators: %d: number of imported tables moved into place.
        $this->log( sprintf( __( 'Swapped in %d imported tables', 'snapshotify' ), count( $imported ) ) );
    }

    /**
     * View bodies still name the temporary tables they were created against.
     * Recreate any view whose definition still mentions that prefix.
     */
    protected function retargetSwappedViews( $tempPrefix, $livePrefix ) {
        global $wpdb;
        foreach ( $this->relationsWithPrefix( $livePrefix ) as $relation ) {
            if ( ($relation['type'] ?? '') !== 'VIEW' ) {
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Reads one swapped view so its table references can be pointed at the live names.
            $row = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE VIEW %i', $relation['name'] ), ARRAY_N );
            $create = (string) ($row[1] ?? '');
            if ( $create === '' || strpos( $create, '`' . $tempPrefix ) === false ) {
                continue;
            }
            $create = preg_replace( '/DEFINER=`[^`]*`@`[^`]*`\\s*/', '', $create );
            $create = str_replace( '`' . $tempPrefix, '`' . $livePrefix, (string) $create );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Replaces a view that still points at temporary restore tables.
            $wpdb->query( $wpdb->prepare( 'DROP VIEW IF EXISTS %i', $relation['name'] ) );
            $wpdb->last_error = '';
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- CREATE VIEW text comes from SHOW CREATE VIEW with the temporary prefix rewritten to the live one.
            $result = $wpdb->query( $create );
            if ( $result === false || $wpdb->last_error ) {
                throw new \RuntimeException(esc_html( 'Could not retarget view ' . $relation['name'] . ': ' . $wpdb->last_error ));
            }
        }
    }

    /**
     * Put siteurl, home, and the operator session back onto the tables that
     * just became live. Migration still rewrites source URLs inside content;
     * these two options have to stay on this site or the next request follows
     * the backup's address. The session is the one captured when the restore
     * was confirmed.
     */
    protected function restoreLiveAddressesAndSession() {
        if ( function_exists( 'wp_cache_flush' ) ) {
            wp_cache_flush();
        }
        $siteurl = $this->state['target_siteurl'] ?? null;
        $home = $this->state['target_home'] ?? null;
        if ( is_string( $siteurl ) && $siteurl !== '' ) {
            update_option( 'siteurl', $siteurl );
        }
        if ( is_string( $home ) && $home !== '' ) {
            update_option( 'home', $home );
        }
        $this->log( __( 'Kept this site\'s siteurl and home', 'snapshotify' ) );
        $data = Storage::readJsonFile( self::reloginPath() );
        $login = ( is_array( $data ) ? (string) ($data['user_login'] ?? '') : '' );
        $tokens = ( is_array( $data ) ? $data['session_tokens'] ?? null : null );
        if ( $login !== '' && is_array( $tokens ) ) {
            $user = get_user_by( 'login', $login );
            if ( $user instanceof \WP_User ) {
                update_user_meta( $user->ID, 'session_tokens', $tokens );
                // translators: %s: account login whose session was preserved.
                $this->log( sprintf( __( 'Kept the active session for %s', 'snapshotify' ), $login ) );
            }
        }
    }

    /**
     * Undo a swap, or drop an import that never went live.
     */
    protected function rollbackDatabase() {
        if ( !empty( $this->state['db_bak_dropped'] ) ) {
            return;
        }
        if ( !empty( $this->state['db_swapped'] ) && !empty( $this->state['db_swap_map'] ) ) {
            $this->reverseSwap( (array) $this->state['db_swap_map'] );
            $this->state['db_swapped'] = false;
            $this->log( __( 'Rolled the database back to the tables from before this restore', 'snapshotify' ) );
        }
        $tempPrefix = (string) ($this->state['db_temp_prefix'] ?? '');
        if ( $tempPrefix !== '' ) {
            $this->dropRelationsWithPrefix( $tempPrefix );
        }
        if ( function_exists( 'wp_cache_flush' ) ) {
            wp_cache_flush();
        }
        $this->saveState();
    }

    /**
     * @param array<int,array{live:string,temp:?string,bak:string,existed:bool}> $map
     */
    protected function reverseSwap( array $map ) {
        global $wpdb;
        $parts = [];
        foreach ( $map as $item ) {
            if ( empty( $item['temp'] ) || empty( $item['live'] ) ) {
                continue;
            }
            if ( !$this->relationExists( $item['live'] ) ) {
                continue;
            }
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Both identifiers are passed to prepare below.
            $parts[] = $wpdb->prepare( '%i TO %i', $item['live'], $item['temp'] );
        }
        foreach ( $map as $item ) {
            if ( empty( $item['existed'] ) || empty( $item['bak'] ) || empty( $item['live'] ) ) {
                continue;
            }
            if ( !$this->relationExists( $item['bak'] ) ) {
                continue;
            }
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Both identifiers are passed to prepare below.
            $parts[] = $wpdb->prepare( '%i TO %i', $item['bak'], $item['live'] );
        }
        if ( !$parts ) {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One session flag for the atomic rename that follows.
        $wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Reverses the restore swap in one statement.
        $result = $wpdb->query( 'RENAME TABLE ' . implode( ', ', $parts ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore the session flag after the swap.
        $wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1' );
        if ( $result === false || $wpdb->last_error ) {
            throw new \RuntimeException('Could not roll back the database swap: ' . $wpdb->last_error);
        }
    }

    /**
     * Drop the preserved pre-restore tables. Called only after the restore has
     * finished successfully.
     */
    protected function dropPreservedTables() {
        if ( !empty( $this->state['db_bak_dropped'] ) || empty( $this->state['db_swapped'] ) ) {
            $this->state['db_bak_dropped'] = true;
            return;
        }
        foreach ( (array) ($this->state['db_swap_map'] ?? []) as $item ) {
            if ( !empty( $item['existed'] ) && !empty( $item['bak'] ) ) {
                $this->dropOneRelation( $item['bak'] );
            }
        }
        $bakPrefix = (string) ($this->state['db_bak_prefix'] ?? '');
        if ( $bakPrefix !== '' ) {
            $this->dropRelationsWithPrefix( $bakPrefix );
        }
        $this->state['db_bak_dropped'] = true;
        $this->saveState();
    }

    /**
     * @return array<int,array{name:string,type:string}>
     */
    protected function relationsWithPrefix( $prefix ) {
        global $wpdb;
        if ( $prefix === '' || !preg_match( '/^[A-Za-z0-9_]+$/', $prefix ) ) {
            return [];
        }
        $like = $wpdb->esc_like( $prefix ) . '%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lists relations for one restore prefix.
        $rows = ( $wpdb->get_results( $wpdb->prepare( 'SHOW FULL TABLES LIKE %s', $like ), ARRAY_N ) ?: [] );
        $out = [];
        foreach ( $rows as $row ) {
            $name = (string) ($row[0] ?? '');
            if ( $name === '' || strpos( $name, $prefix ) !== 0 ) {
                continue;
            }
            $out[] = [
                'name' => $name,
                'type' => (string) ($row[1] ?? 'BASE TABLE'),
            ];
        }
        return $out;
    }

    protected function relationExists( $name ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks one table or view before renaming it.
        $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) );
        return $found === $name;
    }

    protected function dropRelationsWithPrefix( $prefix ) {
        $relations = $this->relationsWithPrefix( $prefix );
        usort( $relations, function ( $a, $b ) {
            $av = ( ($a['type'] ?? '') === 'VIEW' ? 0 : 1 );
            $bv = ( ($b['type'] ?? '') === 'VIEW' ? 0 : 1 );
            return $av <=> $bv;
        } );
        foreach ( $relations as $relation ) {
            $this->dropOneRelation( $relation['name'], $relation['type'] );
        }
    }

    protected function dropOneRelation( $name, $type = null ) {
        global $wpdb;
        if ( $type === null ) {
            foreach ( $this->relationsWithPrefix( $name ) as $relation ) {
                if ( $relation['name'] === $name ) {
                    $type = $relation['type'];
                    break;
                }
            }
        }
        if ( $type === 'VIEW' ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Drops a restore working view.
            $wpdb->query( $wpdb->prepare( 'DROP VIEW IF EXISTS %i', $name ) );
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Drops a restore working table.
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $name ) );
    }

    /**
     * Cross-site migration: rewrites source-site URLs and abspath in every
     * table where they appear, with serialization-aware handling. Skipped
     * entirely when the manifest's site_url/home_url/abspath all match the
     * target — i.e. same-site restore needs no extra work.
     */
    protected function migrateTick( $deadline ) {
        global $wpdb;
        $manifest = (array) ($this->state['manifest'] ?? []);
        if ( $this->state['migrate_state'] === null ) {
            $pairs = $this->migrationPairs( $manifest );
            if ( empty( $pairs ) ) {
                // Restoring a site onto itself. The post-restore repairs that follow
                // (deactivating login-URL and SSL plugins, clearing licence caches)
                // exist to keep a MIGRATED site reachable — applying them here would
                // silently switch off the owner's own security plugins.
                $this->state['is_migration'] = false;
                $this->log( __( 'Same-site restore detected; no migration needed', 'snapshotify' ) );
                $this->advanceTo( 'restore_uploads', 60, __( 'Restoring uploads', 'snapshotify' ) );
                return;
            }
            $this->state['is_migration'] = true;
            $migrator = new Migrator($pairs);
            $this->state['migrate_state'] = $migrator->initState();
            $sample = array_slice( array_keys( $pairs ), 0, 3 );
            // translators: %1$d: number of tables being migrated, %2$s: comma-separated list of sample search strings being replaced.
            $this->log( sprintf( __( 'Migrating %1$d table(s); rewriting %2$s', 'snapshotify' ), count( $this->state['migrate_state']['tables'] ), implode( ', ', $sample ) ) );
        } else {
            // Reconstruct migrator from preserved pairs.
            $migrator = new Migrator($this->state['migrate_state']['pairs']);
        }
        $this->state['migrate_state'] = $migrator->tick( $this->state['migrate_state'], $deadline );
        $totalRows = max( 1, (int) ($this->state['migrate_state']['rows_total'] + $this->state['migrate_state']['rows_done']) );
        $done = (int) $this->state['migrate_state']['rows_done'];
        // Migration takes 50–60% of overall progress.
        $this->state['progress'] = (int) min( 60, 50 + $done / max( 1, $totalRows ) * 10 );
        // translators: %d: number of database rows updated so far.
        $this->state['message'] = sprintf( __( 'Migrating data (%d rows updated)', 'snapshotify' ), (int) $this->state['migrate_state']['changes'] );
        if ( !empty( $this->state['migrate_state']['completed'] ) ) {
            // translators: %1$d: total rows scanned, %2$d: number of rows updated.
            $this->log( sprintf( __( 'Migration complete (%1$d rows scanned, %2$d updated)', 'snapshotify' ), (int) $this->state['migrate_state']['rows_done'], (int) $this->state['migrate_state']['changes'] ) );
            $this->advanceTo( 'restore_uploads', 60, __( 'Restoring uploads', 'snapshotify' ) );
        }
    }

    /**
     * Build the search/replace map from manifest vs current site. Empty result
     * means same-site restore — skip the migrate step entirely.
     *
     * A single literal pair per URL is not enough. The same address appears in
     * the database in several encodings, and missing one leaves a site that loads
     * but still points at the old host in ways the user only finds later:
     *
     *   https://old.com        plain text, post_content, options
     *   https:\/\/old.com      JSON — every page builder (Elementor, Divi,
     *                          WPBakery) and Gutenberg block attributes
     *   https%3A%2F%2Fold.com  percent-encoded, in query strings and redirects
     *   //old.com              protocol-relative, common in older themes
     *   http://old.com         pre-SSL content
     *   https://www.old.com    when the site was reachable both ways
     *
     * Migrator sorts by source length descending and strtr() is longest-match, so
     * the more specific variants always win over the shorter ones.
     */
    protected function migrationPairs( array $manifest ) {
        $pairs = [];
        // Captured before the import replaced wp_options. Reading site_url() after
        // the swap would return the backup's own address and skip the rewrite.
        $targetSite = (string) ($this->state['target_site_url'] ?? site_url());
        $targetHome = (string) ($this->state['target_home_url'] ?? home_url());
        $this->addUrlPairs( $pairs, (string) ($manifest['site_url'] ?? ''), $targetSite );
        $this->addUrlPairs( $pairs, (string) ($manifest['home_url'] ?? ''), $targetHome );
        // Filesystem paths only need the plain and JSON-escaped forms — they show
        // up in serialized settings and in page-builder JSON, but never
        // percent-encoded or scheme-prefixed.
        $this->addPathPairs( $pairs, (string) ($manifest['abspath'] ?? ''), wp_normalize_path( ABSPATH ) );
        $this->addPathPairs( $pairs, (string) ($manifest['content_dir'] ?? ''), wp_normalize_path( WP_CONTENT_DIR ) );
        return $pairs;
    }

    /**
     * Add every form of $from → $to that can appear in the database.
     */
    protected function addUrlPairs( array &$pairs, $from, $to ) {
        $from = $this->norm( $from );
        $to = $this->norm( $to );
        if ( $from === '' || $to === '' || $from === $to ) {
            return;
        }
        $fromHost = wp_parse_url( $from, PHP_URL_HOST );
        $toScheme = ( wp_parse_url( $to, PHP_URL_SCHEME ) ?: 'https' );
        if ( !$fromHost ) {
            return;
        }
        // Everything after the scheme, e.g. "old.com/blog".
        $fromRest = preg_replace( '#^[a-z][a-z0-9+.-]*://#i', '', $from );
        $toRest = preg_replace( '#^[a-z][a-z0-9+.-]*://#i', '', $to );
        // The source may have been reachable with and without www; both forms end
        // up in content, and both must land on the target's canonical URL.
        $fromRestAlt = ( strpos( $fromRest, 'www.' ) === 0 ? substr( $fromRest, 4 ) : 'www.' . $fromRest );
        foreach ( [$fromRest, $fromRestAlt] as $rest ) {
            // Both schemes of the source map to the target's actual scheme; a
            // protocol-relative source stays protocol-relative.
            $this->addEncodedPairs( $pairs, 'https://' . $rest, $toScheme . '://' . $toRest );
            $this->addEncodedPairs( $pairs, 'http://' . $rest, $toScheme . '://' . $toRest );
            $this->addEncodedPairs( $pairs, '//' . $rest, '//' . $toRest );
        }
    }

    protected function addPathPairs( array &$pairs, $from, $to ) {
        $from = $this->norm( $from );
        $to = $this->norm( $to );
        if ( $from === '' || $to === '' || $from === $to ) {
            return;
        }
        $this->set( $pairs, $from, $to );
        $this->set( $pairs, addcslashes( $from, '/' ), addcslashes( $to, '/' ) );
    }

    /**
     * One source string in each encoding WordPress content actually uses.
     */
    protected function addEncodedPairs( array &$pairs, $from, $to ) {
        $this->set( $pairs, $from, $to );
        // JSON escapes forward slashes — this is the page-builder case.
        $this->set( $pairs, addcslashes( $from, '/' ), addcslashes( $to, '/' ) );
        // urlencode/rawurlencode differ only on spaces, which URLs here won't have;
        // set() de-duplicates when they collapse to the same string.
        $this->set( $pairs, urlencode( $from ), urlencode( $to ) );
        $this->set( $pairs, rawurlencode( $from ), rawurlencode( $to ) );
    }

    /**
     * Record a pair unless it is a no-op or the key is already claimed by an
     * earlier (higher-priority) source.
     */
    protected function set( array &$pairs, $from, $to ) {
        if ( $from === '' || $from === $to || isset( $pairs[$from] ) ) {
            return;
        }
        $pairs[$from] = $to;
    }

    protected function norm( $value ) {
        return rtrim( (string) $value, '/' );
    }

    /**
     * Wipe the live target directory then copy the extracted equivalent over.
     * Done in chunks via copy_state so big trees don't blow the tick budget.
     */
    protected function copyTick(
        $deadline,
        $relPath,
        $nextStep,
        $nextProgress,
        $nextMessage
    ) {
        $absRoot = wp_normalize_path( untrailingslashit( ABSPATH ) );
        $live = $absRoot . '/' . $relPath;
        $source = $this->extractDir . $relPath;
        if ( !is_dir( $source ) ) {
            // translators: %s: relative path of the directory being skipped (e.g. wp-content/plugins).
            $this->log( sprintf( __( 'Skipping %s (not present in backup)', 'snapshotify' ), $relPath ) );
            $this->advanceTo( $nextStep, $nextProgress, $nextMessage );
            return;
        }
        if ( $this->state['copy_state'] === null ) {
            // Never wipe or overwrite the Snapshotify plugin that is *running this
            // restore*. The wipe/copy spans multiple HTTP requests; if we deleted our
            // own plugin folder and then yielded before copying it back, the next
            // loopback request would boot WordPress with no Snapshotify loaded — its
            // hooks would never fire and the restore would stall forever on a
            // half-restored site. Preserving the live copy keeps the runner alive.
            $preserve = $this->preservedEntries( $relPath );
            $this->state['copy_state'] = [
                'phase'      => 'wipe',
                'wipe_queue' => [$live],
                'copy_queue' => [[
                    'src'      => $source,
                    'dst'      => $live,
                    'preserve' => $preserve,
                ]],
                'preserve'   => $preserve,
                'rel'        => $relPath,
                'bytes_done' => 0,
            ];
            if ( !file_exists( $live ) ) {
                wp_mkdir_p( $live );
            }
        }
        $cs =& $this->state['copy_state'];
        $preserve = (array) ($cs['preserve'] ?? []);
        if ( $cs['phase'] === 'wipe' ) {
            while ( !empty( $cs['wipe_queue'] ) && microtime( true ) < $deadline ) {
                $dir = array_shift( $cs['wipe_queue'] );
                $this->wipeDirContents( $dir, $preserve );
            }
            if ( empty( $cs['wipe_queue'] ) ) {
                $cs['phase'] = 'copy';
            }
            if ( microtime( true ) >= $deadline ) {
                return;
            }
        }
        if ( $cs['phase'] === 'copy' ) {
            $bytesThisTick = 0;
            while ( !empty( $cs['copy_queue'] ) && microtime( true ) < $deadline && $bytesThisTick < self::COPY_BYTES_PER_TICK ) {
                $job = array_shift( $cs['copy_queue'] );
                // preserve only applies to the seeded top-level job; queued
                // sub-directories carry no preserve so a nested folder that happens to
                // share the name is still copied normally.
                $bytesThisTick += $this->copyDirShallow(
                    $job['src'],
                    $job['dst'],
                    $cs['copy_queue'],
                    (array) ($job['preserve'] ?? [])
                );
            }
            $cs['bytes_done'] += $bytesThisTick;
            if ( empty( $cs['copy_queue'] ) ) {
                // translators: %1$s: relative path restored (e.g. wp-content/uploads), %2$s: formatted total size copied.
                $this->log( sprintf( __( 'Restored %1$s (%2$s)', 'snapshotify' ), $relPath, size_format( $cs['bytes_done'], 1 ) ) );
                $this->state['copy_state'] = null;
                $this->advanceTo( $nextStep, $nextProgress, $nextMessage );
            }
        }
    }

    /**
     * Merge any wp-content files we haven't already restored individually
     * (mu-plugins, languages, drop-ins, custom dirs). Overwrite same-path
     * files; leave orphans alone.
     */
    protected function mergeOtherContent( $deadline ) {
        $absRoot = wp_normalize_path( untrailingslashit( ABSPATH ) );
        $source = $this->extractDir . 'wp-content';
        if ( !is_dir( $source ) ) {
            $this->advanceTo( 'restore_core', 93, __( 'Restoring core files', 'snapshotify' ) );
            return;
        }
        // plugins/themes/uploads are restored by their own steps; the drop-ins are
        // host-bound and intentionally never migrated (see SKIP_DROPINS). The
        // uploads directory is matched by its real name from the manifest, since a
        // site using the UPLOADS constant may not call it "uploads".
        $skipTopLevel = array_merge( ['plugins', 'themes', 'uploads'], self::SKIP_DROPINS );
        $uploadsRel = $this->uploadsRel();
        if ( strpos( $uploadsRel, 'wp-content/' ) === 0 ) {
            $skipTopLevel[] = substr( $uploadsRel, strlen( 'wp-content/' ) );
        }
        if ( $this->state['copy_state'] === null ) {
            $queue = [];
            foreach ( ( scandir( $source ) ?: [] ) as $entry ) {
                if ( $entry === '.' || $entry === '..' || in_array( $entry, $skipTopLevel, true ) ) {
                    continue;
                }
                $queue[] = [
                    'src' => $source . '/' . $entry,
                    'dst' => $absRoot . '/wp-content/' . $entry,
                ];
            }
            $this->state['copy_state'] = [
                'phase'      => 'copy',
                'copy_queue' => $queue,
                'bytes_done' => 0,
                'rel'        => 'wp-content',
            ];
        }
        $cs =& $this->state['copy_state'];
        $bytesThisTick = 0;
        while ( !empty( $cs['copy_queue'] ) && microtime( true ) < $deadline && $bytesThisTick < self::COPY_BYTES_PER_TICK ) {
            $job = array_shift( $cs['copy_queue'] );
            $bytesThisTick += $this->copyMerge( $job['src'], $job['dst'], $cs['copy_queue'] );
        }
        $cs['bytes_done'] += $bytesThisTick;
        if ( empty( $cs['copy_queue'] ) ) {
            // translators: %s: formatted total size of merged files.
            $this->log( sprintf( __( 'Merged other wp-content files (%s)', 'snapshotify' ), size_format( $cs['bytes_done'], 1 ) ) );
            $this->state['copy_state'] = null;
            $this->advanceTo( 'restore_core', 93, __( 'Restoring core files', 'snapshotify' ) );
        }
    }

    /**
     * Merge everything the archive holds OUTSIDE wp-content — WordPress core
     * (wp-admin, wp-includes), root entry points (index.php, wp-load.php…) and
     * any loose files a host or vendor dropped at the WP root. Only full-site
     * archives carry these; for a wp-content-only backup the queue comes out
     * empty and the step falls straight through.
     *
     * Merge, never wipe. The other restore steps wipe their target directory
     * first, but this tree contains the WordPress that is *running the restore*:
     * emptying wp-includes and then yielding between ticks would leave the next
     * loopback request with no WordPress to boot. Merging overwrites same-path
     * files and leaves anything else in place, so the site stays runnable at
     * every point in the copy.
     *
     * Ordering matters just as much as the merge. Directory trees (wp-admin,
     * wp-includes) are copied FIRST and the root PHP entry points — index.php,
     * wp-load.php, wp-settings.php — LAST, in a single uninterrupted pass. Each
     * tick is a separate HTTP request that has to boot WordPress, so landing a
     * new wp-settings.php while wp-includes still holds the old version leaves
     * every request in between booting a mismatched core. Identical files make
     * that invisible on a same-version restore, but restoring an archive taken
     * before a core update would fatal mid-restore and strand the site behind
     * the maintenance gate.
     */
    protected function mergeRootFiles( $deadline ) {
        $absRoot = wp_normalize_path( untrailingslashit( ABSPATH ) );
        if ( $this->state['copy_state'] === null ) {
            // wp-content has its own steps. manifest.json/database.sql are archive
            // metadata, not site files. SKIP_ROOT_FILES is server-owned config that
            // must never travel between sites — the scanner keeps most of it out of
            // new archives, but this is the layer that protects a restore from one
            // written before that guard existed.
            $skipTopLevel = array_merge( ['wp-content', 'manifest.json', 'database.sql'], self::SKIP_ROOT_FILES );
            // A relocated uploads basedir sitting outside wp-content is restored by
            // the uploads step (honouring the media toggle); without this it would
            // also be caught here and merged in regardless of that toggle.
            $uploadsRel = $this->uploadsRel();
            if ( strpos( $uploadsRel, 'wp-content/' ) !== 0 ) {
                $skipTopLevel[] = strtok( $uploadsRel, '/' );
            }
            $dirQueue = [];
            $fileQueue = [];
            foreach ( ( scandir( $this->extractDir ) ?: [] ) as $entry ) {
                if ( $entry === '.' || $entry === '..' || in_array( $entry, $skipTopLevel, true ) ) {
                    continue;
                }
                $job = [
                    'src' => $this->extractDir . $entry,
                    'dst' => $absRoot . '/' . $entry,
                ];
                if ( is_dir( $this->extractDir . $entry ) ) {
                    $dirQueue[] = $job;
                } else {
                    $fileQueue[] = $job;
                }
            }
            if ( empty( $dirQueue ) && empty( $fileQueue ) ) {
                $this->advanceTo( 'finalize', 96, __( 'Finalizing', 'snapshotify' ) );
                return;
            }
            $this->state['copy_state'] = [
                'phase'      => 'dirs',
                'copy_queue' => $dirQueue,
                'file_queue' => $fileQueue,
                'bytes_done' => 0,
                'rel'        => '',
            ];
        }
        $cs =& $this->state['copy_state'];
        if ( $cs['phase'] === 'dirs' ) {
            $bytesThisTick = 0;
            while ( !empty( $cs['copy_queue'] ) && microtime( true ) < $deadline && $bytesThisTick < self::COPY_BYTES_PER_TICK ) {
                $job = array_shift( $cs['copy_queue'] );
                $bytesThisTick += $this->copyMerge( $job['src'], $job['dst'], $cs['copy_queue'] );
            }
            $cs['bytes_done'] += $bytesThisTick;
            if ( !empty( $cs['copy_queue'] ) ) {
                return;
                // More of the core tree to copy — next tick continues.
            }
            $cs['phase'] = 'files';
        }
        // Root entry points, all in one go. This is deliberately not spread across
        // ticks or capped by the byte budget: they're a handful of small PHP files,
        // and the whole point is that no request ever observes a partial set.
        $ignored = [];
        foreach ( $cs['file_queue'] as $job ) {
            $cs['bytes_done'] += $this->copyMerge( $job['src'], $job['dst'], $ignored );
        }
        $cs['file_queue'] = [];
        // translators: %s: formatted total size of merged files.
        $this->log( sprintf( __( 'Restored core and root files (%s)', 'snapshotify' ), size_format( $cs['bytes_done'], 1 ) ) );
        $this->state['copy_state'] = null;
        $this->advanceTo( 'finalize', 96, __( 'Finalizing', 'snapshotify' ) );
    }

    protected function finalize() {
        global $wpdb;
        // Runs before the row is flipped back, so a failure here still surfaces as
        // a failed restore rather than a silently half-repaired site.
        $this->applyMigrationRepairs();
        // The new tables are in place and the later steps finished. The copies
        // kept aside can go; until this line a failure puts them back.
        $this->dropPreservedTables();
        // Restore complete — flip the backup row's status back so it appears
        // normally again in the list.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore complete returns the plugin's custom backup row to completed.
        $wpdb->update(
            Backuper::tableName(),
            [
                'status' => 'completed',
            ],
            [
                'id' => $this->backupId,
            ],
            ['%s'],
            ['%d']
        );
        // Best-effort cache flush so the new state is visible immediately.
        if ( function_exists( 'wp_cache_flush' ) ) {
            wp_cache_flush();
        }
        self::disableMaintenance();
        $this->cleanupTemp();
    }

    /**
     * Repair option and meta keys that embed the table prefix.
     *
     * The SQL importer rewrites prefixes in table NAMES, so the dump's tables
     * land where the target's wp-config.php expects them. But WordPress also
     * stores the prefix inside the data: the roles definition lives in
     * `{prefix}user_roles` (wp_options) and every user's role lives in
     * `{prefix}capabilities` (wp_usermeta). Import a site whose prefix differs
     * from the target's and those keys arrive still carrying the SOURCE prefix —
     * WordPress looks up the target-prefixed names, finds nothing, and concludes
     * that no roles exist and no user has any capability. The result is a total
     * lockout from wp-admin ("Sorry, you are not allowed to access this page")
     * that can only be undone with direct database surgery. It also defeats the
     * re-login token, which checks manage_options before handing back a session.
     *
     * Options are rewritten by exact name — `user_roles` is the only prefixed
     * option core defines, so a targeted swap avoids collateral damage to plugin
     * options that merely happen to start with the same string. User meta gets a
     * blanket prefix swap, matching what other migration tools do: a usermeta key
     * beginning with the table prefix is prefix-derived by convention.
     *
     * Multisite installs additionally key off the blog ID
     * (`{prefix}{blog_id}_capabilities`); those are left alone here.
     */
    protected function repairPrefixedKeys( $sourcePrefix ) {
        global $wpdb;
        $sourcePrefix = (string) $sourcePrefix;
        $targetPrefix = (string) $wpdb->prefix;
        if ( $sourcePrefix === '' || $sourcePrefix === $targetPrefix ) {
            return;
        }
        // Defensive: a target-named row shouldn't exist (the whole table came from
        // the dump), but option_name is UNIQUE so a stray one would fail the swap.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore repairs prefix-derived keys in the freshly imported tables.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s', $wpdb->options, $targetPrefix . 'user_roles' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore repairs prefix-derived keys in the freshly imported tables.
        $roles = (int) $wpdb->query( $wpdb->prepare(
            'UPDATE %i SET option_name = %s WHERE option_name = %s',
            $wpdb->options,
            $targetPrefix . 'user_roles',
            $sourcePrefix . 'user_roles'
        ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore repairs prefix-derived keys in the freshly imported tables.
        $meta = (int) $wpdb->query( $wpdb->prepare(
            'UPDATE %i SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s',
            $wpdb->usermeta,
            $targetPrefix,
            strlen( $sourcePrefix ) + 1,
            $wpdb->esc_like( $sourcePrefix ) . '%'
        ) );
        // The object cache still holds pre-import lookups for these keys.
        if ( function_exists( 'wp_cache_flush' ) ) {
            wp_cache_flush();
        }
        // translators: %1$s: source table prefix, %2$s: target table prefix, %3$d: number of user meta rows updated.
        $this->log( sprintf(
            __( 'Repaired role and capability keys for prefix change %1$s → %2$s (%3$d user meta rows)', 'snapshotify' ),
            $sourcePrefix,
            $targetPrefix,
            $meta
        ) );
        if ( $roles < 1 ) {
            $this->log( __( 'Warning: no user_roles option was found to re-key; check user roles after the restore', 'snapshotify' ) );
        }
    }

    /**
     * Guarantee Snapshotify is present in the freshly imported active_plugins so
     * the loopback runner survives into the next request. We read straight from
     * the DB because the object cache still holds the pre-import (target's) list,
     * and write back through update_option so both this request and the next
     * loopback see the corrected value. The source site's own plugins are left
     * intact in the list — their files arrive in the restore_plugins step and
     * they reactivate normally once present.
     */
    protected function ensureSelfActive() {
        global $wpdb;
        $basename = ( defined( 'SNAPSHOTIFY_BASENAME' ) ? SNAPSHOTIFY_BASENAME : 'snapshotify/snapshotify.php' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must read the just-imported value, bypassing the stale object cache.
        $raw = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, 'active_plugins' ) );
        $active = self::activePluginsFromStored( $raw );
        if ( !in_array( $basename, $active, true ) ) {
            $active[] = $basename;
            // This is a deliberate full rewrite (target's list → imported list +
            // self); let it past guardActivePlugins, which otherwise blocks removals.
            self::$allowActivePluginsRewrite = true;
            update_option( 'active_plugins', $active );
            self::$allowActivePluginsRewrite = false;
            $this->log( __( 'Re-activated Snapshotify to keep the restore running', 'snapshotify' ) );
        }
    }

    /**
     * While a restore is mid-swap, stop WordPress from persisting the
     * auto-deactivation of plugins whose files haven't been copied back yet. The
     * Plugins screen runs validate_active_plugins() → deactivate_plugins() for any
     * active plugin with a missing file, which would permanently strip the entire
     * imported set before restore_plugins lands the files. We let additions
     * through (and our own ensureSelfActive rewrite) but block removals by keeping
     * the union; genuinely-gone plugins get cleaned up normally once the restore
     * finishes and maintenance lifts.
     *
     * Hooked on 'pre_update_option_active_plugins' from Restore\Handler.
     */
    public static function guardActivePlugins( $value, $old_value ) {
        if ( self::$allowActivePluginsRewrite || !self::isMaintenanceActive() ) {
            return $value;
        }
        $value = (array) $value;
        $old_value = (array) $old_value;
        $removed = array_diff( $old_value, $value );
        if ( empty( $removed ) ) {
            return $value;
            // pure addition / no-op — allow
        }
        return array_values( array_unique( array_merge( $value, $old_value ) ) );
    }

    protected function fail( $message ) {
        try {
            $this->rollbackDatabase();
        } catch ( \Throwable $rollbackError ) {
            $message .= ' ' . $rollbackError->getMessage();
        }
        $this->state['step'] = 'failed';
        $this->state['message'] = $message;
        $this->log( 'ERROR: ' . $message );
        // Backup itself is fine; flip the row back so the user can retry / delete.
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore failure returns the backup row to completed so it can be retried or deleted.
        $wpdb->update(
            Backuper::tableName(),
            [
                'status' => 'completed',
            ],
            [
                'id' => $this->backupId,
            ],
            ['%s'],
            ['%d']
        );
        // The site is in an unknown half-restored state, but pinning it offline
        // forever helps no one — lift maintenance so the admin can assess/retry.
        self::disableMaintenance();
        $this->saveState();
        $this->emit( 'snapshotify_restore_failed', [
            'error' => $message,
        ] );
    }

    /**
     * Fire a restore lifecycle action for listeners (email notifications, and
     * anything a site adds on top). Listener failures are contained so a broken
     * mail setup can't derail a restore or mask the original error.
     *
     * @param string $hook    Action name. Receives (int $backupId, array $context).
     * @param array  $context Event details, merged with the common fields below.
     */
    protected function emit( $hook, array $context = [] ) {
        $context = array_merge( [
            'duration' => max( 0, time() - (int) ($this->state['started_at'] ?? time()) ),
        ], $context );
        try {
            do_action( $hook, $this->backupId, $context );
        } catch ( \Throwable $e ) {
            // Deliberately swallowed — see the docblock.
        }
    }

    // ────────────────────────────────────────────────────────────
    // Filesystem helpers
    // ────────────────────────────────────────────────────────────
    protected function wipeDirContents( $dir, array $preserve = [] ) {
        if ( !is_dir( $dir ) ) {
            return;
        }
        foreach ( ( scandir( $dir ) ?: [] ) as $entry ) {
            if ( $entry === '.' || $entry === '..' ) {
                continue;
            }
            if ( in_array( $entry, $preserve, true ) ) {
                continue;
            }
            $full = $dir . '/' . $entry;
            if ( is_link( $full ) || is_file( $full ) ) {
                Utils::deleteFile( $full );
            } elseif ( is_dir( $full ) ) {
                Utils::deleteDir( $full, true );
            }
        }
    }

    protected function rrmdir( $dir ) {
        Utils::deleteDir( $dir, true );
    }

    /**
     * Copy contents of one dir into another. Subdirectories are pushed onto
     * $copyQueue for the next tick so we yield within the budget.
     * Returns bytes copied.
     */
    protected function copyDirShallow(
        $src,
        $dst,
        array &$copyQueue,
        array $preserve = []
    ) {
        if ( !is_dir( $src ) ) {
            return 0;
        }
        if ( !file_exists( $dst ) ) {
            wp_mkdir_p( $dst );
        }
        $bytes = 0;
        foreach ( ( scandir( $src ) ?: [] ) as $entry ) {
            if ( $entry === '.' || $entry === '..' ) {
                continue;
            }
            if ( in_array( $entry, $preserve, true ) ) {
                // Skip restoring over a preserved entry (the running plugin). The
                // live copy stays in place so this restore can keep executing.
                continue;
            }
            $s = $src . '/' . $entry;
            $d = $dst . '/' . $entry;
            if ( is_dir( $s ) ) {
                $copyQueue[] = [
                    'src' => $s,
                    'dst' => $d,
                ];
            } elseif ( is_file( $s ) ) {
                if ( Utils::copyFile( $s, $d ) ) {
                    $bytes += (int) @filesize( $s );
                }
            }
        }
        return $bytes;
    }

    /**
     * Same as copyDirShallow but doesn't need a separate wipe phase — used by
     * the merge-other step.
     */
    protected function copyMerge( $src, $dst, array &$copyQueue ) {
        if ( $this->isSkippedRestoreEntry( $src ) ) {
            return 0;
        }
        if ( is_file( $src ) ) {
            if ( !file_exists( dirname( $dst ) ) ) {
                wp_mkdir_p( dirname( $dst ) );
            }
            return ( Utils::copyFile( $src, $dst ) ? (int) @filesize( $src ) : 0 );
        }
        if ( is_dir( $src ) ) {
            if ( !file_exists( $dst ) ) {
                wp_mkdir_p( $dst );
            }
            $bytes = 0;
            foreach ( ( scandir( $src ) ?: [] ) as $entry ) {
                if ( $entry === '.' || $entry === '..' ) {
                    continue;
                }
                $copyQueue[] = [
                    'src' => $src . '/' . $entry,
                    'dst' => $dst . '/' . $entry,
                ];
            }
            return $bytes;
        }
        return 0;
    }

    /**
     * Extracted entries the restore must never copy onto the target, matched
     * anywhere in the merge queues. Currently the source host's must-use plugins
     * (see SKIP_MUPLUGINS).
     */
    protected function isSkippedRestoreEntry( $src ) {
        $extract = wp_normalize_path( untrailingslashit( $this->extractDir ) );
        $path = wp_normalize_path( $src );
        if ( strpos( $path, $extract . '/' ) !== 0 ) {
            return false;
        }
        $rel = substr( $path, strlen( $extract ) + 1 );
        $prefix = 'wp-content/mu-plugins/';
        if ( strpos( $rel, $prefix ) !== 0 ) {
            return false;
        }
        // Only the entry directly inside mu-plugins is matched, so a file that
        // happens to share a name deeper in a legitimate mu-plugin still copies.
        $entry = strtok( substr( $rel, strlen( $prefix ) ), '/' );
        return $entry !== false && in_array( $entry, self::SKIP_MUPLUGINS, true );
    }

    /**
     * Repairs that only make sense after a cross-site migration. Each one exists
     * because the source database describes a site that no longer matches where
     * it now lives.
     */
    protected function applyMigrationRepairs() {
        if ( empty( $this->state['is_migration'] ) ) {
            return;
        }
        $this->deactivateUnreachablePlugins();
        $this->resetPermalinksIfUnsupported();
        // Elementor caches rendered CSS keyed to absolute URLs, in post meta and
        // options. Left alone, the migrated site serves stylesheets still pointing
        // at the old domain until each page is edited and re-saved.
        if ( function_exists( 'delete_post_meta_by_key' ) ) {
            foreach ( ['_elementor_css', '_elementor_element_cache', '_elementor_page_assets'] as $key ) {
                delete_post_meta_by_key( $key );
            }
            foreach ( ['_elementor_global_css', '_elementor_assets_data', 'elementor-custom-breakpoints-files'] as $option ) {
                delete_option( $option );
            }
        }
        // Freemius caches licence/API responses against the site URL. Clearing the
        // caches makes it re-check for the new address. The accounts themselves are
        // deliberately left in place: they are the site owner's licence records, and
        // deleting them would silently deactivate every Freemius plugin on a site
        // the operator may well intend to keep.
        delete_option( 'fs_api_cache' );
        delete_option( 'fs_dbg_api_cache' );
        if ( function_exists( 'wp_cache_flush' ) ) {
            wp_cache_flush();
        }
    }

    /**
     * Switch off plugins that would leave the migrated site unreachable. Reads
     * active_plugins straight from the database because the object cache still
     * holds pre-import values, and writes through update_option so the change is
     * visible to the next request.
     */
    protected function deactivateUnreachablePlugins() {
        global $wpdb;
        $blocked = self::DEACTIVATE_ON_MIGRATION;
        if ( !is_ssl() ) {
            $blocked = array_merge( $blocked, self::DEACTIVATE_WHEN_NOT_SSL );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must read the just-imported value, bypassing the stale object cache.
        $raw = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, 'active_plugins' ) );
        $active = self::activePluginsFromStored( $raw );
        if ( empty( $active ) ) {
            return;
        }
        $removed = [];
        $kept = [];
        foreach ( $active as $basename ) {
            $dir = strtok( (string) $basename, '/' );
            if ( $dir !== false && in_array( $dir, $blocked, true ) ) {
                $removed[] = $basename;
                continue;
            }
            $kept[] = $basename;
        }
        if ( empty( $removed ) ) {
            return;
        }
        // guardActivePlugins() blocks removals while maintenance is on; this is a
        // deliberate one, so let it through.
        self::$allowActivePluginsRewrite = true;
        update_option( 'active_plugins', array_values( $kept ) );
        self::$allowActivePluginsRewrite = false;
        // translators: %s: comma-separated list of deactivated plugin files.
        $this->log( sprintf( __( 'Deactivated plugins that would block access to the migrated site: %s', 'snapshotify' ), implode( ', ', $removed ) ) );
    }

    /**
     * A migrated site inherits the source's permalink structure, but the rewrite
     * rules that make it work live in .htaccess — which is host-specific and
     * never restored. On a target without mod_rewrite every URL except the home
     * page would 404, so fall back to plain permalinks and say so.
     */
    protected function resetPermalinksIfUnsupported() {
        global $wp_rewrite, $is_apache;
        if ( !isset( $wp_rewrite ) || !$wp_rewrite->using_permalinks() ) {
            return;
        }
        if ( empty( $is_apache ) || !function_exists( 'apache_mod_loaded' ) ) {
            // Non-Apache (or no way to tell): nginx handles rewrites in server config
            // and usually works. Just refresh the rules.
            flush_rewrite_rules( false );
            return;
        }
        if ( apache_mod_loaded( 'mod_rewrite', false ) ) {
            flush_rewrite_rules( false );
            return;
        }
        $wp_rewrite->set_permalink_structure( '' );
        $this->log( __( 'This server has no mod_rewrite, so permalinks were reset to plain to keep every page reachable. Re-save Settings → Permalinks once rewriting is available.', 'snapshotify' ) );
    }

    protected function cleanupTemp() {
        if ( !is_dir( $this->tempDir ) ) {
            return;
        }
        $this->rrmdir( $this->tempDir );
    }

    // ────────────────────────────────────────────────────────────
    // Maintenance gate
    // ────────────────────────────────────────────────────────────
    /**
     * active_plugins from a restored options table.
     *
     * The value comes from backup SQL, so it is not trusted enough for
     * maybe_unserialize(), which can instantiate objects. The option is a list
     * of plugin basenames. Anything that is not a string is dropped.
     *
     * @param mixed $raw
     * @return string[]
     */
    public static function activePluginsFromStored( $raw ) {
        if ( !is_string( $raw ) || $raw === '' ) {
            return [];
        }
        if ( function_exists( 'is_serialized' ) && !is_serialized( $raw ) ) {
            return [];
        }
        if ( !function_exists( 'is_serialized' ) && !self::looksSerialized( $raw ) ) {
            return [];
        }
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- allowed_classes false: a crafted backup must not instantiate objects.
        $active = unserialize( trim( $raw ), [
            'allowed_classes' => false,
        ] );
        if ( !is_array( $active ) ) {
            return [];
        }
        $clean = [];
        foreach ( $active as $item ) {
            if ( is_string( $item ) && $item !== '' ) {
                $clean[] = $item;
            }
        }
        return $clean;
    }

    /**
     * Fallback used when WordPress is not loaded (the unit test). Production
     * uses is_serialized().
     */
    protected static function looksSerialized( $raw ) {
        $data = trim( (string) $raw );
        if ( $data === 'N;' || strlen( $data ) < 4 || $data[1] !== ':' ) {
            return false;
        }
        $last = substr( $data, -1 );
        if ( $last !== ';' && $last !== '}' ) {
            return false;
        }
        $token = $data[0];
        if ( $token === 'a' || $token === 'O' || $token === 's' ) {
            return preg_match( '/^' . $token . ':[0-9]+:/s', $data ) === 1;
        }
        return false;
    }

    protected static function maintenanceFlagPath() {
        // Lives in the plugin upload dir (outside the restore temp dir, which gets
        // wiped on cleanup) so it survives until we explicitly clear it.
        return Storage::root() . Storage::MAINTENANCE_BASENAME;
    }

    /**
     * Create or refresh the maintenance flag. Refreshing (touch) on every
     * destructive tick keeps the stale-detection window from tripping while a
     * legitimately long restore is still making progress.
     */
    public static function enableMaintenance() {
        Backuper::ensureBackupDir();
        $path = self::maintenanceFlagPath();
        if ( !is_file( $path ) ) {
            Storage::writeGuarded( $path, '' );
        } else {
            Utils::touchFile( $path );
        }
    }

    public static function disableMaintenance() {
        Utils::deleteFile( self::maintenanceFlagPath() );
    }

    /**
     * Whether ordinary front-end visitors should currently see a maintenance
     * page. Self-heals if the flag is stale (restore crashed without clearing).
     */
    public static function isMaintenanceActive() {
        $flag = self::maintenanceFlagPath();
        if ( !file_exists( $flag ) ) {
            return false;
        }
        $age = time() - (int) @filemtime( $flag );
        if ( $age > self::MAINTENANCE_MAX_SECONDS ) {
            self::disableMaintenance();
            return false;
        }
        return true;
    }

    // ────────────────────────────────────────────────────────────
    // One-time re-login (survives the users-table swap)
    // ────────────────────────────────────────────────────────────
    //
    // Restoring a backup from another site replaces wp_users/wp_usermeta, which
    // invalidates the operator's auth cookie (different password hash + session
    // tokens) — they get bounced to the login screen mid-restore. To avoid that,
    // we mint a single-use token when the restore starts and hand it to the
    // browser. When the operator's session breaks, the JS posts the token to the
    // public relogin endpoint, which re-establishes a session as the *same*
    // operator on the migrated site (matched by login/email). No privilege
    // escalation: it only ever re-logs-in an account that was already an admin.
    protected static function reloginPath() {
        // Lives in the plugin upload dir so it survives both the DB import (which
        // replaces wp_options) and the uploads wipe (that dir is preserved).
        return Storage::root() . Storage::RELOGIN_BASENAME;
    }

    /**
     * Capture the operator and mint a single-use re-login token. Only the hash is
     * stored; the plaintext is returned to the authenticated caller (the JS).
     */
    public static function primeRelogin( \WP_User $user ) {
        Backuper::ensureBackupDir();
        $token = wp_generate_password( 40, false, false );
        $sessions = get_user_meta( $user->ID, 'session_tokens', true );
        Storage::writeJsonFile( self::reloginPath(), [
            'token_hash'     => hash( 'sha256', $token ),
            'user_login'     => $user->user_login,
            'user_email'     => $user->user_email,
            'expires'        => time() + self::RELOGIN_TTL_SECONDS,
            'session_tokens' => ( is_array( $sessions ) ? $sessions : [] ),
        ] );
        return $token;
    }

    /**
     * Validate a re-login token and return the matching admin user on the
     * (possibly migrated) site, or null. Burns the token on a successful match so
     * it can't be replayed.
     */
    public static function consumeRelogin( $token ) {
        $path = self::reloginPath();
        if ( (string) $token === '' || !file_exists( $path ) ) {
            return null;
        }
        $data = Storage::readJsonFile( $path );
        if ( !is_array( $data ) || (int) ($data['expires'] ?? 0) < time() ) {
            Utils::deleteFile( $path );
            return null;
        }
        // Constant-time compare; on mismatch leave the file so a genuine token can
        // still be used (e.g. a stray/duplicated request).
        if ( !hash_equals( (string) ($data['token_hash'] ?? ''), hash( 'sha256', (string) $token ) ) ) {
            return null;
        }
        // Good token — single use.
        Utils::deleteFile( $path );
        // Prefer the same operator account if it survived the migration (same-site
        // restore, or the operator also existed on the source).
        $user = get_user_by( 'login', (string) ($data['user_login'] ?? '') );
        if ( !$user && !empty( $data['user_email'] ) ) {
            $user = get_user_by( 'email', (string) $data['user_email'] );
        }
        // Cross-site migration: the operator's account usually doesn't exist on the
        // imported site at all. Since the token proves they were a manage_options
        // admin who deliberately ran this restore (full control already), drop them
        // onto the migrated site's primary administrator rather than the login wall.
        if ( !$user ) {
            $admins = get_users( [
                'role'    => 'administrator',
                'orderby' => 'ID',
                'order'   => 'ASC',
                'number'  => 1,
                'fields'  => 'all',
            ] );
            $user = ( !empty( $admins ) ? $admins[0] : null );
        }
        if ( !$user || !user_can( $user, 'manage_options' ) ) {
            return null;
        }
        return $user;
    }

    protected function clearRelogin() {
        Utils::deleteFile( self::reloginPath() );
    }

    // ────────────────────────────────────────────────────────────
    // State helpers
    // ────────────────────────────────────────────────────────────
    protected function shouldRestore( $section ) {
        return in_array( $section, (array) ($this->state['contents'] ?? []), true );
    }

    /**
     * Settle which sections this restore should handle.
     *
     * The backup row's `contents` is the normal source, but it isn't always
     * trustworthy: an uploaded archive whose manifest carries no `contents` gets
     * stored as ['unknown'], and every shouldRestore() check would then answer
     * false — the restore would extract the archive, skip the database, uploads,
     * plugins and themes, and report success having restored essentially nothing.
     * Fall back to the manifest, then to what the extracted tree actually holds,
     * so a restore does real work rather than quietly succeeding at nothing.
     */
    protected function resolveContents( array $manifest ) {
        $known = [
            'core',
            'media',
            'plugins',
            'themes',
            'database'
        ];
        $fromRow = array_values( array_intersect( (array) ($this->state['contents'] ?? []), $known ) );
        if ( !empty( $fromRow ) ) {
            $this->state['contents'] = $fromRow;
            return;
        }
        $fromManifest = array_values( array_intersect( (array) ($manifest['contents'] ?? []), $known ) );
        if ( !empty( $fromManifest ) ) {
            $this->state['contents'] = $fromManifest;
            // translators: %s: comma-separated list of backup sections.
            $this->log( sprintf( __( 'Backup contents taken from the manifest: %s', 'snapshotify' ), implode( ', ', $fromManifest ) ) );
            return;
        }
        $derived = [];
        if ( file_exists( $this->extractDir . 'database.sql' ) ) {
            $derived[] = 'database';
        }
        if ( is_dir( $this->extractDir . $this->uploadsRel() ) ) {
            $derived[] = 'media';
        }
        if ( is_dir( $this->extractDir . 'wp-content/plugins' ) ) {
            $derived[] = 'plugins';
        }
        if ( is_dir( $this->extractDir . 'wp-content/themes' ) ) {
            $derived[] = 'themes';
        }
        if ( is_dir( $this->extractDir . 'wp-includes' ) || is_dir( $this->extractDir . 'wp-admin' ) ) {
            $derived[] = 'core';
        }
        // An archive can legitimately hold none of the named sections and still be
        // worth restoring — wp-content odds and ends (mu-plugins, languages,
        // wp-content/fonts) are merged by the restore_other step, which runs
        // unconditionally. Only refuse when there is genuinely nothing at all.
        if ( empty( $derived ) && !is_dir( $this->extractDir . 'wp-content' ) ) {
            throw new \RuntimeException(esc_html( __( 'This archive contains nothing restorable — no database dump and no site files.', 'snapshotify' ) ));
        }
        $this->state['contents'] = $derived;
        if ( empty( $derived ) ) {
            $this->log( __( 'Backup holds no database, media, plugins or themes; merging its remaining wp-content files', 'snapshotify' ) );
            return;
        }
        // translators: %s: comma-separated list of backup sections.
        $this->log( sprintf( __( 'Backup contents unknown; restoring what the archive holds: %s', 'snapshotify' ), implode( ', ', $derived ) ) );
    }

    /**
     * Uploads basedir relative to ABSPATH, as the archive stores it. Sites using
     * the UPLOADS constant or the upload_path option keep media outside
     * wp-content, and the restore has to wipe/replace the directory the archive
     * actually used rather than the conventional one.
     *
     * The value comes out of an archive, so it's untrusted: anything absolute or
     * containing a traversal segment falls back to the default.
     */
    protected function uploadsRel() {
        $default = 'wp-content/uploads';
        $rel = trim( wp_normalize_path( (string) ($this->state['manifest']['uploads_rel'] ?? '') ), '/' );
        if ( $rel === '' || preg_match( '#^[A-Za-z]:#', $rel ) ) {
            return $default;
        }
        // Reject per segment rather than by substring: this path is used to wipe a
        // directory, so a single '..' anywhere would aim that at the wrong tree.
        foreach ( explode( '/', $rel ) as $segment ) {
            if ( $segment === '' || $segment === '.' || $segment === '..' ) {
                return $default;
            }
        }
        // Never let the archive point the uploads wipe at core directories.
        $first = strtok( $rel, '/' );
        if ( in_array( $first, ['wp-admin', 'wp-includes'], true ) ) {
            return $default;
        }
        return $rel;
    }

    /**
     * Refuse to start when there isn't room for the extracted copy. The archive
     * is already on disk; extraction needs roughly its uncompressed size again,
     * and the copy-into-place that follows mostly overwrites existing files so it
     * adds comparatively little. A 10% margin covers filesystem overhead.
     *
     * Advisory only: plenty of hosts disable disk_free_space, and a restore must
     * never be blocked because we couldn't measure.
     */
    protected function assertEnoughFreeSpace( $uncompressedBytes ) {
        if ( $uncompressedBytes < 1 ) {
            return;
        }
        $needed = (int) ($uncompressedBytes * 1.1);
        // Measured against the plugin's upload dir rather than this restore's temp
        // dir: same filesystem, but it always exists. disk_free_space() returns
        // false for a missing path, which would silently skip the check.
        // Null means the host won't tell us (disk_free_space disabled, open_basedir).
        // Never block a restore on a number we couldn't read.
        $free = Utils::freeDiskSpace( Storage::root() );
        if ( $free === null ) {
            return;
        }
        if ( $free < $needed ) {
            throw new \RuntimeException(esc_html( sprintf( 
                // translators: %1$s: required disk space, %2$s: available disk space.
                __( 'Not enough disk space to restore: about %1$s is needed to unpack this backup but only %2$s is free. Free up space and try again.', 'snapshotify' ),
                size_format( $needed, 1 ),
                size_format( (float) $free, 1 )
             ) ));
        }
    }

    /**
     * A full-site archive carries WordPress core, so restoring one taken on a
     * different WP version replaces the running core wholesale. That's supported,
     * but it's the situation most likely to need a manual database upgrade
     * afterwards — record it in the log so a later diagnosis has the detail.
     */
    protected function warnOnVersionMismatch( array $manifest ) {
        if ( !$this->shouldRestore( 'core' ) ) {
            return;
        }
        global $wp_version;
        $source = (string) ($manifest['wp_version'] ?? '');
        if ( $source === '' || $source === (string) $wp_version ) {
            return;
        }
        // translators: %1$s: WordPress version in the backup, %2$s: WordPress version currently installed.
        $this->log( sprintf( __( 'Note: this backup holds WordPress %1$s but the site is running %2$s. Core files will be replaced with %1$s — visit /wp-admin/upgrade.php afterwards if the site asks for a database update.', 'snapshotify' ), $source, (string) $wp_version ) );
    }

    /**
     * Top-level directory entries that must survive the wipe/copy for a given
     * relative path. For wp-content/plugins that's the folder of the Snapshotify
     * plugin currently executing the restore — deleting it mid-restore would
     * unload our own loopback runner and stall the job permanently.
     */
    protected function preservedEntries( $relPath ) {
        $absRoot = wp_normalize_path( untrailingslashit( ABSPATH ) );
        $target = $absRoot . '/' . trim( $relPath, '/' );
        // The historical uploads/snapshotify directory and the private storage
        // root both have to survive a wipe of their parent. The live restore's
        // state, maintenance flag and the archive being copied from can sit in
        // either place. The backup never contains those directories (Scanner
        // skips them). Matched against the real parent so a relocated uploads
        // basedir still keeps the right child.
        $preserve = [];
        $keepDirs = [SNAPSHOTIFY_UPLOAD_DIR];
        if ( class_exists( Storage::class ) ) {
            $keepDirs[] = Storage::root();
        }
        foreach ( $keepDirs as $dir ) {
            $normalized = wp_normalize_path( untrailingslashit( $dir ) );
            if ( $normalized !== '' && dirname( $normalized ) === $target ) {
                $base = basename( $normalized );
                if ( $base !== '' && $base !== '.' && $base !== '..' ) {
                    $preserve[] = $base;
                }
            }
        }
        if ( $relPath === 'wp-content/plugins' ) {
            $basename = ( defined( 'SNAPSHOTIFY_BASENAME' ) ? SNAPSHOTIFY_BASENAME : 'snapshotify/snapshotify.php' );
            $selfDir = strtok( $basename, '/' );
            if ( $selfDir ) {
                $preserve[] = $selfDir;
            }
        }
        return array_values( array_unique( $preserve ) );
    }

    protected function advanceTo( $step, $progress, $message ) {
        $this->state['step'] = $step;
        $this->state['progress'] = (int) $progress;
        $this->state['message'] = $message;
        $this->log( $message );
    }

    protected function saveState() {
        if ( !Utils::ensureDir( $this->tempDir ) ) {
            throw new \RuntimeException(esc_html( 'Cannot create restore temp directory: ' . $this->tempDir ));
        }
        Storage::writeJsonFile( $this->statePath, ( is_array( $this->state ) ? $this->state : [] ) );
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

}
