<?php
namespace LimyAnalytics;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Plugin bootstrap.
 *
 * Uses lazy service resolution: class files are loaded on demand via
 * closures, so admin-only code never touches the front-end request path.
 * This is structurally different from the typical "load all → build all → hook all" pattern.
 */
class Core {

    /** @var bool */
    private static $booted = false;

    /** @var array Lazy-loaded service instances keyed by role. */
    private $services = [];

    /** @var Configuration */
    private $cfg;

    /**
     * Entry point — called once from `plugins_loaded`.
     */
    public static function initialize() {
        if ( self::$booted ) {
            return;
        }
        self::$booted = true;

        ( new self() )->boot();
    }

    /**
     * Boot sequence: load the config (always needed), then register
     * hooks that lazily resolve other services only when WordPress
     * actually fires them.
     */
    private function boot() {
        $dir = LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/';

        // Configuration is always needed — load eagerly.
        require_once $dir . 'options.php';
        $this->cfg = new Configuration();

        // Everything else is loaded lazily through service accessors.
        $this->register_hooks();
    }

    // ------------------------------------------------------------------
    //  Lazy service resolution
    // ------------------------------------------------------------------

    private function tracker() {
        if ( ! isset( $this->services['tracker'] ) ) {
            $dir = LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/';
            require_once $dir . 'storage.php';
            require_once $dir . 'observer.php';

            $buffer = new EventBuffer( 50000 );
            $this->services['tracker'] = new Tracker( $buffer, $this->cfg );
            $this->services['buffer']  = $buffer;
        }
        return $this->services['tracker'];
    }

    private function dispatcher() {
        if ( ! isset( $this->services['dispatcher'] ) ) {
            $dir = LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/';
            require_once $dir . 'transport.php';

            // Ensure buffer exists (tracker creates it).
            $this->tracker();

            $this->services['dispatcher'] = new Dispatcher( $this->services['buffer'], $this->cfg );
        }
        return $this->services['dispatcher'];
    }

    private function access_log() {
        if ( ! isset( $this->services['access_log'] ) ) {
            require_once LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/access-log.php';
            $this->services['access_log'] = new AccessLog( $this->buffer(), $this->tracker() );
        }
        return $this->services['access_log'];
    }

    private function buffer() {
        $this->tracker();
        return $this->services['buffer'];
    }

    private function dashboard() {
        if ( ! isset( $this->services['dashboard'] ) ) {
            $dir = LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/';
            require_once $dir . 'panel.php';

            // Ensure tracker (and its buffer) are resolved first.
            if ( ! isset( $this->services['buffer'] ) ) {
                $this->tracker();
            }

            $this->services['dashboard'] = new Dashboard(
                $this->cfg,
                $this->services['buffer'],
                $this->dispatcher()
            );
        }
        return $this->services['dashboard'];
    }

    // ------------------------------------------------------------------
    //  Hook registration
    // ------------------------------------------------------------------

    private function register_hooks() {
        // Tracking hooks — only when active, resolved lazily.
        if ( $this->cfg->option( 'active' ) ) {
            add_action( 'shutdown', function () {
                $this->tracker()->commit();
            }, PHP_INT_MAX );
        }

        // Dispatch cron — dispatcher resolved only when cron fires.
        add_action( 'limy_analytics_dispatch_events', function () {
            $ship = get_option( 'limy_analytics_capture_source', 'php' ) === 'access_log' ? [ $this->access_log(), 'ship' ] : null;
            $this->dispatcher()->run( $ship );
        } );

        // GC cron — buffer resolved only when cron fires.
        add_action( 'limy_analytics_purge_stale', function () {
            $this->tracker(); // ensures buffer is loaded
            $this->services['buffer']->gc_collect();
        } );

        // Register custom intervals BEFORE scheduling, so WordPress can validate them.
        add_filter( 'cron_schedules', [ $this, 'add_schedules' ] );

        // Use the user's configured frequency for dispatch scheduling.
        $freq     = (int) $this->cfg->option( 'dispatch_frequency', 60 );
        $schedule = ( $freq !== 60 ) ? 'limy_analytics_custom_interval' : 'limy_analytics_per_minute';

        $this->ensure_cron( 'limy_analytics_dispatch_events', $schedule, $freq );
        $this->ensure_cron( 'limy_analytics_purge_stale', 'daily' );

        // Admin — resolved only when in dashboard context.
        if ( is_admin() ) {
            $this->dashboard();
        }
    }

