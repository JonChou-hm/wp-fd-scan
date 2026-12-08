<?php

namespace DaftPlug\Snapshotify\Features\Backup;

use DaftPlug\Snapshotify\Features\Restore\Handler as RestoreHandler;
use DaftPlug\Snapshotify\Features\Restore\Restorer;
use DaftPlug\Snapshotify\Helpers\Utils;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
require_once __DIR__ . '/Storage.php';
/**
 * Top-level backup feature class. Owns the REST routes, table bootstrap,
 * dir/file housekeeping, and the loopback runner that drives Builder ticks.
 *
 * Renamed from Handler so the role is obvious next to Restore\Handler.
 */
class Backuper {
    const TABLE = 'snapshotify_backups';

    const SCHEMA_VERSION = 5;

    // Bump whenever createBackupsTable() changes.
    const SCHEMA_OPTION = 'snapshotify_backups_schema_version';

    const PER_PAGE = 7;

    const FILE_EXTENSION = 'zip';

    const RUN_QUERY_VAR = 'snapshotify_run';

    const NAME_MAX_LENGTH = 60;

    const KIND_MANUAL = 'manual';

    const KIND_AUTOMATIC = 'automatic';

    const KIND_UPLOADED = 'uploaded';

    const KIND_PRE_UPDATE = 'pre-update';

    // Every exclusion the UI offers. 'excludeCore' also selects the scan scope
    // (wp-content only vs the whole ABSPATH tree) — see Scanner. Kept as one
    // list so the "did you exclude literally everything" check can't drift out
    // of sync with the checkboxes.
    const EXCLUSION_KEYS = [
        'excludeCore',
        'excludeMediaLibrary',
        'excludePlugins',
        'excludeThemes',
        'excludeDatabase'
    ];

    /**
     * One pattern per line (or a list). Blank lines are dropped. Used for
     * folder/glob exclusions and for database table names.
     *
     * @param mixed $value
     * @return string[]
     */
    public static function parseExclusionList( $value ) {
        if ( is_array( $value ) ) {
            $lines = $value;
        } else {
            $lines = ( preg_split( '/\\r\\n|\\r|\\n/', (string) $value ) ?: [] );
        }
        $out = [];
        foreach ( $lines as $line ) {
            $line = trim( sanitize_text_field( (string) $line ) );
            if ( $line === '' || strlen( $line ) > 200 ) {
                continue;
            }
            $out[] = $line;
            if ( count( $out ) >= 100 ) {
                break;
            }
        }
        return array_values( array_unique( $out ) );
    }

    /**
     * Multisite is not supported, and the failure mode is silent, so every entry
     * point checks this rather than producing an archive nobody can rely on.
     *
     * The dumper enumerates tables with $wpdb->prefix, which on a network is the
     * BLOG prefix (wp_2_). A backup taken there would quietly omit the network
     * tables (wp_blogs, wp_site, wp_sitemeta, wp_signups) and every other
     * subsite's tables — it looks like a successful backup and only reveals
     * itself as unrestorable when someone actually needs it. Roles and
     * capabilities are keyed per blog too (wp_2_capabilities), which the
     * prefix repair on restore does not account for.
     *
     * @return string|null Reason to refuse, or null when this install is fine.
     */
    public static function unsupportedInstallReason() {
        if ( is_multisite() ) {
            return __( 'Snapshotify does not support WordPress multisite networks yet. A backup taken here would silently omit the network tables and every other site in the network, so it is refused rather than created and trusted.', 'snapshotify' );
        }
        return null;
    }

    const WATCHDOG_HOOK = 'snapshotify_drive_jobs';

    const WATCHDOG_INTERVAL = 60;

    public function __construct() {
        // Before cron callbacks on this request: wp-cron.php runs due events after init.
        self::maybeBootstrap();
        add_action( 'rest_api_init', [$this, 'registerRoutes'] );
        add_action( 'admin_init', [__CLASS__, 'maybeBootstrap'] );
        // wp_loaded, not init: this constructor itself runs on init (priority 10),
        // so an init hook with a lower priority would never fire — which silently
        // killed the whole loopback chain and left backups advancing only while
        // the admin page was open to poll them.
        add_action( 'wp_loaded', [$this, 'maybeHandleLoopback'], 1 );
        add_action( self::WATCHDOG_HOOK, [__CLASS__, 'runWatchdog'] );
    }

    public function registerRoutes() {
        $permission = function () {
            return current_user_can( 'manage_options' );
        };
        register_rest_route( 'snapshotify/v1', '/backup/fetch', [
            'methods'             => 'GET',
            'callback'            => [$this, 'fetchBackups'],
            'permission_callback' => $permission,
        ] );
        register_rest_route( 'snapshotify/v1', '/backup/create', [
            'methods'             => 'POST',
            'callback'            => [$this, 'createBackup'],
            'permission_callback' => $permission,
        ] );
        register_rest_route( 'snapshotify/v1', '/backup/progress', [
            'methods'             => 'GET',
            'callback'            => [$this, 'progressBackup'],
            'permission_callback' => $permission,
        ] );
        register_rest_route( 'snapshotify/v1', '/backup/cancel', [
            'methods'             => 'POST',
            'callback'            => [$this, 'cancelBackup'],
            'permission_callback' => $permission,
        ] );
        register_rest_route( 'snapshotify/v1', '/backup/logs', [
            'methods'             => 'GET',
            'callback'            => [$this, 'getLogs'],
            'permission_callback' => $permission,
        ] );
        register_rest_route( 'snapshotify/v1', '/backup/remove', [
            'methods'             => 'DELETE',
            'callback'            => [$this, 'removeBackup'],
            'permission_callback' => $permission,
        ] );
        register_rest_route( 'snapshotify/v1', '/backup/download', [
            'methods'             => 'GET',
            'callback'            => [$this, 'downloadBackup'],
            'permission_callback' => $permission,
        ] );
        register_rest_route( 'snapshotify/v1', '/backup/upload/init', [
            'methods'             => 'POST',
            'callback'            => [$this, 'uploadInit'],
            'permission_callback' => $permission,
        ] );
        register_rest_route( 'snapshotify/v1', '/backup/upload/chunk', [
            'methods'             => 'POST',
            'callback'            => [$this, 'uploadChunk'],
            'permission_callback' => $permission,
        ] );
    }

