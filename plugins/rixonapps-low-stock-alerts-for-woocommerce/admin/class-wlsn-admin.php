<?php
defined( 'ABSPATH' ) || exit;

class WLSN_Admin {

    /**
     * OmniSupply AI product page used by the in-plugin upgrade card.
     *
     * @var string
     */
    const OMNISUPPLY_URL = 'https://appsforwp.com/omnisupply-ai-woocommerce-stock-replenishment-plugin/';

    public static function init() {
        add_action( 'admin_menu', [ __CLASS__, 'add_menu' ] );
        add_action( 'admin_init', [ __CLASS__, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
        add_action( 'wp_ajax_wlsn_send_test', [ __CLASS__, 'ajax_send_test' ] );
        add_action( 'wp_ajax_wlsn_manual_digest', [ __CLASS__, 'ajax_manual_digest' ] );
    }

    public static function add_menu() {
        add_submenu_page(
            'woocommerce',
            __( 'RixonApps Low Stock Alerts', 'rixonapps-low-stock-alerts-for-woocommerce' ),
            __( 'RixonApps Low Stock Alerts', 'rixonapps-low-stock-alerts-for-woocommerce' ),
            'manage_woocommerce',
            'wlsn-settings',
            [ __CLASS__, 'render_page' ]
        );
    }

    public static function register_settings() {
        register_setting(
            'wlsn_settings_group',
            'wlsn_settings',
            [
                'sanitize_callback' => [ __CLASS__, 'sanitize_settings' ],
            ]
        );

        register_setting(
            'wlsn_email_settings_group',
            'wlsn_email_settings',
            [
                'sanitize_callback' => [ 'WLSN_Email', 'sanitize_settings' ],
            ]
        );
    }

    /**
     * Sanitise the existing notifier settings without changing their option keys.
     *
     * @param mixed $input Settings API input.
     * @return array<string, string|int>
     */
    public static function sanitize_settings( $input ) {
        $input   = is_array( $input ) ? $input : [];
        $current = get_option( 'wlsn_settings', [] );
        $current = is_array( $current ) ? $current : [];
        $clean   = [];

        $clean['global_threshold'] = absint( self::get_input_value( $input, 'global_threshold', $current['global_threshold'] ?? 5 ) );
        $clean['recipients'] = sanitize_textarea_field( self::get_input_value( $input, 'recipients', $current['recipients'] ?? '' ) );
        $clean['notify_on_save'] = 'yes' === self::get_input_value( $input, 'notify_on_save', $current['notify_on_save'] ?? 'no' ) ? 'yes' : 'no';
        $clean['daily_digest'] = 'yes' === self::get_input_value( $input, 'daily_digest', $current['daily_digest'] ?? 'no' ) ? 'yes' : 'no';
        $clean['digest_time'] = sanitize_text_field( self::get_input_value( $input, 'digest_time', $current['digest_time'] ?? '08:00' ) );
        $clean['slack_webhook_url'] = esc_url_raw( trim( self::get_input_value( $input, 'slack_webhook_url', $current['slack_webhook_url'] ?? '' ) ) );
        $clean['email_subject'] = sanitize_text_field( self::get_input_value( $input, 'email_subject', $current['email_subject'] ?? '' ) );

        return $clean;
    }

    public static function enqueue_assets( $hook ) {
        $allowed_hooks = [ 'woocommerce_page_wlsn-settings' ];
        if ( ! in_array( $hook, $allowed_hooks, true ) ) {
            return;
        }

        add_thickbox();

        wp_enqueue_style( 'wlsn-admin', WLSN_PLUGIN_URL . 'assets/css/admin.css', [], (string) filemtime( WLSN_PLUGIN_DIR . 'assets/css/admin.css' ) );
        wp_enqueue_script( 'wlsn-admin', WLSN_PLUGIN_URL . 'assets/js/admin.js', [ 'jquery' ], (string) filemtime( WLSN_PLUGIN_DIR . 'assets/js/admin.js' ), true );
        wp_localize_script(
            'wlsn-admin',
            'wlsnData',
            [
                'nonce'   => wp_create_nonce( 'wlsn_ajax' ),
                'ajaxurl' => admin_url( 'admin-ajax.php' ),
                'sending' => __( 'Sending…', 'rixonapps-low-stock-alerts-for-woocommerce' ),
                'sent'    => __( 'Sent to the configured recipient(s). Check the inbox and spam folder.', 'rixonapps-low-stock-alerts-for-woocommerce' ),
                'error'   => __( 'Could not send. Check Email Settings and your delivery configuration.', 'rixonapps-low-stock-alerts-for-woocommerce' ),
            ]
        );
    }

    public static function ajax_send_test() {
        check_ajax_referer( 'wlsn_ajax', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'You do not have permission to send this email.', 'rixonapps-low-stock-alerts-for-woocommerce' ) ] );
        }

        if ( WLSN_Notifier::send_test_email() ) {
            wp_send_json_success( [ 'message' => __( 'Test email handed to the configured delivery service.', 'rixonapps-low-stock-alerts-for-woocommerce' ) ] );
        }