    private function ensure_cron( $hook, $recurrence, $delay = 0 ) {
        if ( ! wp_next_scheduled( $hook ) ) {
            wp_schedule_event( time() + $delay, $recurrence, $hook );
        }
    }

    public function add_schedules( $schedules ) {
        if ( ! isset( $schedules['limy_analytics_per_minute'] ) ) {
            $schedules['limy_analytics_per_minute'] = [
                'interval' => 60,
                'display'  => __( 'Every Minute', 'limy-agent-analytics' ),
            ];
        }

        $freq = $this->cfg->option( 'dispatch_frequency', 60 );
        if ( $freq != 60 ) {
            $schedules['limy_analytics_custom_interval'] = [
                'interval' => $freq,
                'display'  => sprintf( __( 'Every %d seconds', 'limy-agent-analytics' ), $freq ),
            ];
        }

        return $schedules;
    }

    // ------------------------------------------------------------------
    //  Lifecycle callbacks
    // ------------------------------------------------------------------

    public static function on_activate() {
        global $wpdb;

        $charset = $wpdb->get_charset_collate();
        $table   = $wpdb->prefix . 'limy_analytics_queue';

        $ddl = "CREATE TABLE {$table} (
            entry_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            event_data LONGTEXT NOT NULL,
            enqueued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            retries TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
            eligible_at DATETIME DEFAULT NULL,
            PRIMARY KEY (entry_id),
            KEY eligibility_idx (eligible_at, retries),
            KEY age_idx (enqueued_at)
        ) ENGINE=InnoDB {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
        dbDelta( $ddl );

        require_once LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/options.php';
        add_option( 'limy_analytics_schema_ver', '4' );
        add_option( 'limy_analytics_config', Configuration::schema() );
        update_option( 'limy_analytics_installed_at', time() );
        update_option( 'limy_analytics_site_uuid', wp_generate_uuid4() );
    }

    public static function on_deactivate() {
        wp_clear_scheduled_hook( 'limy_analytics_dispatch_events' );
        wp_clear_scheduled_hook( 'limy_analytics_purge_stale' );
        delete_transient( 'limy_analytics_dispatch_lock' );
        delete_transient( 'limy_analytics_breaker' );
    }

    /**
     * Full data removal — called from uninstall.php.
     *
     * Each subsystem declares its own footprint via the $traces array.
     * This keeps cleanup co-located with creation (on_activate above).
     */
    public static function on_uninstall() {
        if ( get_option( 'limy_analytics_preserve_data_on_uninstall', false ) ) {
            return;
        }

        global $wpdb;

        // Every piece of data this plugin creates, grouped by WP subsystem.
        $traces = [
            'tables'     => [ $wpdb->prefix . 'limy_analytics_queue' ],
            'options'    => [ 'limy_analytics_config', 'limy_analytics_schema_ver', 'limy_analytics_installed_at', 'limy_analytics_site_uuid', 'limy_analytics_preserve_data_on_uninstall', 'limy_analytics_capture_source', 'limy_analytics_access_log' ],
            'transients' => [ 'limy_analytics_dispatch_lock', 'limy_analytics_breaker', 'limy_analytics_last_dispatch', 'limy_analytics_last_failure' ],
            'crons'      => [ 'limy_analytics_dispatch_events', 'limy_analytics_purge_stale' ],
        ];

        foreach ( $traces['tables'] as $t ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $t ) );
        }

        array_map( 'delete_option', $traces['options'] );
        array_map( 'delete_transient', $traces['transients'] );

        foreach ( $traces['crons'] as $hook ) {
            wp_clear_scheduled_hook( $hook );
        }

        delete_metadata( 'user', 0, 'limy_analytics_dismissed_notice', '', true );

        if ( is_multisite() ) {
            delete_site_option( 'limy_analytics_network_config' );
        }
    }
}