    public static function tableName() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE;
    }

    /**
     * Condensed state of the backup table, for surfaces outside the plugin's own
     * screens (dashboard widget, admin bar) that need a few numbers rather than
     * a paginated list.
     *
     * One query for the aggregates, one for the newest completed backup, and one
     * for a job currently running. Returns nulls rather than throwing when the
     * table hasn't been created yet, so callers can render an empty state.
     *
     * @return array{latest: object|null, running: object|null, total: int, size: int}
     */
    public static function getSummary() {
        global $wpdb;
        $empty = [
            'latest'  => null,
            'running' => null,
            'total'   => 0,
            'size'    => 0,
        ];
        $table = self::tableName();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own table; guards against rendering before activation created it.
        if ( !$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
            return $empty;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate over the plugin's custom backup table.
        $totals = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, COALESCE(SUM(size), 0) AS size FROM %i WHERE status = 'completed'", $table ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Newest completed backup for status display.
        $latest = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'completed' ORDER BY created_at DESC, id DESC LIMIT 1", $table ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- In-flight job, so the widget can show progress instead of stale numbers.
        $running = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE status IN ('in_progress', 'restoring') ORDER BY id DESC LIMIT 1", $table ) );
        return [
            'latest'  => ( $latest ?: null ),
            'running' => ( $running ?: null ),
            'total'   => ( $totals ? (int) $totals->total : 0 ),
            'size'    => ( $totals ? (int) $totals->size : 0 ),
        ];
    }

    public static function createBackupsTable() {
        global $wpdb;
        $table = self::tableName();
        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (\n      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n      name VARCHAR(191) NOT NULL,\n      file_name VARCHAR(255) NOT NULL,\n      size BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,\n      contents LONGTEXT NULL,\n      location VARCHAR(50) NOT NULL DEFAULT 'local',\n      remote_id VARCHAR(255) NULL,\n      exclusions LONGTEXT NULL,\n      kind VARCHAR(20) NOT NULL DEFAULT 'manual',\n      status VARCHAR(20) NOT NULL DEFAULT 'completed',\n      error TEXT NULL,\n      verification LONGTEXT NULL,\n      work_token VARCHAR(64) NULL,\n      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,\n      PRIMARY KEY  (id),\n      UNIQUE KEY file_name (file_name),\n      KEY created_at (created_at),\n      KEY kind (kind)\n    ) {$charset_collate};";
        $wp_upgrade_lib = path_join( ABSPATH, 'wp-admin/includes/upgrade.php' );
        if ( file_exists( $wp_upgrade_lib ) ) {
            require_once $wp_upgrade_lib;
        }
        dbDelta( $sql );
    }

    public static function maybeBootstrap() {
        static $busy = false;
        if ( $busy ) {
            return;
        }
        $busy = true;
        try {
            $schemaReady = (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA_VERSION;
            $layoutReady = get_option( Storage::LAYOUT_OPTION ) === Storage::LAYOUT_VERSION;
            if ( $schemaReady && $layoutReady ) {
                return;
            }
            self::ensureSchema();
            Storage::maybeMigrate();
        } finally {
            $busy = false;
        }
    }

    public static function ensureSchema() {
        global $wpdb;
        $table = self::tableName();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks whether the plugin's custom table exists before running dbDelta().
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        // Run on first install OR whenever we've shipped a schema bump. dbDelta
        // is idempotent — it only emits ALTER statements for columns/keys that
        // don't already exist, so it's safe to call on a populated table.
        $installed = (int) get_option( self::SCHEMA_OPTION, 0 );
        if ( $exists !== $table || $installed < self::SCHEMA_VERSION ) {
            self::createBackupsTable();
            update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );
        }
        Storage::createTable();
    }

    public static function ensureBackupDir() {
        self::maybeBootstrap();
        Storage::ensure();
    }

    // ────────────────────────────────────────────────────────────
    // REST callbacks
    // ────────────────────────────────────────────────────────────
    public function fetchBackups( \WP_REST_Request $request ) {
        if ( !wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
            return new \WP_Error('invalid_nonce', 'Invalid nonce', [
                'status' => 403,
            ]);
        }
        self::ensureBackupDir();
        $this->reconcileBackups();
        self::driveStalledBackups();
        global $wpdb;
        $table = self::tableName();
        $page = max( 1, (int) $request->get_param( 'page' ) );
        $perPage = self::PER_PAGE;
        $offset = ($page - 1) * $perPage;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom backup table is queried directly for admin REST listing.
        $total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
        $pages = ( $total > 0 ? (int) ceil( $total / $perPage ) : 1 );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom backup table is queried directly for admin REST listing.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM %i ORDER BY (status IN ('in_progress','restoring')) DESC, created_at DESC, id DESC LIMIT %d OFFSET %d",
            $table,
            $perPage,
            $offset
        ) );
        $backups = array_map( [$this, 'formatBackup'], ( $rows ?: [] ) );
        return new \WP_REST_Response([
            'status' => 'success',
            'data'   => [
                'backups' => $backups,
                'total'   => $total,
                'pages'   => $pages,
                'page'    => $page,
            ],
        ], 200);
    }

    public function createBackup( \WP_REST_Request $request ) {
        if ( !wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
            return new \WP_Error('invalid_nonce', 'Invalid nonce', [
                'status' => 403,
            ]);
        }
        $unsupported = self::unsupportedInstallReason();
        if ( $unsupported !== null ) {
            return new \WP_Error('unsupported_install', $unsupported, [
                'status' => 400,
            ]);
        }
        $name = sanitize_text_field( (string) $request->get_param( 'name' ) );
        if ( $name === '' ) {
            $name = wp_parse_url( home_url(), PHP_URL_HOST ) . '_' . gmdate( 'd-m-Y' );
        }
        if ( strlen( $name ) > self::NAME_MAX_LENGTH ) {
            $name = substr( $name, 0, self::NAME_MAX_LENGTH );
        }
        $name = $this->resolveUniqueName( $name );
        // Don't let two backups run at once — they'd compete for DB locks and IO.
        global $wpdb;
        $snapshotify_tbl = self::tableName();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom backup table tracks long-running jobs.
        $running = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('in_progress', 'restoring')", $snapshotify_tbl ) );
        if ( $running > 0 ) {
            return new \WP_Error('backup_already_running', __( 'Another backup, upload, or restore is already in progress. Wait for it to finish or cancel it first.', 'snapshotify' ), [
                'status' => 409,
            ]);
        }
        // Full-site is a preset meaning "exclude nothing", so it wins over any
        // stale exclusion values the form might have carried over from a prior
        // toggle-off session. Otherwise the checkboxes drive it, including
        // excludeCore — which is what decides whether core ends up in the archive.
        $submitted = (array) $request->get_param( 'exclusions' );
        $fullSite = (bool) $request->get_param( 'full_site' );
        if ( $fullSite ) {
            $exclusions = [];
        } else {
            $exclusions = [];
            foreach ( self::EXCLUSION_KEYS as $key ) {
                $value = $submitted[$key] ?? false;
                $exclusions[$key] = $value === true || $value === 'on' || $value === 1 || $value === '1' || $value === 'true';
            }
            // Excluding everything would produce an archive holding nothing but
            // wp-content odds and ends (mu-plugins, languages, wp-content/fonts).
            // That's almost always a misclick, and presenting it as "a backup" is
            // worse than refusing it.
            if ( count( array_filter( $exclusions ) ) === count( self::EXCLUSION_KEYS ) ) {
                return new \WP_Error('nothing_to_backup', __( 'Everything is excluded, so there would be nothing to back up. Leave at least one item included.', 'snapshotify' ), [
                    'status' => 400,
                ]);
            }
        }
        // Custom paths and tables apply even to a full-site backup. They are not
        // part of the five toggles, so they do not trip the "exclude everything" check.
        $exclusions['excludePaths'] = self::parseExclusionList( $submitted['excludePaths'] ?? '' );
        $exclusions['excludeTables'] = self::parseExclusionList( $submitted['excludeTables'] ?? '' );
        // Storage location. Cloud targets are premium and must be connected up
        // front — better a clear error now than a backup that can't upload.
        $location = 'local';
        // Honour retention before creating a new manual backup too — keeps the
        // automatic-backup count from drifting above the user's policy if a
        // manual backup is created between scheduled runs. Retention only
        // exists on premium (it operates exclusively on automatic backups,
        // which are also premium), so the class may not be loaded on free.
        if ( class_exists( Retention::class ) ) {
            Retention::apply( self::KIND_MANUAL );
        }
        try {
            $builder = Builder::start(
                $name,
                $exclusions,
                self::KIND_MANUAL,
                $location
            );
        } catch ( \Throwable $e ) {
            return new \WP_Error('backup_failed', $e->getMessage(), [
                'status' => 500,
            ]);
        }
        self::scheduleLoopback( $builder->backupId(), $builder->runToken() );
        // Belt & braces: if the loopback chain dies and the user closes the admin
        // page, the cron watchdog finishes the job.
        self::ensureWatchdog();
        global $wpdb;
        $snapshotify_tbl = self::tableName();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fetches the newly-created custom backup row.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $snapshotify_tbl, $builder->backupId() ) );
        $backup = ( $row ? $this->formatBackup( $row ) : [
            'id' => $builder->backupId(),
        ] );
        return new \WP_REST_Response([
            'status' => 'success',
            'data'   => [
                'backup_id' => $builder->backupId(),
                'backup'    => $backup,
            ],
        ], 200);
    }

    public function progressBackup( \WP_REST_Request $request ) {
        if ( !wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
            return new \WP_Error('invalid_nonce', 'Invalid nonce', [
                'status' => 403,
            ]);
        }
        $id = (int) $request->get_param( 'id' );
        if ( !$id ) {
            return new \WP_Error('invalid_id', 'Invalid backup id', [
                'status' => 400,
            ]);
        }
        if ( Restorer::isRestoreState( $id ) ) {
            $restorer = new Restorer($id);
            $rstate = $restorer->loadState();
            // Drive inline if loopback is broken (same fallback as backups).
            if ( $rstate && !in_array( $rstate['step'], ['done', 'failed', 'cancelled'], true ) ) {
                $stale = time() - (int) ($rstate['last_tick_at'] ?? 0) > 5;
                if ( $stale ) {
                    RestoreHandler::scheduleLoopback( $id, $rstate['run_token'] ?? '' );
                    $restorer->tick( Restorer::INLINE_TICK_BUDGET_SECONDS );
                }
            }
            return new \WP_REST_Response([
                'status' => 'success',
                'data'   => $restorer->payload(),
            ], 200);
        }
        if ( Uploader::isUploadState( $id ) ) {
            $uploader = new Uploader($id);
            $uploader->loadState();
            return new \WP_REST_Response([
                'status' => 'success',
                'data'   => $uploader->payload(),
            ], 200);
        }
        $builder = new Builder($id);
        $state = $builder->loadState();
        if ( !$state ) {
            // No state file: probably already completed or never started — fall back to DB row.
            global $wpdb;
            $snapshotify_tbl = self::tableName();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads progress fallback from custom backup table.
            $row = $wpdb->get_row( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $snapshotify_tbl, $id ) );
            if ( !$row ) {
                return new \WP_Error('not_found', 'Backup not found', [
                    'status' => 404,
                ]);
            }
            return new \WP_REST_Response([
                'status' => 'success',
                'data'   => [
                    'backup_id' => $id,
                    'step'      => $row->status,
                    'progress'  => ( $row->status === 'completed' ? 100 : 0 ),
                    'message'   => '',
                    'done'      => in_array( $row->status, ['completed', 'failed'], true ),
                    'failed'    => $row->status === 'failed',
                    'cancelled' => false,
                ],
            ], 200);
        }
        // If the chain stalled (loopback probably broken), drive a tick inline.
        if ( !in_array( $state['step'], ['done', 'failed', 'cancelled'], true ) ) {
            $stale = time() - (int) ($state['last_tick_at'] ?? 0) > 5;
            if ( $stale ) {
                self::scheduleLoopback( $id, $state['run_token'] ?? '' );
                $builder->tick( Builder::INLINE_TICK_BUDGET_SECONDS );
            }
        }
        return new \WP_REST_Response([
            'status' => 'success',
            'data'   => $builder->statePayload(),
        ], 200);
    }

    public function cancelBackup( \WP_REST_Request $request ) {
        if ( !wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
            return new \WP_Error('invalid_nonce', 'Invalid nonce', [
                'status' => 403,
            ]);
        }
        $id = (int) $request->get_param( 'id' );
        if ( !$id ) {
            return new \WP_Error('invalid_id', 'Invalid backup id', [
                'status' => 400,
            ]);
        }
        if ( Restorer::isRestoreState( $id ) ) {
            $restorer = new Restorer($id);
            if ( !$restorer->requestCancel() ) {
                return new \WP_Error('cancel_too_late', __( 'The restore is past the safe window and cannot be cancelled.', 'snapshotify' ), [
                    'status' => 409,
                ]);
            }
        } elseif ( Uploader::isUploadState( $id ) ) {
            ( new Uploader($id) )->cancel();
        } else {
            $builder = new Builder($id);
            if ( !$builder->requestCancel() ) {
                return new \WP_Error('not_found', 'Backup state not found', [
                    'status' => 404,
                ]);
            }
        }
        return new \WP_REST_Response([
            'status' => 'success',
        ], 200);
    }

    public function getLogs( \WP_REST_Request $request ) {
        if ( !wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
            return new \WP_Error('invalid_nonce', 'Invalid nonce', [
                'status' => 403,
            ]);
        }
        $id = (int) $request->get_param( 'id' );
        if ( !$id ) {
            return new \WP_Error('invalid_id', 'Invalid backup id', [
                'status' => 400,
            ]);
        }
        if ( Restorer::isRestoreState( $id ) ) {
            $logs = ( new Restorer($id) )->logs();
        } elseif ( Uploader::isUploadState( $id ) ) {
            $logs = ( new Uploader($id) )->logs();
        } else {
            $logs = ( new Builder($id) )->logs();
        }
        return new \WP_REST_Response([
            'status' => 'success',
            'data'   => [
                'logs' => $logs,
            ],
        ], 200);
    }

    public function removeBackup( \WP_REST_Request $request ) {
        if ( !wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
            return new \WP_Error('invalid_nonce', 'Invalid nonce', [
                'status' => 403,
            ]);
        }
        $id = (int) $request->get_param( 'id' );
        if ( !$id ) {
            return new \WP_Error('invalid_id', 'Invalid backup id', [
                'status' => 400,
            ]);
        }
        global $wpdb;
        $table = self::tableName();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads a custom backup row before deleting its file.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ) );
        if ( !$row ) {
            return new \WP_Error('not_found', 'Backup not found', [
                'status' => 404,
            ]);
        }
        // Remote copy first: if the provider refuses (revoked token, network),
        // fail the request rather than silently orphaning the cloud file.
        if ( !empty( $row->remote_id ) && \DaftPlug\Snapshotify\snapshotify_pro()->can_use_premium_code__premium_only() ) {
            $provider = RemoteStorage::forLocation( $row->location ?? 'local' );
            if ( $provider ) {
                try {
                    $provider::deleteFile( $row->remote_id );
                } catch ( \Throwable $e ) {
                    // translators: %1$s: storage provider name, %2$s: provider error message.
                    return new \WP_Error('remote_delete_failed', sprintf( __( 'Could not delete the copy on %1$s: %2$s', 'snapshotify' ), RemoteStorage::label( $row->location ), $e->getMessage() ), [
                        'status' => 502,
                    ]);
                }
            }
        }
        $path = Storage::archivePath( $row->file_name );
        if ( is_file( $path ) ) {
            Utils::deleteFile( $path );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Deletes a row from the plugin's custom backup table.
        $wpdb->delete( $table, [
            'id' => $id,
        ], ['%d'] );
        return new \WP_REST_Response([
            'status' => 'success',
        ], 200);
    }

    public function downloadBackup( \WP_REST_Request $request ) {
        $failure = Storage::downloadAuthFailure( current_user_can( 'manage_options' ), (bool) wp_verify_nonce( $request->get_param( '_wpnonce' ), 'wp_rest' ) );
        if ( $failure ) {
            $message = ( $failure['code'] === 'invalid_nonce' ? 'Invalid nonce' : __( 'Sorry, you are not allowed to download backups.', 'snapshotify' ) );
            return new \WP_Error($failure['code'], $message, [
                'status' => $failure['status'],
            ]);
        }
        $id = (int) $request->get_param( 'id' );
        if ( !$id ) {
            return new \WP_Error('invalid_id', 'Invalid backup id', [
                'status' => 400,
            ]);
        }
        global $wpdb;
        $snapshotify_tbl = self::tableName();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Download endpoint must read the custom backup row.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $snapshotify_tbl, $id ) );
        if ( !$row || $row->status !== 'completed' ) {
            return new \WP_Error('not_available', 'Backup is not available for download', [
                'status' => 404,
            ]);
        }
        // The archive name is only a file inside the private archives directory.
        // realpath() refuses a row that points anywhere else.
        $path = Storage::resolveArchivePath( $row->file_name );
        $downloadName = Storage::downloadDisplayName( $row->name );
        if ( $path === null ) {
            // No local copy — stream straight from the cloud provider when the
            // backup lives there (e.g. the local copy was pruned or manually removed).
            if ( !empty( $row->remote_id ) && \DaftPlug\Snapshotify\snapshotify_pro()->can_use_premium_code__premium_only() ) {
                $provider = RemoteStorage::forLocation( $row->location ?? 'local' );
                if ( $provider ) {
                    $this->streamRemoteDownload__premium_only( $provider, $row->remote_id, $downloadName );
                }
            }
            return new \WP_Error('not_found', 'Backup file is missing on disk', [
                'status' => 404,
            ]);
        }
        $this->streamFileDownload( $path, $downloadName );
    }

    /**
     * Stream a file to the browser as a forced download.
     *
     * The hard requirement here is that the bytes we write match the declared
     * Content-Length *exactly*. HTTP/2 proxies (Cloudflare sits in front of
     * daftplug.com) reject a length-mismatched body with ERR_INVALID_RESPONSE,
     * which is what users saw. The desync comes from two places we now neutralise:
     *
     *   1. Output compression. If the origin has zlib.output_compression on, or
     *      Apache mod_deflate kicks in, the body is gzipped but Content-Length
     *      still advertises the *uncompressed* size — instant mismatch.
     *   2. Stray output. Any notice/whitespace/BOM emitted by another plugin
     *      before we send headers adds bytes the length doesn't account for.
     *
     * We also stream in bounded chunks with explicit flushes so a multi-GB
     * archive never has to fit in memory (fpassthru behind a lingering output
     * buffer would buffer the whole file and OOM mid-stream → truncated body).
     */
    protected function streamFileDownload( $path, $downloadName ) {
        // Kill anything that would re-encode or transform the body.
        @ini_set( 'zlib.output_compression', '0' );
        // phpcs:ignore WordPress.PHP.IniSet.Risky -- Compression must be off or the declared Content-Length won't match the wire bytes.
        if ( function_exists( 'apache_setenv' ) ) {
            @apache_setenv( 'no-gzip', '1' );
            @apache_setenv( 'dont-vary', '1' );
        }
        // Drop every output buffer so nothing can prepend bytes or buffer the
        // whole archive into memory.
        while ( ob_get_level() > 0 ) {
            @ob_end_clean();
        }
        // If headers already went out we can't produce a clean download — fail
        // loudly instead of streaming a corrupt file.
        if ( headers_sent() ) {
            status_header( 500 );
            exit;
        }
        clearstatcache( true, $path );
        $size = Storage::payloadSize( $path );
        nocache_headers();
        Utils::relaxExecutionLimits( false );
        // octet-stream + no-transform tells Cloudflare/any proxy to ship the bytes
        // through untouched. Strip CR/LF/quotes from the filename so the
        // Content-Disposition header can't be broken or injected into.
        $safeName = str_replace( ['"', "\r", "\n"], '', $downloadName );
        header( 'Content-Type: application/octet-stream' );
        header( 'Content-Disposition: attachment; filename="' . $safeName . '"' );
        header( 'Content-Transfer-Encoding: binary' );
        header( 'Cache-Control: no-store, no-cache, must-revalidate, no-transform' );
        header( 'Accept-Ranges: none' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Length: ' . $size );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Download endpoint streams the archive bytes directly to the response body.
        $fp = Storage::openPayload( $path );
        if ( $fp ) {
            $sent = 0;
            while ( $sent < $size && !feof( $fp ) ) {
                $chunk = fread( $fp, 1048576 );
                // 1 MB
                if ( $chunk === false ) {
                    break;
                }
                echo $chunk;
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw binary archive bytes; escaping would corrupt the download.
                $sent += strlen( $chunk );
                flush();
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for direct response streaming.
            fclose( $fp );
        }
        exit;
    }

    /**
     * Start an upload session. Reserves a DB row (status=in_progress) and a
     * state.json so the upload appears in the list immediately with progress
     * + cancel + view-logs actions, mirroring the create-backup flow.
     *
     * Expected POST JSON: { name, original_name, total_size, total_chunks }.
     */
    public function uploadInit( \WP_REST_Request $request ) {
        if ( !wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
            return new \WP_Error('invalid_nonce', 'Invalid nonce', [
                'status' => 403,
            ]);
        }
        $name = sanitize_text_field( (string) $request->get_param( 'name' ) );
        $originalName = sanitize_file_name( (string) $request->get_param( 'original_name' ) );
        $totalSize = (int) $request->get_param( 'total_size' );
        $totalChunks = (int) $request->get_param( 'total_chunks' );
        if ( $originalName === '' || $totalChunks < 1 || $totalSize < 1 ) {
            return new \WP_Error('bad_request', 'Missing upload parameters', [
                'status' => 400,
            ]);
        }
        if ( strtolower( pathinfo( $originalName, PATHINFO_EXTENSION ) ) !== 'zip' ) {
            return new \WP_Error('not_zip', __( 'Only .zip backups are accepted.', 'snapshotify' ), [
                'status' => 400,
            ]);
        }
        global $wpdb;
        $snapshotify_tbl = self::tableName();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom backup table tracks long-running jobs.
        $running = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('in_progress', 'restoring')", $snapshotify_tbl ) );
        if ( $running > 0 ) {
            return new \WP_Error('backup_already_running', __( 'Another backup, upload, or restore is already in progress.', 'snapshotify' ), [
                'status' => 409,
            ]);
        }
        $name = ( $name !== '' ? $name : pathinfo( $originalName, PATHINFO_FILENAME ) );
        if ( strlen( $name ) > self::NAME_MAX_LENGTH ) {
            $name = substr( $name, 0, self::NAME_MAX_LENGTH );
        }
        $name = $this->resolveUniqueName( $name );
        try {
            $uploader = Uploader::start(
                $name,
                $originalName,
                $totalSize,
                $totalChunks
            );
        } catch ( \Throwable $e ) {
            return new \WP_Error('upload_failed', $e->getMessage(), [
                'status' => 500,
            ]);
        }
        global $wpdb;
        $snapshotify_tbl = self::tableName();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fetches the newly-created custom upload row.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $snapshotify_tbl, $uploader->backupId() ) );
        $backup = ( $row ? $this->formatBackup( $row ) : [
            'id' => $uploader->backupId(),
        ] );
        return new \WP_REST_Response([
            'status' => 'success',
            'data'   => [
                'backup_id' => $uploader->backupId(),
                'backup'    => $backup,
            ],
        ], 200);
    }

    /**
     * Receive a single chunk. The Uploader auto-finalizes on the last chunk
     * (validates manifest, moves file into place, marks DB row completed).
     */
    public function uploadChunk( \WP_REST_Request $request ) {
        if ( !wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
            return new \WP_Error('invalid_nonce', 'Invalid nonce', [
                'status' => 403,
            ]);
        }
        $backupId = (int) $request->get_param( 'backup_id' );
        $chunkIndex = ( $request->get_param( 'chunk_index' ) !== null ? (int) $request->get_param( 'chunk_index' ) : -1 );
        if ( !$backupId || $chunkIndex < 0 ) {
            return new \WP_Error('bad_request', 'Missing backup_id or chunk_index', [
                'status' => 400,
            ]);
        }
        $files = $request->get_file_params();
        $chunkTmpPath = ( isset( $files['chunk']['tmp_name'] ) ? (string) $files['chunk']['tmp_name'] : '' );
        if ( $chunkTmpPath === '' || !is_uploaded_file( $chunkTmpPath ) ) {
            return new \WP_Error('no_chunk', 'Missing upload chunk', [
                'status' => 400,
            ]);
        }
        if ( !Uploader::isUploadState( $backupId ) ) {
            return new \WP_Error('not_found', 'Upload session not found', [
                'status' => 404,
            ]);
        }
        $uploader = new Uploader($backupId);
        try {
            $payload = $uploader->appendChunk( $chunkIndex, $chunkTmpPath );
        } catch ( \Throwable $e ) {
            return new \WP_Error('chunk_failed', $e->getMessage(), [
                'status' => 400,
            ]);
        }
        $data = [
            'progress' => $payload,
        ];
        if ( !empty( $payload['done'] ) ) {
            // Hand back the formatted final row so the JS list flips it to
            // completed without waiting for the next fetch.
            global $wpdb;
            $snapshotify_tbl = self::tableName();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fetches the finalized custom upload row.
            $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $snapshotify_tbl, $backupId ) );
            if ( $row ) {
                $data['backup'] = $this->formatBackup( $row );
            }
        }
        return new \WP_REST_Response([
            'status' => 'success',
            'data'   => $data,
        ], 200);
    }

    // ────────────────────────────────────────────────────────────
    // Background loopback runner
    // ────────────────────────────────────────────────────────────
    /**
     * Fire a non-blocking HTTP request back to the site to run the next tick.
     * Authenticated by the per-backup run_token stored in state.json.
     */
    public static function scheduleLoopback( $backupId, $runToken ) {
        $url = add_query_arg( [
            self::RUN_QUERY_VAR => 1,
            'id'                => (int) $backupId,
            'token'             => (string) $runToken,
        ], home_url( '/' ) );
        wp_remote_post( $url, [
            'timeout'   => 0.01,
            'blocking'  => false,
            'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
            'cookies'   => [],
        ] );
    }

    /**
     * Catches the loopback on `init`. Runs one Builder tick, then schedules the
     * next loopback if more work remains.
     */
    public function maybeHandleLoopback() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Loopback is authenticated by a per-backup run token, not a browser nonce.
        if ( empty( $_GET[self::RUN_QUERY_VAR] ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Loopback is authenticated by a per-backup run token, not a browser nonce.
        $id = ( isset( $_GET['id'] ) ? (int) sanitize_text_field( wp_unslash( $_GET['id'] ) ) : 0 );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Loopback is authenticated by a per-backup run token, not a browser nonce.
        $token = ( isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '' );
        if ( !$id || !$token ) {
            status_header( 400 );
            exit;
        }
        Utils::relaxExecutionLimits();
        $builder = new Builder($id);
        $state = $builder->loadState();
        if ( !$state || !hash_equals( (string) ($state['run_token'] ?? ''), $token ) ) {
            status_header( 403 );
            exit;
        }
        // Return to caller immediately so the loopback POST doesn't block.
        self::flushAndDisconnect();
        $payload = $builder->tick();
        if ( $payload && empty( $payload['done'] ) ) {
            self::scheduleLoopback( $id, $token );
        }
        exit;
    }

    public static function flushAndDisconnectIfPossible() {
        self::flushAndDisconnect();
    }

    protected static function flushAndDisconnect() {
        if ( function_exists( 'fastcgi_finish_request' ) ) {
            fastcgi_finish_request();
            return;
        }
        Utils::relaxExecutionLimits();
        if ( !headers_sent() ) {
            header( 'Connection: close' );
            header( 'Content-Length: 0' );
        }
        while ( ob_get_level() > 0 ) {
            @ob_end_flush();
        }
        @flush();
    }

    // ────────────────────────────────────────────────────────────
    // Reconciliation + formatting
    // ────────────────────────────────────────────────────────────
    /**
     * Cron watchdog: keeps in-progress jobs moving without anyone watching the
     * admin page. Scheduled as a single event whenever a backup or restore
     * starts, and re-arms itself while any job is still running. WP-Cron fires
     * on any site traffic (or the host's real cron when DISABLE_WP_CRON is set),
     * so a scheduled backup whose loopback chain died still completes.
     */
    public static function ensureWatchdog() {
        if ( !wp_next_scheduled( self::WATCHDOG_HOOK ) ) {
            wp_schedule_single_event( time() + self::WATCHDOG_INTERVAL, self::WATCHDOG_HOOK );
        }
    }

    public static function runWatchdog() {
        self::driveStalledBackups();
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom backup table tracks long-running jobs.
        $running = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('in_progress', 'restoring')", self::tableName() ) );
        if ( $running > 0 ) {
            self::ensureWatchdog();
        }
    }

    /**
     * If any in-progress backup hasn't ticked in >5s, fire a loopback AND run an
     * inline tick. This keeps things moving on hosts where wp_remote_post can't
     * loop back to itself (Docker .local setups, restrictive shared hosts).
     */
    public static function driveStalledBackups() {
        global $wpdb;
        $snapshotify_tbl = self::tableName();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom backup table tracks long-running jobs.
        $rows = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status IN ('in_progress', 'restoring')", $snapshotify_tbl ) );
        foreach ( ( $rows ?: [] ) as $id ) {
            // Uploads are driven by the browser sending chunks — nothing for the
            // server to "drive" between requests. Skip.
            if ( Uploader::isUploadState( (int) $id ) ) {
                continue;
            }
            // Restores have their own runner; dispatch.
            if ( Restorer::isRestoreState( (int) $id ) ) {
                $restorer = new Restorer((int) $id);
                $rstate = $restorer->loadState();
                if ( !$rstate || in_array( $rstate['step'], ['done', 'failed', 'cancelled'], true ) ) {
                    continue;
                }
                if ( time() - (int) ($rstate['last_tick_at'] ?? 0) <= 5 ) {
                    continue;
                }
                RestoreHandler::scheduleLoopback( (int) $id, $rstate['run_token'] ?? '' );
                $restorer->tick( Restorer::INLINE_TICK_BUDGET_SECONDS );
                continue;
            }
            $builder = new Builder((int) $id);
            $state = $builder->loadState();
            if ( !$state || in_array( $state['step'], ['done', 'failed', 'cancelled'], true ) ) {
                continue;
            }
            $stale = time() - (int) ($state['last_tick_at'] ?? 0) > 5;
            if ( !$stale ) {
                continue;
            }
            self::scheduleLoopback( (int) $id, $state['run_token'] ?? '' );
            $builder->tick( Builder::INLINE_TICK_BUDGET_SECONDS );
        }
    }

    protected function reconcileBackups() {
        global $wpdb;
        $table = self::tableName();
        $dir = Storage::archivesDir();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reconciles custom backup rows against local backup files.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, file_name, status, location FROM %i', $table ) );
        $knownFiles = [];
        foreach ( ( $rows ?: [] ) as $row ) {
            $knownFiles[$row->file_name] = true;
            if ( in_array( $row->status, ['in_progress', 'restoring'], true ) ) {
                // Don't drop transient rows — the file is still being built or in
                // active use by a restore.
                continue;
            }
            if ( ($row->location ?? 'local') !== 'local' ) {
                // Cloud-stored backups legitimately have no local file — the archive
                // lives with the provider and is fetched on demand.
                continue;
            }
            if ( !file_exists( $dir . $row->file_name ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removes stale rows from the plugin's custom backup table.
                $wpdb->delete( $table, [
                    'id' => (int) $row->id,
                ], ['%d'] );
            }
        }
        $files = ( glob( $dir . '*.zip.php' ) ?: [] );
        foreach ( ( glob( $dir . '*.zip' ) ?: [] ) as $legacyZip ) {
            if ( substr( $legacyZip, -8 ) === '.zip.php' ) {
                continue;
            }
            $files[] = $legacyZip;
        }
        foreach ( $files as $path ) {
            $fileName = basename( $path );
            if ( isset( $knownFiles[$fileName] ) ) {
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reconciles discovered local backup files into the plugin's custom table.
            $wpdb->insert( $table, [
                'name'       => pathinfo( $fileName, PATHINFO_FILENAME ),
                'file_name'  => $fileName,
                'size'       => Storage::payloadSize( $path ),
                'contents'   => wp_json_encode( ['unknown'] ),
                'location'   => 'local',
                'exclusions' => wp_json_encode( [] ),
                'kind'       => self::KIND_UPLOADED,
                'status'     => 'completed',
                'created_at' => gmdate( 'Y-m-d H:i:s', ( (int) @filemtime( $path ) ?: time() ) ),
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
        }
    }

    /**
     * If the desired display name already exists in the table, append (2), (3),
     * etc. until we find a free one. file_name uniqueness is separately
     * guaranteed by the random suffix in Builder::start().
     */
    protected function resolveUniqueName( $name ) {
        global $wpdb;
        $table = self::tableName();
        $base = $name;
        $i = 2;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks name uniqueness inside the plugin's custom backup table.
        while ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE name = %s', $table, $name ) ) > 0 ) {
            $name = $base . ' (' . $i . ')';
            $i++;
            if ( $i > 1000 ) {
                break;
            }
        }
        return $name;
    }

    public function formatBackupPublic( $row ) {
        return $this->formatBackup( $row );
    }

    protected function formatBackup( $row ) {
        $contents = ( json_decode( ( $row->contents ?: '[]' ), true ) ?: [] );
        $location = ( $row->location ?: 'local' );
        $data = [
            'id'            => (int) $row->id,
            'name'          => $row->name,
            'date'          => mysql2date( get_option( 'date_format' ), $row->created_at ),
            'size'          => size_format( (int) $row->size, 2 ),
            'contents'      => $contents,
            'location'      => Utils::getLocationLabel( $location ),
            'location_icon' => Utils::getLocationIconUrl( $location ),
            'location_url'  => ( class_exists( RemoteStorage::class ) ? RemoteStorage::folderWebUrl( $location ) : '' ),
            'kind'          => $row->kind ?? self::KIND_MANUAL,
            'kind_label'    => Utils::getKindLabel( $row->kind ?? self::KIND_MANUAL ),
            'status'        => $row->status,
            'error'         => $row->error ?? null,
            'verification'  => Verifier::present( $row->verification ?? '' ),
        ];
        if ( $row->status === 'restoring' ) {
            $restorer = new Restorer((int) $row->id);
            $state = $restorer->loadState();
            if ( $state ) {
                $payload = $restorer->payload();
                $data['kind'] = 'restore';
                $data['progress'] = $payload['progress'];
                $data['message'] = $payload['message'];
                $data['step'] = $payload['step'];
                $data['cancel_allowed'] = $payload['cancel_allowed'];
                $data['last_tick_at'] = $payload['last_tick_at'];
            } else {
                $data['kind'] = 'restore';
                $data['progress'] = 0;
                $data['message'] = '';
            }
        } elseif ( $row->status === 'in_progress' ) {
            if ( Uploader::isUploadState( (int) $row->id ) ) {
                $uploader = new Uploader((int) $row->id);
                $uploader->loadState();
                $payload = $uploader->payload();
                $data['kind'] = 'upload';
                $data['progress'] = $payload['progress'];
                $data['message'] = $payload['message'];
                $data['step'] = $payload['step'];
                $data['received_chunks'] = $payload['received_chunks'];
                $data['total_chunks'] = $payload['total_chunks'];
                $data['received_bytes'] = $payload['received_bytes'];
                $data['total_size'] = $payload['total_size'];
                $data['last_tick_at'] = $payload['last_tick_at'];
            } else {
                $builder = new Builder((int) $row->id);
                $state = $builder->loadState();
                if ( $state ) {
                    $payload = $builder->statePayload();
                    $data['kind'] = 'backup';
                    $data['progress'] = $payload['progress'];
                    $data['message'] = $payload['message'];
                    $data['step'] = $payload['step'];
                    $data['files_total'] = $payload['files_total'];
                    $data['files_archived'] = $payload['files_archived'];
                    $data['last_tick_at'] = $payload['last_tick_at'];
                } else {
                    $data['progress'] = 0;
                    $data['message'] = '';
                }
            }
        }
        return $data;
    }

}