        $message = WLSN_Notifier::get_last_error();
        wp_send_json_error(
            [
                'message' => '' !== $message ? $message : __( 'The test email could not be sent.', 'rixonapps-low-stock-alerts-for-woocommerce' ),
            ]
        );
    }

    public static function ajax_manual_digest() {
        check_ajax_referer( 'wlsn_ajax', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'You do not have permission to send this email.', 'rixonapps-low-stock-alerts-for-woocommerce' ) ] );
        }

        $items = WLSN_Checker::get_all_low_stock();
        if ( empty( $items ) ) {
            wp_send_json_error( [ 'message' => __( 'No low stock products found — nothing to send.', 'rixonapps-low-stock-alerts-for-woocommerce' ) ] );
        }

        if ( WLSN_Notifier::send_digest( $items ) ) {
            wp_send_json_success( [ 'count' => count( $items ) ] );
        }

        $message = WLSN_Notifier::get_last_error();
        wp_send_json_error(
            [
                'message' => '' !== $message ? $message : __( 'The digest could not be sent.', 'rixonapps-low-stock-alerts-for-woocommerce' ),
            ]
        );
    }

    public static function render_page() {
        $settings = WLSN_Settings::get();
        $settings = is_array( $settings ) ? $settings : [];
        $items    = WLSN_Checker::get_all_low_stock();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selection; it does not change data and is sanitized below.
        $tab      = isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
        if ( ! in_array( $tab, [ 'settings', 'report', 'email' ], true ) ) {
            $tab = 'settings';
        }

        $guide_url = add_query_arg(
            [
                'TB_iframe' => 'true',
                'width'     => 1100,
                'height'    => 780,
            ],
            WLSN_PLUGIN_URL . 'assets/docs/low-stock-notifier-setup-guide.pdf'
        );

        $alert_count = is_array( $items ) ? count( $items ) : 0;
        ?>
        <div class="wrap wlsn-wrap wlsn-admin-wrapper">
            <div class="wlsn-app-shell">
                <aside class="wlsn-app-sidebar">
                    <div class="wlsn-sidebar-brand">
                        <span class="wlsn-logo-mark" aria-hidden="true">
                            <i></i><i></i><i></i><i></i>
                        </span>
                        <div>
                            <strong><?php esc_html_e( 'Low Stock', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong>
                            <span><?php esc_html_e( 'Notifier', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                        </div>
                    </div>

                    <nav class="wlsn-side-nav" aria-label="<?php esc_attr_e( 'RixonApps Low Stock Alerts sections', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=settings' ) ); ?>" class="<?php echo 'settings' === $tab ? 'is-active' : ''; ?>">
                            <span class="dashicons dashicons-dashboard" aria-hidden="true"></span>
                            <span><?php esc_html_e( 'Command Centre', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=report' ) ); ?>" class="<?php echo 'report' === $tab ? 'is-active' : ''; ?>">
                            <span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
                            <span><?php esc_html_e( 'Stock Report', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                            <?php if ( $alert_count > 0 ) : ?>
                                <b><?php echo esc_html( $alert_count ); ?></b>
                            <?php endif; ?>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=email' ) ); ?>" class="<?php echo 'email' === $tab ? 'is-active' : ''; ?>">
                            <span class="dashicons dashicons-email-alt2" aria-hidden="true"></span>
                            <span><?php esc_html_e( 'Email Delivery', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                        </a>
                        <a href="<?php echo esc_url( self::OMNISUPPLY_URL ); ?>" target="_blank" rel="noopener noreferrer">
                            <span class="dashicons dashicons-networking" aria-hidden="true"></span>
                            <span><?php esc_html_e( 'OmniSupply AI', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                            <em><?php esc_html_e( 'PRO', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></em>
                        </a>
                    </nav>

                    <div class="wlsn-sidebar-command">
                        <span class="wlsn-sidebar-command-label"><?php esc_html_e( 'Quick command', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                        <strong><?php esc_html_e( 'Check stock risk now', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong>
                        <p><?php esc_html_e( 'Open the live exception report and see every product that needs attention.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=report' ) ); ?>">
                            <?php esc_html_e( 'Open stock report', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                            <span aria-hidden="true">→</span>
                        </a>
                    </div>

                    <div class="wlsn-sidebar-footer">
                        <span class="wlsn-sidebar-pulse" aria-hidden="true"></span>
                        <span><?php esc_html_e( 'Monitoring active', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                        <small>v<?php echo esc_html( WLSN_VERSION ); ?></small>
                    </div>
                </aside>

                <main class="wlsn-app-main">
                    <header class="wlsn-command-header">
                        <div>
                            <span class="wlsn-page-kicker"><?php esc_html_e( 'RixonApps Low Stock Alerts / Command Centre', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                            <?php if ( 'report' === $tab ) : ?>
                                <h1 id="wlsn-page-title"><?php esc_html_e( 'Stock Risk Report', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h1>
                                <p><?php esc_html_e( 'Review every low, critical, and out-of-stock product from one live exception list.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                            <?php elseif ( 'email' === $tab ) : ?>
                                <h1 id="wlsn-page-title"><?php esc_html_e( 'Email Delivery', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h1>
                                <p><?php esc_html_e( 'Control how inventory alerts leave the site and verify delivery before stock risk becomes urgent.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                            <?php else : ?>
                                <h1 id="wlsn-page-title"><?php esc_html_e( 'Inventory Alert Console', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h1>
                                <p><?php esc_html_e( 'Monitor stock risk, notification health, alert timing, and every workflow that needs attention.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="wlsn-command-actions">
                            <a class="button button-secondary thickbox" href="<?php echo esc_url( $guide_url ); ?>" title="<?php esc_attr_e( 'RixonApps Low Stock Alerts Setup Guide', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>">
                                <span class="dashicons dashicons-media-document" aria-hidden="true"></span>
                                <?php esc_html_e( 'Read / Print Guide', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                            </a>
                            <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=email' ) ); ?>">
                                <span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>
                                <?php esc_html_e( 'Delivery Setup', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                            </a>
                            <a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=report' ) ); ?>">
                                <span class="dashicons dashicons-chart-area" aria-hidden="true"></span>
                                <?php esc_html_e( 'View Stock Risk', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                            </a>
                        </div>
                    </header>

                    <section class="wlsn-live-operations" aria-labelledby="wlsn-live-title">
                        <div class="wlsn-live-heading">
                            <div>
                                <span class="wlsn-section-kicker"><?php esc_html_e( 'Live inventory operations', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                                <h2 id="wlsn-live-title"><?php esc_html_e( 'Stock Alert Command Centre', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                                <p><?php esc_html_e( 'These figures are live. Products inside the warning zone are ready for review now.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                            </div>
                            <div class="wlsn-system-status <?php echo $alert_count > 0 ? 'needs-attention' : ''; ?>">
                                <i aria-hidden="true"></i>
                                <span>
                                    <strong><?php esc_html_e( 'System status', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong>
                                    <small><?php echo $alert_count > 0 ? esc_html__( 'Stock attention required', 'rixonapps-low-stock-alerts-for-woocommerce' ) : esc_html__( 'All systems operational', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small>
                                </span>
                            </div>
                        </div>

                        <?php self::render_summary_cards( $items, $settings ); ?>

                        <div class="wlsn-quick-action-bar">
                            <span><?php esc_html_e( 'Quick actions', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=report' ) ); ?>"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><strong><?php esc_html_e( 'Review Alerts', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><i>›</i></a>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=settings' ) ); ?>"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><strong><?php esc_html_e( 'Alert Settings', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><i>›</i></a>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=email' ) ); ?>"><span class="dashicons dashicons-email" aria-hidden="true"></span><strong><?php esc_html_e( 'Email Delivery', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><i>›</i></a>
                            <a href="<?php echo esc_url( self::OMNISUPPLY_URL ); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-cart" aria-hidden="true"></span><strong><?php esc_html_e( 'Automate Ordering', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><i>›</i></a>
                        </div>
                    </section>

                    <div class="wlsn-main-content">
                        <?php if ( 'settings' === $tab ) : ?>
                            <?php self::render_dashboard_overview( $items, $settings ); ?>
                            <?php self::render_settings_tab( $settings ); ?>
                        <?php elseif ( 'email' === $tab ) : ?>
                            <?php self::render_email_tab(); ?>
                        <?php else : ?>
                            <?php self::render_report_tab( $items ); ?>
                        <?php endif; ?>

                        <?php self::render_omnisupply_upgrade(); ?>
                    </div>
                </main>
            </div>
        </div>
        <?php
    }


    /**
     * Render the dashboard summary cards.
     *
     * @param array<int, array<string, mixed>> $items    Low-stock report items.
     * @param array<string, mixed>             $settings Current notifier settings.
     * @return void
     */
    private static function render_summary_cards( $items, $settings ) {
        $healthy_count  = 0;
        $out_count      = 0;
        $low_count      = is_array( $items ) ? count( $items ) : 0;
        $recipient_text = isset( $settings['recipients'] ) && is_scalar( $settings['recipients'] ) ? (string) $settings['recipients'] : '';
        $recipients     = array_filter( array_map( 'trim', explode( ',', $recipient_text ) ) );
        $channel_count  = count( $recipients );

        if ( ! empty( $settings['slack_webhook_url'] ) ) {
            ++$channel_count;
        }

        if ( function_exists( 'wc_get_products' ) ) {
            $healthy_products = wc_get_products( [ 'stock_status' => 'instock', 'return' => 'ids', 'limit' => -1 ] );
            $healthy_count    = is_array( $healthy_products ) ? count( $healthy_products ) : 0;

            $out_products = wc_get_products( [ 'stock_status' => 'outofstock', 'return' => 'ids', 'limit' => -1 ] );
            $out_count    = is_array( $out_products ) ? count( $out_products ) : 0;
        }
        ?>
        <div class="wlsn-stats-grid">
            <article class="wlsn-stat-card is-healthy">
                <div class="wlsn-stat-topline">
                    <span class="wlsn-stat-icon dashicons dashicons-yes-alt" aria-hidden="true"></span>
                    <span class="wlsn-stat-trend"><?php esc_html_e( 'Available', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                </div>
                <div class="wlsn-stat-value healthy"><?php echo esc_html( $healthy_count ); ?></div>
                <div class="wlsn-stat-label"><?php esc_html_e( 'In-stock catalogue items', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></div>
                <p><?php esc_html_e( 'Products WooCommerce currently reports as in stock.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
            </article>
            <article class="wlsn-stat-card is-warning">
                <div class="wlsn-stat-topline">
                    <span class="wlsn-stat-icon dashicons dashicons-bell" aria-hidden="true"></span>
                    <span class="wlsn-stat-trend"><?php esc_html_e( 'Needs review', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                </div>
                <div class="wlsn-stat-value low"><?php echo esc_html( $low_count ); ?></div>
                <div class="wlsn-stat-label"><?php esc_html_e( 'Active low-stock triggers', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></div>
                <p><?php esc_html_e( 'Products currently inside their warning or critical zone.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
            </article>
            <article class="wlsn-stat-card is-danger">
                <div class="wlsn-stat-topline">
                    <span class="wlsn-stat-icon dashicons dashicons-dismiss" aria-hidden="true"></span>
                    <span class="wlsn-stat-trend"><?php esc_html_e( 'Urgent', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                </div>
                <div class="wlsn-stat-value out"><?php echo esc_html( $out_count ); ?></div>
                <div class="wlsn-stat-label"><?php esc_html_e( 'Out-of-stock products', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></div>
                <p><?php esc_html_e( 'Catalogue items with no available stock recorded.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
            </article>
            <article class="wlsn-stat-card is-channels">
                <div class="wlsn-stat-topline">
                    <span class="wlsn-stat-icon dashicons dashicons-share" aria-hidden="true"></span>
                    <span class="wlsn-stat-trend"><?php esc_html_e( 'Connected', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                </div>
                <div class="wlsn-stat-value channels"><?php echo esc_html( $channel_count ); ?></div>
                <div class="wlsn-stat-label"><?php esc_html_e( 'Configured alert channels', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></div>
                <p><?php esc_html_e( 'Email recipients plus an optional Slack webhook.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
            </article>
        </div>
        <?php
    }

    /**
     * Render the dashboard monitoring overview without changing notifier behaviour.
     *
     * @param array<int, array<string, mixed>> $items    Low-stock report items.
     * @param array<string, mixed>             $settings Current notifier settings.
     * @return void
     */
    private static function render_dashboard_overview( $items, $settings ) {
        $instant_enabled = 'yes' === ( isset( $settings['notify_on_save'] ) ? $settings['notify_on_save'] : 'yes' );
        $digest_enabled  = 'yes' === ( isset( $settings['daily_digest'] ) ? $settings['daily_digest'] : 'yes' );
        $digest_time     = isset( $settings['digest_time'] ) && is_scalar( $settings['digest_time'] ) ? (string) $settings['digest_time'] : '08:00';
        $recipient_text  = isset( $settings['recipients'] ) && is_scalar( $settings['recipients'] ) ? (string) $settings['recipients'] : '';
        $recipient_count = count( array_filter( array_map( 'trim', explode( ',', $recipient_text ) ) ) );
        $slack_enabled   = ! empty( $settings['slack_webhook_url'] );
        $email_settings  = WLSN_Email::get_settings();
        $email_mode      = 'smtp' === $email_settings['mode'] ? __( 'Dedicated SMTP', 'rixonapps-low-stock-alerts-for-woocommerce' ) : __( 'Website Mail', 'rixonapps-low-stock-alerts-for-woocommerce' );
        $next_digest     = wp_next_scheduled( 'wlsn_daily_digest' );
        /* translators: %s: Configured daily digest time. */
        $digest_time_label = sprintf( __( 'Configured send time: %s server time.', 'rixonapps-low-stock-alerts-for-woocommerce' ), $digest_time );
        /* translators: %d: Number of configured email recipients. */
        $recipient_label = sprintf( _n( '%d recipient', '%d recipients', $recipient_count, 'rixonapps-low-stock-alerts-for-woocommerce' ), $recipient_count );
        ?>
        <section class="wlsn-dashboard-grid">
            <div class="wlsn-panel wlsn-monitoring-panel">
                <div class="wlsn-section-heading">
                    <div>
                        <span class="wlsn-section-kicker"><?php esc_html_e( 'System status', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                        <h2><?php esc_html_e( 'Your alert workflow at a glance', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                    </div>
                    <span class="wlsn-health-pill <?php echo esc_attr( empty( $items ) ? 'is-clear' : 'is-attention' ); ?>">
                        <i></i>
                        <?php echo empty( $items ) ? esc_html__( 'Stock position clear', 'rixonapps-low-stock-alerts-for-woocommerce' ) : esc_html__( 'Attention required', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                    </span>
                </div>
                <div class="wlsn-status-list">
                    <div class="wlsn-status-row">
                        <span class="wlsn-status-row-icon dashicons dashicons-controls-volumeon" aria-hidden="true"></span>
                        <div><strong><?php esc_html_e( 'Instant stock alerts', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Triggered when a saved stock level enters the alert zone.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div>
                        <span class="wlsn-state <?php echo esc_attr( $instant_enabled ? 'is-on' : 'is-off' ); ?>"><?php echo $instant_enabled ? esc_html__( 'Enabled', 'rixonapps-low-stock-alerts-for-woocommerce' ) : esc_html__( 'Disabled', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                    </div>
                    <div class="wlsn-status-row">
                        <span class="wlsn-status-row-icon dashicons dashicons-calendar-alt" aria-hidden="true"></span>
                        <div><strong><?php esc_html_e( 'Daily inventory digest', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php echo esc_html( $digest_time_label ); ?></small></div>
                        <span class="wlsn-state <?php echo esc_attr( $digest_enabled ? 'is-on' : 'is-off' ); ?>"><?php echo $digest_enabled ? esc_html__( 'Enabled', 'rixonapps-low-stock-alerts-for-woocommerce' ) : esc_html__( 'Disabled', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                    </div>
                    <div class="wlsn-status-row">
                        <span class="wlsn-status-row-icon dashicons dashicons-groups" aria-hidden="true"></span>
                        <div><strong><?php esc_html_e( 'Notification recipients', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'People who receive notifier emails.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div>
                        <span class="wlsn-state <?php echo esc_attr( $recipient_count > 0 ? 'is-on' : 'is-off' ); ?>"><?php echo esc_html( $recipient_label ); ?></span>
                    </div>
                    <div class="wlsn-status-row">
                        <span class="wlsn-status-row-icon dashicons dashicons-email" aria-hidden="true"></span>
                        <div><strong><?php esc_html_e( 'Email delivery route', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'The mail method used by notifier alerts and digests.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div>
                        <span class="wlsn-state is-neutral"><?php echo esc_html( $email_mode ); ?></span>
                    </div>
                    <div class="wlsn-status-row">
                        <span class="wlsn-status-row-icon dashicons dashicons-megaphone" aria-hidden="true"></span>
                        <div><strong><?php esc_html_e( 'Slack webhook', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Optional real-time team channel notification.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div>
                        <span class="wlsn-state <?php echo esc_attr( $slack_enabled ? 'is-on' : 'is-off' ); ?>"><?php echo $slack_enabled ? esc_html__( 'Connected', 'rixonapps-low-stock-alerts-for-woocommerce' ) : esc_html__( 'Not connected', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                    </div>
                </div>
                <?php if ( $next_digest ) : ?>
                    <div class="wlsn-next-run">
                        <span class="dashicons dashicons-clock" aria-hidden="true"></span>
                        <strong><?php esc_html_e( 'Next scheduled digest', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong>
                        <span><?php echo esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next_digest ), get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="wlsn-panel wlsn-flow-panel">
                <span class="wlsn-section-kicker"><?php esc_html_e( 'How it works', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                <h2><?php esc_html_e( 'From stock change to team action', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                <div class="wlsn-flow-steps">
                    <div class="wlsn-flow-step"><span>01</span><div><strong><?php esc_html_e( 'Watch', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'WooCommerce stock changes are checked against global or product-level thresholds.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div></div>
                    <div class="wlsn-flow-step"><span>02</span><div><strong><?php esc_html_e( 'Classify', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Products are separated into low, critical, or out-of-stock urgency.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div></div>
                    <div class="wlsn-flow-step"><span>03</span><div><strong><?php esc_html_e( 'Notify', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Configured recipients and Slack can receive the alert immediately.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div></div>
                    <div class="wlsn-flow-step"><span>04</span><div><strong><?php esc_html_e( 'Review', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Use the live report or daily digest to prioritise replenishment work.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div></div>
                </div>
                <div class="wlsn-quick-links">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=report' ) ); ?>"><span class="dashicons dashicons-list-view" aria-hidden="true"></span><?php esc_html_e( 'Open live stock report', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></a>
                    <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>"><span class="dashicons dashicons-products" aria-hidden="true"></span><?php esc_html_e( 'Manage WooCommerce products', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></a>
                </div>
            </div>
        </section>
        <?php
    }

    /**
     * Render the email settings tab inside the main plugin page.
     *
     * @return void
     */
    private static function render_email_tab() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $settings          = WLSN_Email::get_settings();
        $notifier_settings = WLSN_Settings::get();
        $notifier_settings = is_array( $notifier_settings ) ? $notifier_settings : [];
        $recipient_value   = isset( $notifier_settings['recipients'] ) && is_scalar( $notifier_settings['recipients'] ) ? (string) $notifier_settings['recipients'] : '';
        $is_custom         = 'smtp' === $settings['mode'];
        $is_ready          = WLSN_Email::is_custom_smtp_ready();
        $has_password      = ! empty( $settings['smtp_password'] );
        ?>
            <?php settings_errors( 'wlsn_settings' ); ?>
            <?php settings_errors( 'wlsn_email_settings' ); ?>

            <form class="wlsn-recipient-settings-form" method="post" action="options.php">
                <?php settings_fields( 'wlsn_settings_group' ); ?>
                <section class="wlsn-card wlsn-recipient-card" aria-labelledby="wlsn-recipient-title">
                    <div class="wlsn-recipient-card__header">
                        <span class="wlsn-recipient-card__icon dashicons dashicons-email-alt" aria-hidden="true"></span>
                        <div>
                            <span class="wlsn-recipient-card__eyebrow"><?php esc_html_e( 'ALERT DELIVERY', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                            <h2 id="wlsn-recipient-title"><?php esc_html_e( 'Alert Recipients', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                            <p><?php esc_html_e( 'Choose who receives low-stock and out-of-stock notifications.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                        </div>
                    </div>

                    <div class="wlsn-recipient-card__body">
                        <div class="wlsn-recipient-card__field">
                            <label for="wlsn_alert_recipients"><?php esc_html_e( 'Recipient email addresses', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label>
                            <textarea id="wlsn_alert_recipients" name="wlsn_settings[recipients]" rows="4" placeholder="admin@example.com, buyer@example.com"><?php echo esc_textarea( $recipient_value ); ?></textarea>
                            <p class="description"><?php esc_html_e( 'Separate multiple addresses with commas.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                        </div>

                        <aside class="wlsn-recipient-card__privacy" aria-label="<?php esc_attr_e( 'Recipient privacy', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>">
                            <span class="dashicons dashicons-privacy" aria-hidden="true"></span>
                            <div>
                                <strong><?php esc_html_e( 'Private delivery', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong>
                                <p><?php esc_html_e( 'Every recipient receives a separate email. Other recipient addresses are never shown.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                            </div>
                        </aside>
                    </div>

                    <div class="wlsn-recipient-card__footer">
                        <?php submit_button( __( 'Save Alert Recipients', 'rixonapps-low-stock-alerts-for-woocommerce' ), 'primary', 'submit', false ); ?>
                    </div>
                </section>
            </form>

            <form class="wlsn-email-settings-form" method="post" action="options.php">
                <?php settings_fields( 'wlsn_email_settings_group' ); ?>

                <div class="wlsn-card wlsn-card-mail-method">
                    <h2><?php esc_html_e( 'Outbound Email Method', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                    <p class="description wlsn-intro">
                        <?php esc_html_e( 'Website Mail uses the current WordPress wp_mail() setup automatically. That includes any existing SMTP plugin or server mail service. Custom SMTP applies only to RixonApps Low Stock Alerts emails and never changes email delivery for WooCommerce or other plugins.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                    </p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Delivery method', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                            <td>
                                <label class="wlsn-radio-row">
                                    <input type="radio" name="wlsn_email_settings[mode]" value="site" <?php checked( $is_custom, false ); ?>>
                                    <strong><?php esc_html_e( 'Website Mail (recommended when the site already sends email)', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong>
                                </label>
                                <p class="description">
                                    <?php esc_html_e( 'Uses the site’s existing WordPress mail configuration automatically. No SMTP details are copied, detected, or changed by this plugin.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                                </p>
                                <label class="wlsn-radio-row">
                                    <input type="radio" name="wlsn_email_settings[mode]" value="smtp" <?php checked( $is_custom, true ); ?>>
                                    <strong><?php esc_html_e( 'Custom SMTP for RixonApps Low Stock Alerts only', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong>
                                </label>
                                <p class="description">
                                    <?php esc_html_e( 'Use this when you need a dedicated sender or the site does not already have a working mail service.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                                    <?php if ( $is_custom && ! $is_ready ) : ?>
                                        <span class="wlsn-inline-error"><?php esc_html_e( 'Custom SMTP is selected but is incomplete. Alerts will not send until a host and port are saved.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                                    <?php endif; ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="wlsn-card wlsn-card-smtp">
                    <h2><?php esc_html_e( 'Custom SMTP Server', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="wlsn_smtp_host"><?php esc_html_e( 'SMTP host', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_smtp_host" type="text" name="wlsn_email_settings[smtp_host]" class="regular-text"
                                    value="<?php echo esc_attr( $settings['smtp_host'] ); ?>" placeholder="smtp.example.com" autocomplete="off">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_smtp_port"><?php esc_html_e( 'SMTP port', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_smtp_port" type="number" name="wlsn_email_settings[smtp_port]" class="small-text" min="1" max="65535"
                                    value="<?php echo esc_attr( $settings['smtp_port'] ); ?>">
                                <p class="description"><?php esc_html_e( 'Most providers use 587 with TLS or 465 with SSL.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_smtp_encryption"><?php esc_html_e( 'Encryption', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <select id="wlsn_smtp_encryption" name="wlsn_email_settings[smtp_encryption]">
                                    <option value="tls" <?php selected( $settings['smtp_encryption'], 'tls' ); ?>><?php esc_html_e( 'TLS', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></option>
                                    <option value="ssl" <?php selected( $settings['smtp_encryption'], 'ssl' ); ?>><?php esc_html_e( 'SSL', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></option>
                                    <option value="none" <?php selected( $settings['smtp_encryption'], 'none' ); ?>><?php esc_html_e( 'None', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_smtp_username"><?php esc_html_e( 'SMTP username', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_smtp_username" type="text" name="wlsn_email_settings[smtp_username]" class="regular-text"
                                    value="<?php echo esc_attr( $settings['smtp_username'] ); ?>" autocomplete="username">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_smtp_password"><?php esc_html_e( 'SMTP password', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_smtp_password" type="password" name="wlsn_email_settings[smtp_password]" class="regular-text" value="" autocomplete="new-password">
                                <p class="description">
                                    <?php echo esc_html( $has_password ? __( 'A password is already saved securely. Leave this blank to keep it unchanged.', 'rixonapps-low-stock-alerts-for-woocommerce' ) : __( 'Stored encrypted in the WordPress options table using the site’s WordPress salt.', 'rixonapps-low-stock-alerts-for-woocommerce' ) ); ?>
                                </p>
                                <?php if ( $has_password ) : ?>
                                    <label>
                                        <input type="checkbox" name="wlsn_email_settings[clear_smtp_password]" value="yes">
                                        <?php esc_html_e( 'Remove the saved SMTP password', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                                    </label>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="wlsn-card wlsn-card-sender">
                    <h2><?php esc_html_e( 'Sender Details', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="wlsn_from_name"><?php esc_html_e( 'From name', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_from_name" type="text" name="wlsn_email_settings[from_name]" class="regular-text"
                                    value="<?php echo esc_attr( $settings['from_name'] ); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_from_email"><?php esc_html_e( 'From email', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_from_email" type="email" name="wlsn_email_settings[from_email]" class="regular-text"
                                    value="<?php echo esc_attr( $settings['from_email'] ); ?>" placeholder="alerts@example.com">
                                <p class="description"><?php esc_html_e( 'Use an address approved by the selected mail service whenever possible.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_reply_to"><?php esc_html_e( 'Reply-to email', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_reply_to" type="email" name="wlsn_email_settings[reply_to]" class="regular-text"
                                    value="<?php echo esc_attr( $settings['reply_to'] ); ?>" placeholder="support@example.com">
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button( __( 'Save Email Settings', 'rixonapps-low-stock-alerts-for-woocommerce' ) ); ?>
            </form>

            <div class="wlsn-card wlsn-test-card">
                <h2><?php esc_html_e( 'Test Delivery', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                <p>
                    <?php esc_html_e( 'Save the alert recipients and any SMTP changes first, then send a separate test email to each configured recipient.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                </p>
                <p>
                    <button id="wlsn-send-test" type="button" class="button button-secondary">
                        📧 <?php esc_html_e( 'Send test email', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                    </button>
                    <span id="wlsn-test-status" class="wlsn-test-status" aria-live="polite"></span>
                </p>
            </div>
        <?php
    }

    /**
     * Render the dedicated outbound email / SMTP settings page.
     *
     * @return void
     */
    public static function render_email_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $settings     = WLSN_Email::get_settings();
        $is_custom    = 'smtp' === $settings['mode'];
        $is_ready     = WLSN_Email::is_custom_smtp_ready();
        $has_password = ! empty( $settings['smtp_password'] );
        ?>
        <div class="wrap wlsn-wrap">
            <h1>✉️ <?php esc_html_e( 'RixonApps Low Stock Alerts Email Settings', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h1>

            <nav class="nav-tab-wrapper">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=settings' ) ); ?>" class="nav-tab">
                    <?php esc_html_e( 'Notifier Settings', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=report' ) ); ?>" class="nav-tab">
                    <?php esc_html_e( 'Stock Report', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=wlsn-settings&tab=email' ) ); ?>" class="nav-tab nav-tab-active">
                    <?php esc_html_e( 'Email Delivery', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                </a>
            </nav>

            <?php settings_errors( 'wlsn_email_settings' ); ?>

            <form class="wlsn-email-settings-form" method="post" action="options.php">
                <?php settings_fields( 'wlsn_email_settings_group' ); ?>

                <div class="wlsn-card">
                    <h2><?php esc_html_e( 'Outbound Email Method', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                    <p class="description wlsn-intro">
                        <?php esc_html_e( 'Website Mail uses the current WordPress wp_mail() setup automatically. That includes any existing SMTP plugin or server mail service. Custom SMTP applies only to RixonApps Low Stock Alerts emails and never changes email delivery for WooCommerce or other plugins.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                    </p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Delivery method', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                            <td>
                                <label class="wlsn-radio-row">
                                    <input type="radio" name="wlsn_email_settings[mode]" value="site" <?php checked( $is_custom, false ); ?>>
                                    <strong><?php esc_html_e( 'Website Mail (recommended when the site already sends email)', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong>
                                </label>
                                <p class="description">
                                    <?php esc_html_e( 'Uses the site’s existing WordPress mail configuration automatically. No SMTP details are copied, detected, or changed by this plugin.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                                </p>
                                <label class="wlsn-radio-row">
                                    <input type="radio" name="wlsn_email_settings[mode]" value="smtp" <?php checked( $is_custom, true ); ?>>
                                    <strong><?php esc_html_e( 'Custom SMTP for RixonApps Low Stock Alerts only', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong>
                                </label>
                                <p class="description">
                                    <?php esc_html_e( 'Use this when you need a dedicated sender or the site does not already have a working mail service.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                                    <?php if ( $is_custom && ! $is_ready ) : ?>
                                        <span class="wlsn-inline-error"><?php esc_html_e( 'Custom SMTP is selected but is incomplete. Alerts will not send until a host and port are saved.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                                    <?php endif; ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="wlsn-card">
                    <h2><?php esc_html_e( 'Custom SMTP Server', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="wlsn_smtp_host"><?php esc_html_e( 'SMTP host', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_smtp_host" type="text" name="wlsn_email_settings[smtp_host]" class="regular-text"
                                    value="<?php echo esc_attr( $settings['smtp_host'] ); ?>" placeholder="smtp.example.com" autocomplete="off">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_smtp_port"><?php esc_html_e( 'SMTP port', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_smtp_port" type="number" name="wlsn_email_settings[smtp_port]" class="small-text" min="1" max="65535"
                                    value="<?php echo esc_attr( $settings['smtp_port'] ); ?>">
                                <p class="description"><?php esc_html_e( 'Most providers use 587 with TLS or 465 with SSL.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_smtp_encryption"><?php esc_html_e( 'Encryption', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <select id="wlsn_smtp_encryption" name="wlsn_email_settings[smtp_encryption]">
                                    <option value="tls" <?php selected( $settings['smtp_encryption'], 'tls' ); ?>><?php esc_html_e( 'TLS', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></option>
                                    <option value="ssl" <?php selected( $settings['smtp_encryption'], 'ssl' ); ?>><?php esc_html_e( 'SSL', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></option>
                                    <option value="none" <?php selected( $settings['smtp_encryption'], 'none' ); ?>><?php esc_html_e( 'None', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_smtp_username"><?php esc_html_e( 'SMTP username', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_smtp_username" type="text" name="wlsn_email_settings[smtp_username]" class="regular-text"
                                    value="<?php echo esc_attr( $settings['smtp_username'] ); ?>" autocomplete="username">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_smtp_password"><?php esc_html_e( 'SMTP password', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_smtp_password" type="password" name="wlsn_email_settings[smtp_password]" class="regular-text" value="" autocomplete="new-password">
                                <p class="description">
                                    <?php echo esc_html( $has_password ? __( 'A password is already saved securely. Leave this blank to keep it unchanged.', 'rixonapps-low-stock-alerts-for-woocommerce' ) : __( 'Stored encrypted in the WordPress options table using the site’s WordPress salt.', 'rixonapps-low-stock-alerts-for-woocommerce' ) ); ?>
                                </p>
                                <?php if ( $has_password ) : ?>
                                    <label>
                                        <input type="checkbox" name="wlsn_email_settings[clear_smtp_password]" value="yes">
                                        <?php esc_html_e( 'Remove the saved SMTP password', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                                    </label>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="wlsn-card">
                    <h2><?php esc_html_e( 'Sender Details', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="wlsn_from_name"><?php esc_html_e( 'From name', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_from_name" type="text" name="wlsn_email_settings[from_name]" class="regular-text"
                                    value="<?php echo esc_attr( $settings['from_name'] ); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_from_email"><?php esc_html_e( 'From email', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_from_email" type="email" name="wlsn_email_settings[from_email]" class="regular-text"
                                    value="<?php echo esc_attr( $settings['from_email'] ); ?>" placeholder="alerts@example.com">
                                <p class="description"><?php esc_html_e( 'Use an address approved by the selected mail service whenever possible.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="wlsn_reply_to"><?php esc_html_e( 'Reply-to email', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></label></th>
                            <td>
                                <input id="wlsn_reply_to" type="email" name="wlsn_email_settings[reply_to]" class="regular-text"
                                    value="<?php echo esc_attr( $settings['reply_to'] ); ?>" placeholder="support@example.com">
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button( __( 'Save Email Settings', 'rixonapps-low-stock-alerts-for-woocommerce' ) ); ?>
            </form>

            <div class="wlsn-card wlsn-test-card">
                <h2><?php esc_html_e( 'Test Delivery', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                <p>
                    <?php esc_html_e( 'Save the alert recipients and any SMTP changes first, then send a separate test email to each configured recipient.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                </p>
                <p>
                    <button id="wlsn-send-test" type="button" class="button button-secondary">
                        📧 <?php esc_html_e( 'Send test email', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                    </button>
                    <span id="wlsn-test-status" class="wlsn-test-status" aria-live="polite"></span>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Render the main notifier Settings tab.
     *
     * @param array<string, mixed> $settings Current notifier settings.
     * @return void
     */
    private static function render_settings_tab( $settings ) {
        ?>
        <form class="wlsn-notifier-settings-form" method="post" action="options.php">
            <?php settings_fields( 'wlsn_settings_group' ); ?>

            <div class="wlsn-card wlsn-card-thresholds">
                <h2><?php esc_html_e( 'Stock Thresholds', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e( 'Global low stock threshold', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                        <td>
                            <input type="number" name="wlsn_settings[global_threshold]"
                                value="<?php echo esc_attr( isset( $settings['global_threshold'] ) ? $settings['global_threshold'] : 5 ); ?>"
                                min="0" step="1" class="small-text">
                            <p class="description">
                                <?php esc_html_e( 'Alert fires when stock is ≤ this number. Critical alert fires at ≤ half this number. Override per product in the product edit screen.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                            </p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wlsn-card wlsn-card-notifications">
                <h2><?php esc_html_e( 'Email Notifications', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e( 'Recipients', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                        <td>
                            <input type="text" name="wlsn_settings[recipients]" class="large-text"
                                value="<?php echo esc_attr( isset( $settings['recipients'] ) ? $settings['recipients'] : '' ); ?>"
                                placeholder="admin@example.com, buyer@example.com">
                            <p class="description"><?php esc_html_e( 'Comma-separated list of email addresses.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Email subject', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                        <td>
                            <input type="text" name="wlsn_settings[email_subject]" class="large-text"
                                value="<?php echo esc_attr( isset( $settings['email_subject'] ) ? $settings['email_subject'] : '' ); ?>">
                            <p class="description"><?php esc_html_e( 'Use {site} for site name, {count} for number of products.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Instant alerts', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="wlsn_settings[notify_on_save]" value="yes"
                                    <?php checked( isset( $settings['notify_on_save'] ) ? $settings['notify_on_save'] : 'yes', 'yes' ); ?>>
                                <?php esc_html_e( 'Send an alert immediately when a product\'s stock drops into the alert zone', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Daily digest', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="wlsn_settings[daily_digest]" value="yes"
                                    <?php checked( isset( $settings['daily_digest'] ) ? $settings['daily_digest'] : 'yes', 'yes' ); ?>>
                                <?php esc_html_e( 'Send a daily summary of all low-stock products', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                            </label>
                            <br><br>
                            <label>
                                <?php esc_html_e( 'Digest send time:', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                                <input type="time" name="wlsn_settings[digest_time]"
                                    value="<?php echo esc_attr( isset( $settings['digest_time'] ) ? $settings['digest_time'] : '08:00' ); ?>">
                                <span class="description"><?php esc_html_e( '(Server time)', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                            </label>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wlsn-card wlsn-card-slack">
                <h2><?php esc_html_e( 'Slack / Webhook', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e( 'Slack Webhook URL', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                        <td>
                            <input type="url" name="wlsn_settings[slack_webhook_url]" class="large-text"
                                value="<?php echo esc_attr( isset( $settings['slack_webhook_url'] ) ? $settings['slack_webhook_url'] : '' ); ?>"
                                placeholder="https://hooks.slack.com/services/…">
                            <p class="description">
                                <?php esc_html_e( 'Optional. Paste your Slack Incoming Webhook URL to also receive alerts in Slack.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                                <a href="https://api.slack.com/messaging/webhooks" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How to create a Slack webhook →', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></a>
                            </p>
                        </td>
                    </tr>
                </table>
            </div>

            <?php submit_button(); ?>
        </form>

        <div class="wlsn-card wlsn-test-card">
            <h2><?php esc_html_e( 'Test & Tools', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
            <p>
                <button id="wlsn-send-test" type="button" class="button button-secondary">
                    📧 <?php esc_html_e( 'Send test email', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                </button>
                <span id="wlsn-test-status" class="wlsn-test-status" aria-live="polite"></span>
            </p>
            <p>
                <button id="wlsn-manual-digest" type="button" class="button button-secondary">
                    📋 <?php esc_html_e( 'Send digest now (real data)', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                </button>
                <span id="wlsn-digest-status" class="wlsn-test-status" aria-live="polite"></span>
            </p>
            <p class="description">
                <?php
                $next = wp_next_scheduled( 'wlsn_daily_digest' );
                if ( $next ) {
                    printf(
                        // translators: %s: Scheduled digest date and time.
                        esc_html__( 'Next scheduled digest: %s', 'rixonapps-low-stock-alerts-for-woocommerce' ),
                        esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next ), get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) )
                    );
                } else {
                    esc_html_e( 'Digest is not scheduled — try deactivating and reactivating the plugin.', 'rixonapps-low-stock-alerts-for-woocommerce' );
                }
                ?>
            </p>
        </div>

        <?php
    }

    /**
     * Render the OmniSupply AI operations-system promotion.
     *
     * @return void
     */
    private static function render_omnisupply_upgrade() {
        ?>
        <section class="wlsn-omni" aria-labelledby="wlsn-omni-title">
            <div class="wlsn-omni-glow wlsn-omni-glow-one" aria-hidden="true"></div>
            <div class="wlsn-omni-glow wlsn-omni-glow-two" aria-hidden="true"></div>
            <div class="wlsn-omni-header">
                <div class="wlsn-omni-brand">
                    <span class="wlsn-omni-mark" aria-hidden="true"><span class="dashicons dashicons-networking"></span></span>
                    <div>
                        <span class="wlsn-omni-label"><?php esc_html_e( 'The complete supplier operations upgrade', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                        <strong><?php esc_html_e( 'OmniSupply AI', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong>
                    </div>
                </div>
                <span class="wlsn-omni-badge"><?php esc_html_e( 'Built for WooCommerce', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
            </div>

            <div class="wlsn-omni-intro">
                <div>
                    <h2 id="wlsn-omni-title"><?php esc_html_e( 'Do more than spot low stock. Run the complete replenishment and supplier workflow.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2>
                    <p><?php esc_html_e( 'RixonApps Low Stock Alerts makes inventory risk visible. OmniSupply AI turns that warning into action — calculate what to order, route it to the right supplier, manage dropshipping fulfilment, receive supplier documents, and approve stock updates from one operational system.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                </div>
                <div class="wlsn-omni-proof">
                    <span><strong><?php esc_html_e( 'Detect', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><?php esc_html_e( 'what needs attention', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                    <span><strong><?php esc_html_e( 'Decide', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><?php esc_html_e( 'what and how much to order', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                    <span><strong><?php esc_html_e( 'Deliver', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><?php esc_html_e( 'supplier orders and fulfilment', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                </div>
            </div>

            <div class="wlsn-omni-feature-grid">
                <article>
                    <span class="dashicons dashicons-businessperson" aria-hidden="true"></span>
                    <h3><?php esc_html_e( 'Supplier directory', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h3>
                    <p><?php esc_html_e( 'Keep replenishment and dropshipping suppliers organised with the contact details and workflow type needed for each product.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                </article>
                <article>
                    <span class="dashicons dashicons-chart-line" aria-hidden="true"></span>
                    <h3><?php esc_html_e( 'Smarter reorder quantities', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h3>
                    <p><?php esc_html_e( 'Use stock on hand, recent sales velocity, supplier lead time, and safety stock to calculate a practical recommended order quantity.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                </article>
                <article>
                    <span class="dashicons dashicons-media-document" aria-hidden="true"></span>
                    <h3><?php esc_html_e( 'Purchase-order workflow', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h3>
                    <p><?php esc_html_e( 'Prepare supplier order emails, review the product and quantity, approve the message, send it, and retain the ordering history.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                </article>
                <article>
                    <span class="dashicons dashicons-update" aria-hidden="true"></span>
                    <h3><?php esc_html_e( 'Automatic replenishment', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h3>
                    <p><?php esc_html_e( 'Use the automatic workflow for configured supplier orders, with anti-repeat protection to prevent the same product being requested repeatedly.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                </article>
                <article>
                    <span class="dashicons dashicons-store" aria-hidden="true"></span>
                    <h3><?php esc_html_e( 'Dropshipping fulfilment', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h3>
                    <p><?php esc_html_e( 'Route paid-order delivery details to the assigned dropshipping supplier and keep supplier fulfilment activity visible.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                </article>
                <article>
                    <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                    <h3><?php esc_html_e( 'Customer-note review', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h3>
                    <p><?php esc_html_e( 'Pause unusual delivery instructions for review so an address change, gift recipient, or customer note is checked before supplier fulfilment.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                </article>
                <article>
                    <span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span>
                    <h3><?php esc_html_e( 'AI document intake', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h3>
                    <p><?php esc_html_e( 'Upload a supplier invoice or delivery docket and let AI prepare editable product and quantity matches instead of rebuilding the receipt manually.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                </article>
                <article>
                    <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                    <h3><?php esc_html_e( 'Goods received approval', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h3>
                    <p><?php esc_html_e( 'Review every received quantity, prevent duplicate supplier references, approve the complete receipt, and then increase WooCommerce stock.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p>
                </article>
            </div>

            <div class="wlsn-omni-workflow">
                <div><span>01</span><strong><?php esc_html_e( 'Find the risk', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Stock, velocity and supplier context', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div>
                <i aria-hidden="true"></i>
                <div><span>02</span><strong><?php esc_html_e( 'Prepare the order', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Recommended quantity and supplier message', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div>
                <i aria-hidden="true"></i>
                <div><span>03</span><strong><?php esc_html_e( 'Send or fulfil', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Restock requests and dropship delivery', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div>
                <i aria-hidden="true"></i>
                <div><span>04</span><strong><?php esc_html_e( 'Receive safely', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'AI-assisted review and approved stock update', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></small></div>
            </div>

            <div class="wlsn-omni-cta">
                <div>
                    <strong><?php esc_html_e( 'Turn inventory alerts into a working supply chain.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></strong>
                    <span><?php esc_html_e( 'Keep RixonApps Low Stock Alerts for early warnings. Add OmniSupply AI when you are ready to manage the action after the alert.', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
                </div>
                <a class="button button-primary button-hero" href="<?php echo esc_url( self::OMNISUPPLY_URL ); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e( 'Explore OmniSupply AI', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                    <span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span>
                </a>
            </div>
        </section>
        <?php
    }

    /**
     * Return a scalar Settings API input value after removing WordPress slashes.
     *
     * @param array<string, mixed> $input   Raw input array.
     * @param string               $key     Expected key.
     * @param mixed                $default Default value.
     * @return string
     */
    private static function get_input_value( array $input, $key, $default = '' ) {
        if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) ) {
            return is_scalar( $default ) ? (string) $default : '';
        }

        return (string) wp_unslash( $input[ $key ] );
    }

    /**
     * Render the existing stock report tab.
     *
     * @param array<int, array<string, mixed>> $items Low-stock items.
     * @return void
     */
    private static function render_report_tab( $items ) {
        $level_labels = [
            'out'      => [ 'label' => __( 'Out of Stock', 'rixonapps-low-stock-alerts-for-woocommerce' ), 'color' => '#dc3545' ],
            'critical' => [ 'label' => __( 'Critical', 'rixonapps-low-stock-alerts-for-woocommerce' ), 'color' => '#fd7e14' ],
            'warning'  => [ 'label' => __( 'Low Stock', 'rixonapps-low-stock-alerts-for-woocommerce' ), 'color' => '#e6a817' ],
        ];
        ?>
        <div class="wlsn-card wlsn-report-card">
            <div class="wlsn-section-heading wlsn-report-heading"><div><span class="wlsn-section-kicker"><?php esc_html_e( 'Live inventory exceptions', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span>
            <h2><?php esc_html_e( 'Current Stock Report', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></h2></div><span class="wlsn-report-total"><?php echo esc_html( is_array( $items ) ? count( $items ) : 0 ); ?> <?php esc_html_e( 'flagged', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></span></div>
            <?php if ( empty( $items ) ) : ?>
                <div class="wlsn-empty-state"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><p><?php esc_html_e( 'All products are sufficiently stocked. Nice work!', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></p></div>
            <?php else : ?>
                <p>
                    <?php
                    printf(
                        // translators: %d: Number of products that need attention.
                        esc_html__( '%d product(s) need attention.', 'rixonapps-low-stock-alerts-for-woocommerce' ),
                        absint( count( $items ) )
                    );
                    ?>
                </p>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Product', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                            <th style="width:80px;"><?php esc_html_e( 'SKU', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                            <th style="width:80px;text-align:center;"><?php esc_html_e( 'Stock', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                            <th style="width:90px;text-align:center;"><?php esc_html_e( 'Threshold', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                            <th style="width:120px;text-align:center;"><?php esc_html_e( 'Status', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                            <th style="width:80px;text-align:center;"><?php esc_html_e( 'Action', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $items as $item ) : ?>
                            <?php $lvl = isset( $level_labels[ $item['level'] ] ) ? $level_labels[ $item['level'] ] : $level_labels['warning']; ?>
                            <tr>
                                <td><strong><?php echo esc_html( $item['name'] ); ?></strong></td>
                                <td style="color:#888;"><?php echo esc_html( $item['sku'] ); ?></td>
                                <td style="text-align:center;font-weight:700;color:<?php echo esc_attr( $lvl['color'] ); ?>;">
                                    <?php echo esc_html( intval( $item['stock'] ) ); ?>
                                </td>
                                <td style="text-align:center;"><?php echo esc_html( intval( $item['threshold'] ) ); ?></td>
                                <td style="text-align:center;">
                                    <span class="wlsn-stock-status" style="--wlsn-status-color:<?php echo esc_attr( $lvl['color'] ); ?>;">
                                        <?php echo esc_html( $lvl['label'] ); ?>
                                    </span>
                                </td>
                                <td style="text-align:center;">
                                    <a href="<?php echo esc_url( $item['edit_url'] ); ?>" class="button button-small">
                                        <?php esc_html_e( 'Edit', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
}
