<?php
namespace LimyAnalytics;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin settings controller.
 *
 * Rendering is delegated to template files in includes/views/.
 * This class handles registration, asset loading, form processing, and AJAX.
 */
class Dashboard {

    /** @var Configuration */
    private $cfg;

    /** @var EventBuffer */
    private $buffer;

    /** @var Dispatcher */
    private $dispatcher;

    /** @var string */
    private $menu_slug = 'limy-agent-analytics';

    public function __construct( $cfg, $buffer, $dispatcher ) {
        $this->cfg        = $cfg;
        $this->buffer     = $buffer;
        $this->dispatcher = $dispatcher;

        add_action( 'admin_menu',            [ $this, 'register_menu' ] );
        add_action( 'admin_init',            [ $this, 'register_setting' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'admin_notices',         [ $this, 'render_notices' ] );

        add_action( 'wp_ajax_limy_analytics_test_connection', [ $this, 'ajax_test' ] );
        add_action( 'wp_ajax_limy_analytics_force_dispatch',  [ $this, 'ajax_dispatch' ] );
        add_action( 'wp_ajax_limy_analytics_fetch_status',    [ $this, 'ajax_status' ] );
        add_action( 'wp_ajax_limy_analytics_wipe_buffer',     [ $this, 'ajax_clear' ] );
        add_action( 'wp_ajax_limy_analytics_scan_logs',       [ $this, 'ajax_scan_logs' ] );
        add_action( 'wp_ajax_limy_analytics_use_log',         [ $this, 'ajax_use_log' ] );
        add_action( 'wp_ajax_limy_analytics_reset_source',    [ $this, 'ajax_reset_source' ] );
        add_action( 'wp_ajax_limy_analytics_use_wpengine',    [ $this, 'ajax_use_wpengine' ] );
    }

    // ------------------------------------------------------------------
    //  Registration
    // ------------------------------------------------------------------

    public function register_menu() {
        add_options_page(
            __( 'Limy Agent Analytics Settings', 'limy-agent-analytics' ),
            __( 'Limy Agent Analytics', 'limy-agent-analytics' ),
            'manage_options',
            $this->menu_slug,
            [ $this, 'render_page' ]
        );
    }

    public function register_setting() {
        register_setting( 'limy_analytics_config_group', 'limy_analytics_config', [
            'type'              => 'array',
            'sanitize_callback' => [ $this, 'handle_form_submission' ],
        ] );
    }

    // ------------------------------------------------------------------
    //  Assets
    // ------------------------------------------------------------------

    public function enqueue_assets( $hook ) {
        if ( $hook !== 'settings_page_' . $this->menu_slug ) {
            return;
        }

        wp_enqueue_style(
            'limy-analytics-admin-ui',
            LIMY_AGENTIC_ANALYTICS_PLUGIN_URL . 'assets/admin.css',
            [],
            LIMY_AGENTIC_ANALYTICS_VERSION
        );

        wp_enqueue_script(
            'limy-analytics-admin-ui',
            LIMY_AGENTIC_ANALYTICS_PLUGIN_URL . 'assets/admin.js',
            [ 'jquery' ],
            LIMY_AGENTIC_ANALYTICS_VERSION,
            true
        );

        $vars = [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'limy_analytics_nonce' ),
            'i18n'     => [
                'confirm_dispatch' => __( 'Send all queued events now?', 'limy-agent-analytics' ),
                'confirm_wipe'     => __( 'Permanently delete every queued event?', 'limy-agent-analytics' ),
                'testing'          => __( 'Testing connection...', 'limy-agent-analytics' ),
                'dispatching'      => __( 'Dispatching...', 'limy-agent-analytics' ),
                'wipe_done'        => __( 'Queue cleared.', 'limy-agent-analytics' ),
                'test_failed'      => __( 'Test failed. Check your settings.', 'limy-agent-analytics' ),
                'dispatch_failed'  => __( 'Dispatch failed. Check the monitor section below.', 'limy-agent-analytics' ),
                'no_logs'          => __( 'No readable access log found. Ask your host for the log path, or whether they can stream logs.', 'limy-agent-analytics' ),
                'log_verified'     => __( 'records this site', 'limy-agent-analytics' ),
                'log_shared'       => __( 'records this site, but is shared with other sites; usable only if each line includes its host name', 'limy-agent-analytics' ),
                'log_unverified'   => __( 'readable, but this site\'s test request was not found in it', 'limy-agent-analytics' ),
                'use_log'          => __( 'Select', 'limy-agent-analytics' ),
            ],
        ];

        $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
        if (
            $action === 'reschedule_cron'
            && isset( $_GET['_wpnonce'] )
            && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'reschedule_cron' )
        ) {
            $vars['redirect_to']    = admin_url( 'options-general.php?page=' . $this->menu_slug ) . '#laa-monitor';
            $vars['redirect_after'] = 2000;
        }

        wp_localize_script( 'limy-analytics-admin-ui', 'limyAnalytics', $vars );
    }

    // ------------------------------------------------------------------
    //  Admin notices
    // ------------------------------------------------------------------

    public function render_notices() {
        foreach ( self::check_environment() as $msg ) {
            echo '<div class="notice notice-error"><p>' . esc_html( $msg ) . '</p></div>';
        }

        if ( ! function_exists( 'sodium_crypto_secretbox' ) && $this->cfg->option( 'credential' ) ) {
            echo '<div class="notice notice-warning"><p>';
            esc_html_e( 'Sodium extension unavailable — API key is stored unencrypted.', 'limy-agent-analytics' );
            echo '</p></div>';
        }

        $pending = $this->buffer->pending_count();
        if ( $pending > 10000 ) {
            echo '<div class="notice notice-warning"><p>';
            echo esc_html( sprintf(
                __( 'Queue backlog: %s entries. Verify connection settings.', 'limy-agent-analytics' ),
                number_format_i18n( $pending )
            ) );
            echo '</p></div>';
        }
    }

    // ------------------------------------------------------------------
    //  Page rendering — loads section templates
    // ------------------------------------------------------------------

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $opts      = $this->cfg->option();
        $cfg       = $this->cfg;
        $metrics   = $this->dispatcher->current_state();
        $menu_slug = $this->menu_slug;

        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

            <form method="post" action="options.php">
                <?php settings_fields( 'limy_analytics_config_group' ); ?>
                <?php include LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/views/section-connection.php'; ?>
                <?php include LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/views/section-filtering.php'; ?>
                <?php submit_button(); ?>
            </form>

            <?php
            require_once LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/sources.php';
            require_once LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/access-log.php';
            $sources = [
                'cdn'        => SourceDetector::cdn(),
                'page_cache' => SourceDetector::page_cache(),
                'server'     => SourceDetector::server(),
                'log'        => AccessLog::status(),
                'wp_engine'  => AccessLog::wp_engine_log_url( 'current' ) !== null,
            ];
            include LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/views/section-sources.php';
            include LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/views/section-monitor.php';
            ?>
        </div>
        <?php
    }

    // ------------------------------------------------------------------
    //  Form processing
    // ------------------------------------------------------------------

    public function handle_form_submission( $input ) {
        $current = $this->cfg->option();

        $current['active']           = ! empty( $input['active'] );
        $current['ignore_dashboard'] = ! empty( $input['ignore_dashboard'] );
        $current['ignore_scheduled'] = ! empty( $input['ignore_scheduled'] );
        $current['ignore_xhr']       = ! empty( $input['ignore_xhr'] );
        $current['ignore_api']       = ! empty( $input['ignore_api'] );

        $existing_key = $this->cfg->fetch_api_credential();

        if ( ! empty( $input['credential'] ) ) {
            $raw = wp_unslash( $input['credential'] );
            if ( strpos( $raw, '*' ) === false && $raw !== '' ) {
                $current['credential'] = $this->cfg->seal( $raw );
            } elseif ( $existing_key ) {
                $current['credential'] = $this->cfg->option( 'credential' ) ?: '';
            }
        } elseif ( $existing_key ) {
            $current['credential'] = $this->cfg->option( 'credential' ) ?: '';
        }

        if ( isset( $input['collector_url'] ) ) {
            $current['collector_url'] = esc_url_raw( wp_unslash( $input['collector_url'] ) );
        }
        if ( isset( $input['masked_params'] ) ) {
            $current['masked_params'] = sanitize_text_field( wp_unslash( $input['masked_params'] ) );
        }
        if ( isset( $input['excluded_routes'] ) ) {
            $current['excluded_routes'] = sanitize_textarea_field( wp_unslash( $input['excluded_routes'] ) );
        }

        $clamp_rules = [
            'dispatch_limit'     => [ 50, 1000 ],
            'dispatch_frequency' => [ 30, 600 ],
        ];
        foreach ( $clamp_rules as $field => $bounds ) {
            if ( isset( $input[ $field ] ) ) {
                $current[ $field ] = min( $bounds[1], max( $bounds[0], (int) wp_unslash( $input[ $field ] ) ) );
            }
        }

        // If the dispatch frequency changed, reschedule the cron to use the new interval.
        $old_freq = (int) $this->cfg->option( 'dispatch_frequency', 60 );
        $new_freq = $current['dispatch_frequency'] ?? $old_freq;
        if ( $new_freq !== $old_freq ) {
            wp_clear_scheduled_hook( 'limy_analytics_dispatch_events' );
            $schedule = ( $new_freq !== 60 ) ? 'limy_analytics_custom_interval' : 'limy_analytics_per_minute';
            wp_schedule_event( time() + $new_freq, $schedule, 'limy_analytics_dispatch_events' );
        }

        return $current;
    }

    // ------------------------------------------------------------------
    //  Environment checks
    // ------------------------------------------------------------------

    private static function check_environment() {
        $issues = [];

        if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
            $issues[] = sprintf(
                __( 'Limy Agent Analytics needs PHP 7.4+. Current: %s.', 'limy-agent-analytics' ),
                PHP_VERSION
            );
        }

        if ( version_compare( get_bloginfo( 'version' ), '6.0', '<' ) ) {
            $issues[] = sprintf(
                __( 'Limy Agent Analytics needs WordPress 6.0+. Current: %s.', 'limy-agent-analytics' ),
                get_bloginfo( 'version' )
            );
        }

        if ( ! function_exists( 'curl_init' ) && ! ini_get( 'allow_url_fopen' ) ) {
            $issues[] = __( 'Either cURL or allow_url_fopen must be enabled.', 'limy-agent-analytics' );
        }

        if ( ! extension_loaded( 'json' ) ) {
            $issues[] = __( 'The JSON PHP extension is required.', 'limy-agent-analytics' );
        }

        return $issues;
    }

    // ------------------------------------------------------------------
    //  AJAX handlers
    // ------------------------------------------------------------------

    public function ajax_test() {
        check_ajax_referer( 'limy_analytics_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die();
        }
        wp_send_json( $this->dispatcher->test_connectivity() );
    }

    public function ajax_dispatch() {
        check_ajax_referer( 'limy_analytics_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die();
        }

        $ok = $this->dispatcher->run();
        wp_send_json( [
            'success' => $ok,
            'message' => $ok
                ? __( 'Queue dispatched.', 'limy-agent-analytics' )
                : __( 'Dispatch failed. See monitor section below.', 'limy-agent-analytics' ),
        ] );
    }

    public function ajax_status() {
        check_ajax_referer( 'limy_analytics_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die();
        }
        wp_send_json( $this->dispatcher->current_state() );
    }

    public function ajax_clear() {
        check_ajax_referer( 'limy_analytics_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
        }

        $this->buffer->flush_all();
        wp_send_json_success( [
            'message' => __( 'Queue wiped.', 'limy-agent-analytics' ),
        ] );
    }

    private function guard_admin_ajax() {
        check_ajax_referer( 'limy_analytics_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
        }
    }

    private function access_log_reader() {
        require_once LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/observer.php';
        require_once LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/access-log.php';
        return new AccessLog( $this->buffer, new Tracker( $this->buffer, $this->cfg ) );
    }

    public function ajax_scan_logs() {
        $this->guard_admin_ajax();
        wp_send_json_success( [ 'logs' => $this->access_log_reader()->scan() ] );
    }

    public function ajax_use_log() {
        $this->guard_admin_ajax();
        $path = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '';
        if ( ! $this->access_log_reader()->activate( $path ) ) {
            wp_send_json_error( [ 'message' => __( 'That file is not a readable, recently written log in Combined Log Format for this site only (a shared log must include the host name on each line).', 'limy-agent-analytics' ) ] );
        }
        wp_send_json_success( [ 'message' => __( 'Shipping the access log. Plugin capture is now off to avoid double counting.', 'limy-agent-analytics' ) ] );
    }

    public function ajax_use_wpengine() {
        $this->guard_admin_ajax();
        if ( ! $this->access_log_reader()->activate_wp_engine() ) {
            wp_send_json_error( [ 'message' => __( 'The WP Engine access log could not be read from this site.', 'limy-agent-analytics' ) ] );
        }
        wp_send_json_success( [ 'message' => __( 'Shipping the WP Engine access log, including cached requests. Plugin capture is now off to avoid double counting.', 'limy-agent-analytics' ) ] );
    }

    public function ajax_reset_source() {
        $this->guard_admin_ajax();
        require_once LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/access-log.php';
        AccessLog::deactivate();
        delete_option( AccessLog::CURSOR_OPTION );
        wp_send_json_success( [ 'message' => __( 'Back to plugin capture.', 'limy-agent-analytics' ) ] );
    }
}
