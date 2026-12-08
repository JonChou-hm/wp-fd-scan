<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class ParcelCue_PTS {
    private static $instance = null;
    private $option_name = 'parcelcue_pts_settings';

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Keep the stored status available when the optional Pro add-on is inactive.
        // Let earlier registrations, including existing Pro versions, take precedence.
        add_action( 'init', array( $this, 'register_delivered_order_status' ), 20 );
        add_filter( 'wc_order_statuses', array( $this, 'add_delivered_order_status' ), 20 );

        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'update_option_' . $this->option_name, array( $this, 'log_settings_updated' ), 10, 2 );
        add_action( 'add_option_' . $this->option_name, array( $this, 'log_settings_added' ), 10, 2 );
        add_action( 'admin_post_parcelcue_pts_clear_logs', array( $this, 'clear_recent_logs' ) );
        add_action( 'admin_init', array( $this, 'normalize_recent_logs' ) );
        add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

        add_action( 'add_meta_boxes', array( $this, 'add_order_meta_box' ) );
        add_action( 'woocommerce_process_shop_order_meta', array( $this, 'legacy_save_order_meta' ), 10, 2 );

        add_action( 'wp_ajax_parcelcue_pts_save_tracking', array( $this, 'ajax_save_tracking' ) );
        add_action( 'wp_ajax_parcelcue_pts_test_connection', array( $this, 'ajax_test_connection' ) );

        add_action( 'woocommerce_email_before_order_table', array( $this, 'add_tracking_to_completed_email' ), 10, 4 );

        add_filter( 'plugin_action_links_' . plugin_basename( PARCELCUE_PTS_FILE ), array( $this, 'plugin_action_links' ) );
    }

    public function plugin_action_links( $links ) {
        $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=parcelcue-tracking-for-woocommerce' ) ) . '">' . esc_html__( 'Settings', 'parcelcue-tracking-for-woocommerce' ) . '</a>';
        array_unshift( $links, $settings_link );
        return $links;
    }

    public function is_woocommerce_active() {
        return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_order' );
    }

    public function register_delivered_order_status() {
        if ( ! $this->is_woocommerce_active() || get_post_status_object( 'wc-delivered' ) ) {
            return;
        }

        register_post_status(
            'wc-delivered',
            array(
                'label'                     => _x( 'Delivered', 'Order status', 'parcelcue-tracking-for-woocommerce' ),
                'public'                    => true,
                'exclude_from_search'       => false,
                'show_in_admin_all_list'    => true,
                'show_in_admin_status_list' => true,
                /* translators: %s: order count. */
                'label_count'               => _n_noop( 'Delivered <span class="count">(%s)</span>', 'Delivered <span class="count">(%s)</span>', 'parcelcue-tracking-for-woocommerce' ),
            )
        );
    }

    public function add_delivered_order_status( $statuses ) {
        if ( ! is_array( $statuses ) || array_key_exists( 'wc-delivered', $statuses ) ) {
            return $statuses;
        }

        $label = _x( 'Delivered', 'Order status', 'parcelcue-tracking-for-woocommerce' );
        $result = array();
        foreach ( $statuses as $status => $name ) {
            $result[ $status ] = $name;
            if ( 'wc-completed' === $status ) {
                $result['wc-delivered'] = $label;
            }
        }
        if ( ! isset( $result['wc-delivered'] ) ) {
            $result['wc-delivered'] = $label;
        }
        return $result;
    }

    public function register_settings() {
        register_setting(
            'parcelcue_pts_settings_group',
            $this->option_name,
            array(
                'type'              => 'array',
                'sanitize_callback' => array( $this, 'sanitize_settings' ),
                'default'           => $this->default_settings(),
            )
        );
    }

    private function default_settings() {
        return array(
            'mode'                    => 'live',
            'sandbox_client_id'       => '',
            'sandbox_client_secret'   => '',
            'live_client_id'          => '',
            'live_client_secret'      => '',
            'default_carrier'         => 'OTHER',
            'mark_completed_default'  => 'yes',
            'include_tracking_email'  => 'yes',
            'auto_sync'               => 'yes',
            'debug_logs'              => 'yes',
        );
    }

    public function get_settings() {
        $saved = get_option( $this->option_name, array() );
        if ( ! is_array( $saved ) ) {
            $saved = array();
        }

        $settings = wp_parse_args( $saved, $this->default_settings() );

        // v1.0.0 used one shared Client ID / Secret. Migrate that pair to the currently selected mode.
        if ( ( empty( $settings['sandbox_client_id'] ) && empty( $settings['live_client_id'] ) ) && ! empty( $saved['client_id'] ) ) {
            $mode = ( isset( $settings['mode'] ) && 'live' === $settings['mode'] ) ? 'live' : 'sandbox';
            $settings[ $mode . '_client_id' ] = sanitize_text_field( $saved['client_id'] );
        }

        if ( ( empty( $settings['sandbox_client_secret'] ) && empty( $settings['live_client_secret'] ) ) && ! empty( $saved['client_secret'] ) ) {
            $mode = ( isset( $settings['mode'] ) && 'live' === $settings['mode'] ) ? 'live' : 'sandbox';
            $settings[ $mode . '_client_secret' ] = sanitize_text_field( $saved['client_secret'] );
        }

        // Keep legacy keys for add-on compatibility, but enforce the fixed workflow.
        foreach ( array( 'default_carrier', 'mark_completed_default', 'include_tracking_email', 'debug_logs' ) as $key ) {
            $settings[ $key ] = $this->default_settings()[ $key ];
        }

        return $settings;
    }

    public function sanitize_settings( $input ) {
        $existing = $this->get_settings();
        $input    = is_array( $input ) ? $input : array();

        $settings = $this->default_settings();
        $settings['mode'] = ( isset( $input['mode'] ) && 'live' === $input['mode'] ) ? 'live' : 'sandbox';

        $settings['sandbox_client_id'] = isset( $input['sandbox_client_id'] ) ? sanitize_text_field( wp_unslash( $input['sandbox_client_id'] ) ) : $existing['sandbox_client_id'];
        $settings['live_client_id']    = isset( $input['live_client_id'] ) ? sanitize_text_field( wp_unslash( $input['live_client_id'] ) ) : $existing['live_client_id'];

        foreach ( array( 'sandbox', 'live' ) as $mode ) {
            $key = $mode . '_client_secret';
            if ( isset( $input[ $key ] ) ) {
                $secret = sanitize_text_field( wp_unslash( $input[ $key ] ) );
                $settings[ $key ] = '' === $secret ? $existing[ $key ] : $secret;
            } else {
                $settings[ $key ] = $existing[ $key ];
            }
        }

        $settings['auto_sync'] = isset( $input['auto_sync'] ) ? 'yes' : 'no';

        return $settings;
    }

    public function add_settings_page() {
        add_submenu_page(
            'woocommerce',
            __( 'ParcelCue Tracking', 'parcelcue-tracking-for-woocommerce' ),
            __( 'ParcelCue Tracking', 'parcelcue-tracking-for-woocommerce' ),
            'manage_woocommerce',
            'parcelcue-tracking-for-woocommerce',
            array( $this, 'render_settings_page' )
        );
    }

    public function get_admin_tabs() {
        $tabs = array(
            'tracking_paypal' => __( 'Tracking & PayPal', 'parcelcue-tracking-for-woocommerce' ),
            'pro'             => __( 'Pro', 'parcelcue-tracking-for-woocommerce' ),
        );

        /**
         * Filters the ParcelCue admin tabs.
         *
         * Pro add-ons can use this filter to add their own tabs or replace the
         * default lightweight Pro preview tab.
         *
         * @param array $tabs Tab key => label pairs.
         */
        return apply_filters( 'parcelcue_tracking_admin_tabs', $tabs );
    }

    private function get_default_admin_tab( $tabs ) {
        $default = 'tracking_paypal';
        if ( ! isset( $tabs[ $default ] ) ) {
            $keys = array_keys( $tabs );
            $default = ! empty( $keys ) ? $keys[0] : 'tracking_paypal';
        }

        /**
         * Filters the default ParcelCue admin tab.
         *
         * @param string $default Default tab key.
         * @param array  $tabs    Available tab key => label pairs.
         */
        return apply_filters( 'parcelcue_tracking_default_admin_tab', $default, $tabs );
    }

    public function render_settings_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $tabs       = $this->get_admin_tabs();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The tab parameter only controls which settings section is displayed and does not change data.
        $active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $this->get_default_admin_tab( $tabs );

        if ( ! isset( $tabs[ $active_tab ] ) ) {
            $active_tab = $this->get_default_admin_tab( $tabs );
        }

        $settings = $this->get_settings();
        $active_mode          = ( 'sandbox' === $settings['mode'] ) ? 'sandbox' : 'live';
        $sandbox_secret_saved = ! empty( $settings['sandbox_client_secret'] );
        $live_secret_saved    = ! empty( $settings['live_client_secret'] );
        ?>
        <div class="wrap parcelcue-pts-settings-wrap">
            <h1><?php esc_html_e( 'ParcelCue Tracking', 'parcelcue-tracking-for-woocommerce' ); ?></h1>
            <p class="description">
                <?php esc_html_e( 'Add shipment tracking to your WooCommerce orders.', 'parcelcue-tracking-for-woocommerce' ); ?>
            </p>

            <?php if ( ! $this->is_woocommerce_active() ) : ?>
                <div class="notice notice-error"><p><?php esc_html_e( 'WooCommerce is required for this plugin.', 'parcelcue-tracking-for-woocommerce' ); ?></p></div>
            <?php endif; ?>

            <h2 class="nav-tab-wrapper parcelcue-pts-tabs">
                <?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
                    <a class="nav-tab <?php echo esc_attr( $tab_key === $active_tab ? 'nav-tab-active' : '' ); ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=parcelcue-tracking-for-woocommerce&tab=' . $tab_key ) ); ?>"><?php echo esc_html( $tab_label ); ?></a>
                <?php endforeach; ?>
            </h2>

            <?php if ( 'tracking_paypal' === $active_tab ) : ?>
                <div class="parcelcue-pts-card parcelcue-pts-quickstart">
                    <h2><?php esc_html_e( 'Add tracking to an order', 'parcelcue-tracking-for-woocommerce' ); ?></h2>
                    <p><?php esc_html_e( 'Open an order, enter the tracking number, choose a carrier, and save.', 'parcelcue-tracking-for-woocommerce' ); ?></p>
                    <?php if ( $this->is_woocommerce_active() ) : ?>
                        <?php
                        $uses_hpos = function_exists( 'wc_get_container' ) && class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
                        $orders_url = admin_url( $uses_hpos ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order' );
                        ?>
                        <p><a class="button button-primary" href="<?php echo esc_url( $orders_url ); ?>"><?php esc_html_e( 'Open Orders', 'parcelcue-tracking-for-woocommerce' ); ?></a></p>
                    <?php endif; ?>
                    <p class="description"><?php esc_html_e( 'You do not need PayPal to save tracking.', 'parcelcue-tracking-for-woocommerce' ); ?></p>
                </div>

                <?php if ( 'sandbox' === $active_mode ) : ?>
                    <div class="notice notice-warning inline parcelcue-pts-settings-mode"><p><?php esc_html_e( 'PayPal Sandbox is active. ParcelCue syncs to the test environment, not Live PayPal.', 'parcelcue-tracking-for-woocommerce' ); ?></p></div>
                <?php endif; ?>

                <form method="post" action="options.php" class="parcelcue-pts-settings-form" aria-label="<?php esc_attr_e( 'ParcelCue tracking settings', 'parcelcue-tracking-for-woocommerce' ); ?>">
                    <?php settings_fields( 'parcelcue_pts_settings_group' ); ?>

                    <details class="parcelcue-pts-section">
                        <summary>
                            <span class="parcelcue-pts-section-title"><?php esc_html_e( 'PayPal sync', 'parcelcue-tracking-for-woocommerce' ); ?></span>
                            <span class="parcelcue-pts-section-note"><?php esc_html_e( 'Optional. Send tracking to PayPal for PayPal-paid orders.', 'parcelcue-tracking-for-woocommerce' ); ?></span>
                        </summary>
                        <div class="parcelcue-pts-section-body">
                            <h3><?php esc_html_e( 'Live PayPal credentials', 'parcelcue-tracking-for-woocommerce' ); ?></h3>
                            <p class="description">
                                <?php esc_html_e( 'Use REST API credentials from the PayPal Business account that receives your store payments. You can use a different app from your checkout, but the PayPal account and environment must match.', 'parcelcue-tracking-for-woocommerce' ); ?>
                            </p>
                            <details class="parcelcue-pts-help-details">
                                <summary><?php esc_html_e( 'How to find PayPal REST API credentials', 'parcelcue-tracking-for-woocommerce' ); ?></summary>
                                <ol>
                                    <li><?php esc_html_e( 'Log in to the PayPal Developer Dashboard with the PayPal Business account that receives your store payments.', 'parcelcue-tracking-for-woocommerce' ); ?></li>
                                    <li><?php esc_html_e( 'Open Apps & Credentials.', 'parcelcue-tracking-for-woocommerce' ); ?></li>
                                    <li><?php esc_html_e( 'Choose Live for real orders or Sandbox for test orders.', 'parcelcue-tracking-for-woocommerce' ); ?></li>
                                    <li><?php esc_html_e( 'Create or open a REST API app, then copy the Client ID and Secret into ParcelCue.', 'parcelcue-tracking-for-woocommerce' ); ?></li>
                                </ol>
                                <p class="description">
                                    <?php esc_html_e( 'If you only have a personal PayPal account and cannot create Live REST API credentials, you can still save tracking in WooCommerce, but ParcelCue cannot sync tracking to PayPal.', 'parcelcue-tracking-for-woocommerce' ); ?>
                                </p>
                            </details>
                            <input type="hidden" name="<?php echo esc_attr( $this->option_name ); ?>[mode]" value="live">
                            <table class="form-table" role="presentation">
                                <tr>
                                    <th scope="row"><label for="parcelcue_pts_live_client_id"><?php esc_html_e( 'Live Client ID', 'parcelcue-tracking-for-woocommerce' ); ?></label></th>
                                    <td>
                                        <input id="parcelcue_pts_live_client_id" type="text" class="regular-text parcelcue-pts-client-id-field" name="<?php echo esc_attr( $this->option_name ); ?>[live_client_id]" value="<?php echo esc_attr( $settings['live_client_id'] ); ?>" autocomplete="off">
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="parcelcue_pts_live_client_secret"><?php esc_html_e( 'Live Client Secret', 'parcelcue-tracking-for-woocommerce' ); ?></label></th>
                                    <td>
                                        <input id="parcelcue_pts_live_client_secret" type="password" class="regular-text parcelcue-pts-client-secret-field" name="<?php echo esc_attr( $this->option_name ); ?>[live_client_secret]" value="" placeholder="<?php echo esc_attr( $live_secret_saved ? __( 'Saved. Leave blank to keep current secret.', 'parcelcue-tracking-for-woocommerce' ) : __( 'Not saved yet.', 'parcelcue-tracking-for-woocommerce' ) ); ?>" autocomplete="new-password">
                                        <p class="description"><?php esc_html_e( 'The secret is stored on this WordPress site and remains hidden after saving.', 'parcelcue-tracking-for-woocommerce' ); ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php esc_html_e( 'Connection test', 'parcelcue-tracking-for-woocommerce' ); ?></th>
                                    <td>
                                        <button type="button" class="button parcelcue-pts-test-connection" data-mode="live" data-client-id="#parcelcue_pts_live_client_id" data-client-secret="#parcelcue_pts_live_client_secret"><?php esc_html_e( 'Test Live Connection', 'parcelcue-tracking-for-woocommerce' ); ?></button>
                                        <span class="parcelcue-pts-test-result parcelcue-pts-inline-result" data-mode="live"></span>
                                        <p class="description"><?php esc_html_e( 'This verifies your Live PayPal API credentials. Use Live credentials from the PayPal Business account that receives your real WooCommerce payments.', 'parcelcue-tracking-for-woocommerce' ); ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php esc_html_e( 'PayPal sync', 'parcelcue-tracking-for-woocommerce' ); ?></th>
                                    <td>
                                        <label><input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[auto_sync]" value="yes" <?php checked( $settings['auto_sync'], 'yes' ); ?>> <?php esc_html_e( 'Automatically sync tracking to PayPal when tracking is saved', 'parcelcue-tracking-for-woocommerce' ); ?></label>
                                    </td>
                                </tr>
                            </table>

                            <div class="parcelcue-pts-sandbox-card">
                                <h3><?php esc_html_e( 'Testing / Sandbox', 'parcelcue-tracking-for-woocommerce' ); ?></h3>
                                <p class="description">
                                    <?php esc_html_e( 'Only use Sandbox/Test mode if your WooCommerce PayPal checkout is also running in PayPal Sandbox/Test mode. Sandbox credentials must come from the matching sandbox business account.', 'parcelcue-tracking-for-woocommerce' ); ?>
                                </p>
                                <p>
                                    <label>
                                        <input type="checkbox" id="parcelcue_pts_enable_sandbox" name="<?php echo esc_attr( $this->option_name ); ?>[mode]" value="sandbox" <?php checked( $active_mode, 'sandbox' ); ?>>
                                        <strong><?php esc_html_e( 'Enable Sandbox/Test mode', 'parcelcue-tracking-for-woocommerce' ); ?></strong>
                                    </label>
                                </p>
                                <div class="parcelcue-pts-sandbox-fields" <?php echo ( 'sandbox' === $active_mode ) ? '' : 'style="display:none;"'; ?>>
                                    <div class="notice notice-warning inline parcelcue-pts-mode-warning"><p>
                                        <?php esc_html_e( 'When Sandbox/Test mode is enabled, tracking is sent to PayPal Sandbox, not Live PayPal. Test orders must be paid through PayPal Sandbox.', 'parcelcue-tracking-for-woocommerce' ); ?>
                                    </p></div>
                                    <table class="form-table" role="presentation">
                                        <tr>
                                            <th scope="row"><label for="parcelcue_pts_sandbox_client_id"><?php esc_html_e( 'Sandbox Client ID', 'parcelcue-tracking-for-woocommerce' ); ?></label></th>
                                            <td>
                                                <input id="parcelcue_pts_sandbox_client_id" type="text" class="regular-text parcelcue-pts-client-id-field" name="<?php echo esc_attr( $this->option_name ); ?>[sandbox_client_id]" value="<?php echo esc_attr( $settings['sandbox_client_id'] ); ?>" autocomplete="off">
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label for="parcelcue_pts_sandbox_client_secret"><?php esc_html_e( 'Sandbox Client Secret', 'parcelcue-tracking-for-woocommerce' ); ?></label></th>
                                            <td>
                                                <input id="parcelcue_pts_sandbox_client_secret" type="password" class="regular-text parcelcue-pts-client-secret-field" name="<?php echo esc_attr( $this->option_name ); ?>[sandbox_client_secret]" value="" placeholder="<?php echo esc_attr( $sandbox_secret_saved ? __( 'Saved. Leave blank to keep current secret.', 'parcelcue-tracking-for-woocommerce' ) : __( 'Not saved yet.', 'parcelcue-tracking-for-woocommerce' ) ); ?>" autocomplete="new-password">
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php esc_html_e( 'Sandbox connection test', 'parcelcue-tracking-for-woocommerce' ); ?></th>
                                            <td>
                                                <button type="button" class="button parcelcue-pts-test-connection" data-mode="sandbox" data-client-id="#parcelcue_pts_sandbox_client_id" data-client-secret="#parcelcue_pts_sandbox_client_secret"><?php esc_html_e( 'Test Sandbox Connection', 'parcelcue-tracking-for-woocommerce' ); ?></button>
                                                <span class="parcelcue-pts-test-result parcelcue-pts-inline-result" data-mode="sandbox"></span>
                                            </td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                            <?php submit_button(); ?>
                        </div>
                    </details>
                </form>
                <details class="parcelcue-pts-section">
                    <summary>
                        <span class="parcelcue-pts-section-title"><?php esc_html_e( 'Troubleshooting', 'parcelcue-tracking-for-woocommerce' ); ?></span>
                        <span class="parcelcue-pts-section-note"><?php esc_html_e( 'Recent plugin activity and diagnostic logs.', 'parcelcue-tracking-for-woocommerce' ); ?></span>
                    </summary>
                    <div class="parcelcue-pts-section-body">
                        <?php $this->render_recent_logs(); ?>
                    </div>
                </details>
            <?php elseif ( 'pro' === $active_tab ) : ?>
                <?php $this->render_pro_preview_card(); ?>
            <?php else : ?>
                <?php do_action( 'parcelcue_tracking_render_admin_tab_' . $active_tab ); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    private function render_pro_preview_card() {
        ?>
        <div class="parcelcue-pts-card parcelcue-pts-pro-preview">
            <div class="parcelcue-pts-pro-badge">
                <?php esc_html_e( 'Optional add-on', 'parcelcue-tracking-for-woocommerce' ); ?>
            </div>

            <h2><?php esc_html_e( 'ParcelCue Tracking Pro', 'parcelcue-tracking-for-woocommerce' ); ?></h2>

            <p>
                <?php esc_html_e( 'Pro monitors your shipments after they leave the store. It can mark orders as Delivered and send a custom follow-up email.', 'parcelcue-tracking-for-woocommerce' ); ?>
            </p>

            <p class="parcelcue-pts-pro-note">
                <?php esc_html_e( 'You do not need Pro to add tracking to orders, include it in WooCommerce completed-order emails, or sync tracking to PayPal.', 'parcelcue-tracking-for-woocommerce' ); ?>
            </p>

            <p>
                <?php esc_html_e( 'Try Pro free on one store with 5 shipment credits. Your 30 days start when you activate Pro. No card required. Create a free StoreOpsWP account or sign in, then select Claim Free Trial.', 'parcelcue-tracking-for-woocommerce' ); ?>
            </p>

            <p>
                <a href="<?php echo esc_url( 'https://storeopswp.com/my-account/parcelcue-pro/' ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary">
                    <?php esc_html_e( 'Start Free Trial', 'parcelcue-tracking-for-woocommerce' ); ?>
                </a>
            </p>
        </div>
        <?php
    }

    public function enqueue_admin_assets( $hook ) {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $is_order_screen = false;

        if ( $screen ) {
            $order_screens = array( 'shop_order', 'woocommerce_page_wc-orders' );
            $is_order_screen = in_array( $screen->id, $order_screens, true );
        }

        $is_settings = ( 'woocommerce_page_parcelcue-tracking-for-woocommerce' === $hook );

        if ( ! $is_order_screen && ! $is_settings ) {
            return;
        }

        wp_enqueue_style( 'parcelcue-pts-admin', PARCELCUE_PTS_URL . 'assets/admin.css', array(), PARCELCUE_PTS_VERSION );
        wp_enqueue_script( 'parcelcue-pts-admin', PARCELCUE_PTS_URL . 'assets/admin.js', array( 'jquery' ), PARCELCUE_PTS_VERSION, true );
        wp_localize_script(
            'parcelcue-pts-admin',
            'ParcelCuePTS',
            array(
                'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
                'nonce'          => wp_create_nonce( 'parcelcue_pts_nonce' ),
                'savingText'     => __( 'Saving...', 'parcelcue-tracking-for-woocommerce' ),
                'testingText'    => __( 'Testing...', 'parcelcue-tracking-for-woocommerce' ),
                'syncButtonText'      => __( 'Save Tracking & Sync to PayPal', 'parcelcue-tracking-for-woocommerce' ),
                'saveButtonText'      => __( 'Save Tracking', 'parcelcue-tracking-for-woocommerce' ),
                'errorText'           => __( 'Something went wrong. Please try again.', 'parcelcue-tracking-for-woocommerce' ),
            )
        );
    }

    public function add_order_meta_box() {
        if ( ! $this->is_woocommerce_active() ) {
            return;
        }

        add_meta_box(
            'parcelcue_pts_order_tracking',
            __( 'ParcelCue Shipment Tracking', 'parcelcue-tracking-for-woocommerce' ),
            array( $this, 'render_order_meta_box' ),
            'shop_order',
            'side',
            'high'
        );

        if ( function_exists( 'wc_get_page_screen_id' ) ) {
            add_meta_box(
                'parcelcue_pts_order_tracking',
                __( 'ParcelCue Shipment Tracking', 'parcelcue-tracking-for-woocommerce' ),
                array( $this, 'render_order_meta_box' ),
                wc_get_page_screen_id( 'shop-order' ),
                'side',
                'high'
            );
        }
    }

    public function render_order_meta_box( $post_or_order ) {
        $order = $this->get_order_from_screen_object( $post_or_order );
        if ( ! $order ) {
            echo '<p>' . esc_html__( 'Order not found.', 'parcelcue-tracking-for-woocommerce' ) . '</p>';
            return;
        }

        $settings    = $this->get_settings();
        $order_id    = $order->get_id();
        $carriers    = $this->get_carriers();
        $tracking    = $order->get_meta( '_parcelcue_pts_tracking_number', true );
        $carrier     = $order->get_meta( '_parcelcue_pts_carrier', true );
        $carrier     = $carrier ? $carrier : $settings['default_carrier'];
        $carrier_oth = $order->get_meta( '_parcelcue_pts_carrier_other', true );
        $shipped     = $order->get_meta( '_parcelcue_pts_shipped_date', true );
        $shipped     = $shipped ? $shipped : gmdate( 'Y-m-d' );
        $manual_order_id   = $order->get_meta( '_parcelcue_pts_manual_paypal_order_id', true );
        $manual_capture_id = $order->get_meta( '_parcelcue_pts_manual_paypal_capture_id', true );
        $manual_legacy_id  = $order->get_meta( '_parcelcue_pts_manual_paypal_id', true );
        $detected          = $this->detect_paypal_payment( $order, $manual_order_id, $manual_capture_id, $manual_legacy_id );

        wp_nonce_field( 'parcelcue_pts_order_action', 'parcelcue_pts_order_nonce' );
        ?>
        <div class="parcelcue-pts-box" data-order-id="<?php echo esc_attr( $order_id ); ?>">
            <?php if ( ! empty( $detected['is_paypal'] ) && 'sandbox' === $settings['mode'] ) : ?>
                <div class="parcelcue-pts-mode-notice parcelcue-pts-mode-sandbox">
                    <?php esc_html_e( 'Sandbox/Test mode is enabled. Tracking will be sent to PayPal Sandbox, not Live PayPal.', 'parcelcue-tracking-for-woocommerce' ); ?>
                </div>
            <?php endif; ?>

            <p class="parcelcue-pts-field">
                <label for="parcelcue_pts_tracking_number"><strong><?php esc_html_e( 'Tracking number', 'parcelcue-tracking-for-woocommerce' ); ?></strong></label>
                <input type="text" id="parcelcue_pts_tracking_number" class="widefat" value="<?php echo esc_attr( $tracking ); ?>" autocomplete="off">
            </p>

            <p class="parcelcue-pts-field">
                <label for="parcelcue_pts_carrier"><strong><?php esc_html_e( 'Carrier', 'parcelcue-tracking-for-woocommerce' ); ?></strong></label>
                <select id="parcelcue_pts_carrier" class="widefat">
                    <?php foreach ( $carriers as $code => $label ) : ?>
                        <option value="<?php echo esc_attr( $code ); ?>" <?php selected( $carrier, $code ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>

            <p class="parcelcue-pts-field parcelcue-pts-other-carrier-field">
                <label for="parcelcue_pts_carrier_other"><strong><?php esc_html_e( 'Carrier name', 'parcelcue-tracking-for-woocommerce' ); ?></strong></label>
                <input type="text" id="parcelcue_pts_carrier_other" class="widefat" value="<?php echo esc_attr( $carrier_oth ); ?>" placeholder="<?php esc_attr_e( 'e.g. Amazon Logistics', 'parcelcue-tracking-for-woocommerce' ); ?>">
            </p>

            <p class="parcelcue-pts-field">
                <label for="parcelcue_pts_shipped_date"><strong><?php esc_html_e( 'Shipped date', 'parcelcue-tracking-for-woocommerce' ); ?></strong></label>
                <input type="date" id="parcelcue_pts_shipped_date" class="widefat" value="<?php echo esc_attr( $shipped ); ?>">
            </p>

            <?php
            /**
             * Fires after the free ParcelCue order tracking fields are rendered.
             *
             * Optional add-ons can use this hook to add provider-specific fields
             * without replacing the free plugin's order tracking box.
             *
             * @param WC_Order $order Current WooCommerce order.
             */
            do_action( 'parcelcue_tracking_after_order_tracking_fields', $order );
            ?>

            <?php if ( $this->can_complete_order( $order ) ) : ?>
                <p class="description parcelcue-pts-completion-note">
                    <?php esc_html_e( 'Saving marks this order as Completed and can send the customer email.', 'parcelcue-tracking-for-woocommerce' ); ?>
                </p>
            <?php endif; ?>

            <?php
            $button_text = 'yes' === $settings['auto_sync'] && ! empty( $detected['is_paypal'] )
                ? __( 'Save Tracking & Sync to PayPal', 'parcelcue-tracking-for-woocommerce' )
                : __( 'Save Tracking', 'parcelcue-tracking-for-woocommerce' );
            ?>
            <button type="button" class="button button-primary parcelcue-pts-save-button" data-default-text="<?php echo esc_attr( $button_text ); ?>"><?php echo esc_html( $button_text ); ?></button>
            <?php if ( 'yes' === $settings['auto_sync'] && ! empty( $detected['is_paypal'] ) ) : ?>
                <p class="description parcelcue-pts-paypal-sync-note"><?php esc_html_e( 'ParcelCue will update PayPal when the tracking number or carrier changes.', 'parcelcue-tracking-for-woocommerce' ); ?></p>
            <?php endif; ?>

            <div class="parcelcue-pts-status-wrap<?php echo empty( $detected['is_paypal'] ) ? ' parcelcue-pts-status-wrap-basic' : ''; ?>">
                <?php if ( ! empty( $detected['is_paypal'] ) ) : ?>
                    <strong><?php esc_html_e( 'PayPal sync:', 'parcelcue-tracking-for-woocommerce' ); ?></strong>
                <?php endif; ?>
                <div class="parcelcue-pts-sync-status" role="status"><?php
                    if ( ! empty( $detected['is_paypal'] ) || $order->get_meta( '_parcelcue_pts_last_sync_status', true ) ) {
                        echo wp_kses_post( $this->format_sync_status( $order ) );
                    }
                ?></div>
            </div>

            <?php if ( ! empty( $detected['is_paypal'] ) && 'yes' === $settings['auto_sync'] ) : ?>
                <?php $needs_recovery = empty( $detected['paypal_id'] ) || 'failed' === $order->get_meta( '_parcelcue_pts_last_sync_status', true ); ?>
                <details class="parcelcue-pts-paypal-recovery"<?php echo $needs_recovery ? ' open' : ' hidden'; ?>>
                    <summary><?php esc_html_e( 'PayPal sync recovery', 'parcelcue-tracking-for-woocommerce' ); ?></summary>
                    <div class="parcelcue-pts-advanced">
                        <p class="parcelcue-pts-field">
                            <label for="parcelcue_pts_manual_paypal_order_id"><strong><?php esc_html_e( 'PayPal Order ID', 'parcelcue-tracking-for-woocommerce' ); ?></strong></label>
                            <input type="text" id="parcelcue_pts_manual_paypal_order_id" class="widefat" value="<?php echo esc_attr( $manual_order_id ? $manual_order_id : $manual_legacy_id ); ?>" autocomplete="off">
                            <span class="description"><?php esc_html_e( 'Optional. Use only if PayPal sync cannot find the order automatically.', 'parcelcue-tracking-for-woocommerce' ); ?></span>
                        </p>
                        <p class="parcelcue-pts-field">
                            <label for="parcelcue_pts_manual_paypal_capture_id"><strong><?php esc_html_e( 'PayPal Capture ID', 'parcelcue-tracking-for-woocommerce' ); ?></strong></label>
                            <input type="text" id="parcelcue_pts_manual_paypal_capture_id" class="widefat" value="<?php echo esc_attr( $manual_capture_id ); ?>" autocomplete="off">
                            <span class="description"><?php esc_html_e( 'Optional. Usually detected automatically after the PayPal order is found.', 'parcelcue-tracking-for-woocommerce' ); ?></span>
                        </p>
                        <p class="parcelcue-pts-detected-summary">
                            <?php echo esc_html( $detected['summary'] ); ?>
                        </p>
                    </div>
                </details>
            <?php endif; ?>

            <?php
            /**
             * Fires near the end of the ParcelCue order tracking meta box.
             *
             * Optional add-ons can use this hook to render read-only status
             * summaries or troubleshooting details below the free workflow.
             *
             * @param WC_Order $order Current WooCommerce order.
             */
            do_action( 'parcelcue_tracking_order_meta_box_end', $order );
            ?>
        </div>
        <?php
    }

    public function add_tracking_to_completed_email( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
        if ( $sent_to_admin || ! is_a( $order, 'WC_Order' ) ) {
            return;
        }

        if ( is_object( $email ) && isset( $email->id ) && 'customer_completed_order' !== $email->id ) {
            return;
        }

        $settings = $this->get_settings();
        if ( 'yes' !== $settings['include_tracking_email'] ) {
            return;
        }

        $tracking_number = trim( (string) $order->get_meta( '_parcelcue_pts_tracking_number', true ) );
        if ( '' === $tracking_number ) {
            if ( is_object( $email ) && isset( $email->id ) && 'customer_completed_order' === $email->id ) {
                $this->add_log_entry( $order->get_id(), 'skipped', __( 'Completed-order email tracking omitted: no saved tracking.', 'parcelcue-tracking-for-woocommerce' ) );
            }
            return;
        }
        if ( is_object( $email ) && isset( $email->id ) && 'customer_completed_order' === $email->id ) {
            $this->add_log_entry( $order->get_id(), 'info', __( 'Tracking details rendered in completed-order email.', 'parcelcue-tracking-for-woocommerce' ) );
        }

        $carrier      = $this->get_tracking_carrier_label( $order );
        $shipped_date = trim( (string) $order->get_meta( '_parcelcue_pts_shipped_date', true ) );
        $date_label   = '';

        if ( '' !== $shipped_date ) {
            $timestamp = strtotime( $shipped_date );
            if ( $timestamp ) {
                $date_label = date_i18n( wc_date_format(), $timestamp );
            } else {
                $date_label = $shipped_date;
            }
        }

        if ( $plain_text ) {
            echo "\n" . esc_html__( 'Shipment tracking', 'parcelcue-tracking-for-woocommerce' ) . "\n";
            if ( '' !== $carrier ) {
                echo esc_html__( 'Carrier:', 'parcelcue-tracking-for-woocommerce' ) . ' ' . esc_html( $carrier ) . "\n";
            }
            echo esc_html__( 'Tracking number:', 'parcelcue-tracking-for-woocommerce' ) . ' ' . esc_html( $tracking_number ) . "\n";
            if ( '' !== $date_label ) {
                echo esc_html__( 'Shipped date:', 'parcelcue-tracking-for-woocommerce' ) . ' ' . esc_html( $date_label ) . "\n";
            }
            echo "\n";
            return;
        }
        ?>
        <div class="parcelcue-pts-email-tracking" style="margin: 0 0 24px; padding: 16px; border: 1px solid #e5e7eb; border-radius: 6px; background: #f9fafb;">
            <h2 style="margin: 0 0 12px;"><?php esc_html_e( 'Shipment tracking', 'parcelcue-tracking-for-woocommerce' ); ?></h2>
            <table cellspacing="0" cellpadding="6" style="width: 100%; border-collapse: collapse; margin: 0;" border="0">
                <?php if ( '' !== $carrier ) : ?>
                    <tr>
                        <th scope="row" style="text-align: left; width: 35%; padding: 6px 0; color: #111827;"><?php esc_html_e( 'Carrier', 'parcelcue-tracking-for-woocommerce' ); ?></th>
                        <td style="text-align: left; padding: 6px 0;"><?php echo esc_html( $carrier ); ?></td>
                    </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row" style="text-align: left; width: 35%; padding: 6px 0; color: #111827;"><?php esc_html_e( 'Tracking number', 'parcelcue-tracking-for-woocommerce' ); ?></th>
                    <td style="text-align: left; padding: 6px 0;"><?php echo esc_html( $tracking_number ); ?></td>
                </tr>
                <?php if ( '' !== $date_label ) : ?>
                    <tr>
                        <th scope="row" style="text-align: left; width: 35%; padding: 6px 0; color: #111827;"><?php esc_html_e( 'Shipped date', 'parcelcue-tracking-for-woocommerce' ); ?></th>
                        <td style="text-align: left; padding: 6px 0;"><?php echo esc_html( $date_label ); ?></td>
                    </tr>
                <?php endif; ?>
            </table>
        </div>
        <?php
    }

    private function get_tracking_carrier_label( $order ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            return '';
        }

        $carrier       = trim( (string) $order->get_meta( '_parcelcue_pts_carrier', true ) );
        $carrier_other = trim( (string) $order->get_meta( '_parcelcue_pts_carrier_other', true ) );

        if ( 'OTHER' === $carrier && '' !== $carrier_other ) {
            return $carrier_other;
        }

        $carriers = $this->get_carriers();
        if ( '' !== $carrier && isset( $carriers[ $carrier ] ) ) {
            return $carriers[ $carrier ];
        }

        if ( '' !== $carrier_other ) {
            return $carrier_other;
        }

        return $carrier;
    }

    private function get_order_from_screen_object( $post_or_order ) {
        if ( is_a( $post_or_order, 'WC_Order' ) ) {
            return $post_or_order;
        }

        if ( is_object( $post_or_order ) && isset( $post_or_order->ID ) ) {
            return wc_get_order( $post_or_order->ID );
        }

        if ( is_numeric( $post_or_order ) ) {
            return wc_get_order( absint( $post_or_order ) );
        }

        if ( isset( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return wc_get_order( absint( $_GET['id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        return false;
    }

    public function legacy_save_order_meta( $order_id, $post ) {
        // AJAX is the main save path. This fallback keeps saved values if an admin updates the order normally.
        if ( ! isset( $_POST['parcelcue_pts_order_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['parcelcue_pts_order_nonce'] ) ), 'parcelcue_pts_order_action' ) ) {
            return;
        }
    }

    private function can_complete_order( $order ) {
        return $order->has_status( 'processing' ) && $order->is_paid();
    }

    public function ajax_save_tracking() {
        check_ajax_referer( 'parcelcue_pts_nonce', 'nonce' );

        if ( ! current_user_can( 'edit_shop_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to edit orders.', 'parcelcue-tracking-for-woocommerce' ) ), 403 );
        }

        if ( ! $this->is_woocommerce_active() ) {
            wp_send_json_error( array( 'message' => __( 'WooCommerce is required.', 'parcelcue-tracking-for-woocommerce' ) ), 400 );
        }

        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        $order    = wc_get_order( $order_id );

        if ( ! $order ) {
            wp_send_json_error( array( 'message' => __( 'Order not found.', 'parcelcue-tracking-for-woocommerce' ) ), 404 );
        }

        if ( ! current_user_can( 'edit_shop_order', $order_id ) && ! current_user_can( 'edit_post', $order_id ) ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to edit this order.', 'parcelcue-tracking-for-woocommerce' ) ), 403 );
        }

        $tracking_number = isset( $_POST['tracking_number'] ) ? sanitize_text_field( wp_unslash( $_POST['tracking_number'] ) ) : '';
        $carrier         = isset( $_POST['carrier'] ) ? sanitize_text_field( wp_unslash( $_POST['carrier'] ) ) : 'OTHER';
        $carrier_other   = isset( $_POST['carrier_other'] ) ? sanitize_text_field( wp_unslash( $_POST['carrier_other'] ) ) : '';
        $shipped_date    = isset( $_POST['shipped_date'] ) ? sanitize_text_field( wp_unslash( $_POST['shipped_date'] ) ) : gmdate( 'Y-m-d' );
        $manual_order_id   = isset( $_POST['manual_paypal_order_id'] ) ? sanitize_text_field( wp_unslash( $_POST['manual_paypal_order_id'] ) ) : (string) $order->get_meta( '_parcelcue_pts_manual_paypal_order_id', true );
        $manual_capture_id = isset( $_POST['manual_paypal_capture_id'] ) ? sanitize_text_field( wp_unslash( $_POST['manual_paypal_capture_id'] ) ) : (string) $order->get_meta( '_parcelcue_pts_manual_paypal_capture_id', true );
        $manual_legacy_id  = isset( $_POST['manual_paypal_id'] ) ? sanitize_text_field( wp_unslash( $_POST['manual_paypal_id'] ) ) : (string) $order->get_meta( '_parcelcue_pts_manual_paypal_id', true ); // Backward compatibility.

        if ( '' === $tracking_number ) {
            $this->add_log_entry( $order_id, 'failed', __( 'Tracking save rejected: tracking number missing.', 'parcelcue-tracking-for-woocommerce' ) );
            wp_send_json_error( array( 'message' => __( 'Please enter a tracking number.', 'parcelcue-tracking-for-woocommerce' ) ), 400 );
        }

        $carriers = $this->get_carriers();
        if ( ! array_key_exists( $carrier, $carriers ) ) {
            $carrier = 'OTHER';
            $this->add_log_entry( $order_id, 'info', __( 'Unknown carrier code; Other carrier used.', 'parcelcue-tracking-for-woocommerce' ) );
        }

        if ( 'OTHER' === $carrier && '' === $carrier_other ) {
            $this->add_log_entry( $order_id, 'failed', __( 'Tracking save rejected: carrier name missing.', 'parcelcue-tracking-for-woocommerce' ) );
            wp_send_json_error( array( 'message' => __( 'Please enter the carrier name when using Other carrier.', 'parcelcue-tracking-for-woocommerce' ) ), 400 );
        }

        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $shipped_date ) ) {
            $shipped_date = gmdate( 'Y-m-d' );
            $this->add_log_entry( $order_id, 'info', __( 'Invalid shipped date format; current date used.', 'parcelcue-tracking-for-woocommerce' ) );
        }

        $settings = $this->get_settings();
        $sync_message = '';
        $sync_success = false;
        $sync_status  = '';
        $previous_tracking = (string) $order->get_meta( '_parcelcue_pts_tracking_number', true );
        $previous_carrier  = (string) $order->get_meta( '_parcelcue_pts_carrier', true );
        $previous_other    = (string) $order->get_meta( '_parcelcue_pts_carrier_other', true );
        $previous_date     = (string) $order->get_meta( '_parcelcue_pts_shipped_date', true );

        $tracking_data = array(
            'tracking_number' => $tracking_number,
            'carrier'         => $carrier,
            'carrier_other'   => $carrier_other,
            'shipped_date'    => $shipped_date,
        );

        if ( 'yes' === $settings['auto_sync'] ) {
            $result       = $this->sync_order_to_paypal( $order, $tracking_data, $manual_order_id, $manual_capture_id, $manual_legacy_id );
            $sync_success = ! empty( $result['success'] );
            $sync_status  = isset( $result['status'] ) ? $result['status'] : '';
            $sync_message = isset( $result['message'] ) ? $result['message'] : '';

            if ( ! $sync_success ) {
                wp_send_json_error(
                    array(
                        'message' => $sync_message ? $sync_message : __( 'PayPal sync failed. Tracking was not saved.', 'parcelcue-tracking-for-woocommerce' ),
                        'status'  => $this->format_sync_status( wc_get_order( $order_id ) ),
                        'paypal_recovery' => true,
                    ),
                    400
                );
            }
        }

        $order = wc_get_order( $order_id );
        $order->update_meta_data( '_parcelcue_pts_tracking_number', $tracking_number );
        $order->update_meta_data( '_parcelcue_pts_carrier', $carrier );
        $order->update_meta_data( '_parcelcue_pts_carrier_other', $carrier_other );
        $order->update_meta_data( '_parcelcue_pts_shipped_date', $shipped_date );
        $order->update_meta_data( '_parcelcue_pts_manual_paypal_order_id', $manual_order_id ? $manual_order_id : $manual_legacy_id );
        $order->update_meta_data( '_parcelcue_pts_manual_paypal_capture_id', $manual_capture_id );

        if ( 'yes' !== $settings['auto_sync'] ) {
            $detected = $this->detect_paypal_payment( $order, $manual_order_id, $manual_capture_id, $manual_legacy_id );
            $sync_status = empty( $detected['is_paypal'] ) ? 'not_needed' : 'skipped';
            $order->update_meta_data( '_parcelcue_pts_last_sync_status', $sync_status );
            $order->update_meta_data( '_parcelcue_pts_last_sync_time', current_time( 'mysql' ) );
            if ( 'not_needed' === $sync_status ) {
                $sync_message = __( 'PayPal sync not required.', 'parcelcue-tracking-for-woocommerce' );
                $order->update_meta_data( '_parcelcue_pts_last_sync_message', __( 'Tracking saved. PayPal sync not required.', 'parcelcue-tracking-for-woocommerce' ) );
            } else {
                $sync_message = __( 'PayPal auto-sync is disabled in settings.', 'parcelcue-tracking-for-woocommerce' );
                $order->update_meta_data( '_parcelcue_pts_last_sync_message', __( 'Tracking saved. PayPal auto-sync is disabled.', 'parcelcue-tracking-for-woocommerce' ) );
            }
        } elseif ( 'not_needed' === $sync_status ) {
            $order->update_meta_data( '_parcelcue_pts_last_sync_message', __( 'Tracking saved. PayPal sync not required.', 'parcelcue-tracking-for-woocommerce' ) );
        }

        $order->save();

        if ( '' === $previous_tracking ) {
            $activity = __( 'Tracking information added.', 'parcelcue-tracking-for-woocommerce' );
        } elseif ( $previous_tracking !== $tracking_number || $previous_carrier !== $carrier || $previous_other !== $carrier_other || $previous_date !== $shipped_date ) {
            $activity = __( 'Tracking information updated.', 'parcelcue-tracking-for-woocommerce' );
        } else {
            $activity = __( 'Tracking information saved; details unchanged.', 'parcelcue-tracking-for-woocommerce' );
        }
        $this->add_log_entry( $order_id, 'success', $activity );
        if ( $previous_carrier !== $carrier || $previous_other !== $carrier_other ) {
            $this->add_log_entry( $order_id, 'info', __( 'Tracking carrier selected or changed.', 'parcelcue-tracking-for-woocommerce' ) );
        }
        if ( 'yes' !== $settings['auto_sync'] ) {
            $this->add_log_entry( $order_id, 'skipped', 'not_needed' === $sync_status
                ? __( 'PayPal sync not required.', 'parcelcue-tracking-for-woocommerce' )
                : __( 'PayPal sync skipped: auto-sync disabled.', 'parcelcue-tracking-for-woocommerce' ) );
        }

        /**
         * Fires after ParcelCue tracking data has been saved successfully.
         *
         * This runs after tracking has been saved. For PayPal-paid orders,
         * it runs only after PayPal sync/update has succeeded when auto-sync is enabled.
         * Optional add-ons can safely start follow-up workflows.
         *
         * @param WC_Order $order         Current WooCommerce order.
         * @param array    $tracking_data Saved tracking data.
         * @param array    $settings      ParcelCue settings.
         */
        do_action( 'parcelcue_tracking_after_tracking_saved', $order, $tracking_data, $settings );

        $completed_message = '';
        $reload_page       = false;
        if ( $this->can_complete_order( $order ) ) {
            if ( $order->update_status( 'completed', __( 'ParcelCue: Tracking saved and order marked as Completed.', 'parcelcue-tracking-for-woocommerce' ), true ) ) {
                $this->add_log_entry( $order_id, 'success', __( 'Order marked as Completed; WooCommerce completion notification workflow triggered.', 'parcelcue-tracking-for-woocommerce' ) );
                $completed_message = __( ' Order marked as Completed.', 'parcelcue-tracking-for-woocommerce' );
                $reload_page       = true;
            } else {
                $this->add_log_entry( $order_id, 'failed', __( 'Automatic order completion failed.', 'parcelcue-tracking-for-woocommerce' ) );
                $completed_message = __( ' Automatic order completion failed.', 'parcelcue-tracking-for-woocommerce' );
            }
        } else {
            $this->add_log_entry( $order_id, 'skipped', __( 'Automatic completion skipped: only paid Processing orders are eligible.', 'parcelcue-tracking-for-woocommerce' ) );
        }

        $fresh_order = wc_get_order( $order_id );

        wp_send_json_success(
            array(
                'message' => trim( __( 'Tracking saved.', 'parcelcue-tracking-for-woocommerce' ) . ' ' . $sync_message . $completed_message ),
                'status'  => $this->format_sync_status( $fresh_order ),
                'success' => true,
                'reload'  => $reload_page,
            )
        );
    }

    public function ajax_test_connection() {
        check_ajax_referer( 'parcelcue_pts_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to manage WooCommerce settings.', 'parcelcue-tracking-for-woocommerce' ) ), 403 );
        }

        $mode          = isset( $_POST['mode'] ) && 'live' === sanitize_text_field( wp_unslash( $_POST['mode'] ) ) ? 'live' : 'sandbox';
        $client_id     = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
        $client_secret = isset( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';

        $credentials = $this->get_paypal_credentials( $mode );
        if ( '' === $client_id ) {
            $client_id = $credentials['client_id'];
        }
        if ( '' === $client_secret ) {
            $client_secret = $credentials['client_secret'];
        }

        $result = $this->get_paypal_access_token( true, $mode, $client_id, $client_secret );
        if ( is_wp_error( $result ) ) {
            $this->add_log_entry( 0, 'failed', __( 'PayPal connection test failed.', 'parcelcue-tracking-for-woocommerce' ) );
            wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
        }

        $this->add_log_entry( 0, 'success', __( 'PayPal connection test successful.', 'parcelcue-tracking-for-woocommerce' ) );
        wp_send_json_success( array( 'message' => __( 'Connection successful. PayPal accepted these API credentials and returned an access token.', 'parcelcue-tracking-for-woocommerce' ) ) );
    }

    private function sync_order_to_paypal( $order, $tracking_data = array(), $manual_order_id = null, $manual_capture_id = null, $manual_legacy_id = null ) {
        $tracking_data     = is_array( $tracking_data ) ? $tracking_data : array();
        $tracking_number   = isset( $tracking_data['tracking_number'] ) ? sanitize_text_field( $tracking_data['tracking_number'] ) : $order->get_meta( '_parcelcue_pts_tracking_number', true );
        $carrier           = isset( $tracking_data['carrier'] ) ? sanitize_text_field( $tracking_data['carrier'] ) : $order->get_meta( '_parcelcue_pts_carrier', true );
        $carrier_other     = isset( $tracking_data['carrier_other'] ) ? sanitize_text_field( $tracking_data['carrier_other'] ) : $order->get_meta( '_parcelcue_pts_carrier_other', true );
        $shipped_date      = isset( $tracking_data['shipped_date'] ) ? sanitize_text_field( $tracking_data['shipped_date'] ) : $order->get_meta( '_parcelcue_pts_shipped_date', true );
        $manual_order_id   = null === $manual_order_id ? $order->get_meta( '_parcelcue_pts_manual_paypal_order_id', true ) : sanitize_text_field( $manual_order_id );
        $manual_capture_id = null === $manual_capture_id ? $order->get_meta( '_parcelcue_pts_manual_paypal_capture_id', true ) : sanitize_text_field( $manual_capture_id );
        $manual_legacy_id  = null === $manual_legacy_id ? $order->get_meta( '_parcelcue_pts_manual_paypal_id', true ) : sanitize_text_field( $manual_legacy_id );

        if ( '' === $tracking_number ) {
            return $this->record_sync_result( $order, 'failed', __( 'Please enter a tracking number.', 'parcelcue-tracking-for-woocommerce' ) );
        }

        $detected = $this->detect_paypal_payment( $order, $manual_order_id, $manual_capture_id, $manual_legacy_id );

        if ( empty( $detected['is_paypal'] ) ) {
            return $this->record_sync_result( $order, 'not_needed', __( 'PayPal sync not required.', 'parcelcue-tracking-for-woocommerce' ) );
        }

        if ( empty( $detected['order_ids'] ) && empty( $detected['capture_ids'] ) && empty( $detected['generic_ids'] ) ) {
            return $this->record_sync_result( $order, 'failed', __( 'Could not find a PayPal transaction ID for this order.', 'parcelcue-tracking-for-woocommerce' ) );
        }

        $tracking_data = array(
            'tracking_number' => $tracking_number,
            'carrier'         => $carrier ? $carrier : 'OTHER',
            'carrier_other'   => $carrier_other,
            'shipped_date'    => $shipped_date,
        );

        if ( $this->paypal_tracking_already_synced( $order, $tracking_data ) ) {
            return $this->record_sync_result(
                $order,
                'success',
                __( 'PayPal tracking is already up to date.', 'parcelcue-tracking-for-woocommerce' ),
                array( 'api' => 'paypal_no_change' )
            );
        }

        $credentials = $this->get_paypal_credentials();
        if ( empty( $credentials['client_id'] ) || empty( $credentials['client_secret'] ) ) {
            return $this->record_sync_result( $order, 'failed', __( 'PayPal API credentials are missing for the selected mode. Please add them in ParcelCue settings.', 'parcelcue-tracking-for-woocommerce' ) );
        }

        $token = $this->get_paypal_access_token();
        if ( is_wp_error( $token ) ) {
            return $this->record_sync_result( $order, 'failed', $token->get_error_message() );
        }

        $previous_tracking_data = $this->previous_paypal_tracking_data_for_order( $order );

        if ( $this->paypal_tracking_correction_needed( $previous_tracking_data, $tracking_data ) ) {
            $correction_result = $this->update_paypal_existing_tracking( $order, $token, $detected, $previous_tracking_data, $tracking_data );
            if ( ! empty( $correction_result['success'] ) ) {
                return $this->record_paypal_sync_success( $order, $tracking_data, __( 'PayPal tracking updated successfully.', 'parcelcue-tracking-for-woocommerce' ), $correction_result['context'] );
            }
        }

        $orders_v2_result = $this->sync_order_to_paypal_orders_v2( $order, $token, $detected, $tracking_data );
        if ( ! empty( $orders_v2_result['success'] ) ) {
            return $this->record_paypal_sync_success( $order, $tracking_data, __( 'Synced successfully.', 'parcelcue-tracking-for-woocommerce' ), $orders_v2_result['context'] );
        }

        $legacy_result = $this->sync_order_to_paypal_legacy_tracking_api( $order, $token, $detected, $tracking_data );
        if ( ! empty( $legacy_result['success'] ) ) {
            return $this->record_paypal_sync_success( $order, $tracking_data, __( 'Synced successfully.', 'parcelcue-tracking-for-woocommerce' ), $legacy_result['context'] );
        }

        $message = $this->friendly_sync_failure_message( $orders_v2_result, $legacy_result );
        $context = array(
            'orders_v2' => isset( $orders_v2_result['context'] ) ? $orders_v2_result['context'] : array(),
            'legacy'    => isset( $legacy_result['context'] ) ? $legacy_result['context'] : array(),
            'detected'  => $this->mask_detection_for_logs( $detected ),
        );

        return $this->record_sync_result( $order, 'failed', $message, $context );
    }

    private function record_paypal_sync_success( $order, $tracking_data, $message, $context = array() ) {
        $this->store_paypal_synced_tracking_data( $order, $tracking_data, $context );
        return $this->record_sync_result( $order, 'success', $message, $context );
    }

    private function store_paypal_synced_tracking_data( $order, $tracking_data, $context = array() ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            return;
        }

        $tracking_data = is_array( $tracking_data ) ? $tracking_data : array();
        $order->update_meta_data( '_parcelcue_pts_paypal_synced_tracking_number', isset( $tracking_data['tracking_number'] ) ? sanitize_text_field( $tracking_data['tracking_number'] ) : '' );
        $order->update_meta_data( '_parcelcue_pts_paypal_synced_carrier', isset( $tracking_data['carrier'] ) ? sanitize_text_field( $tracking_data['carrier'] ) : '' );
        $order->update_meta_data( '_parcelcue_pts_paypal_synced_carrier_other', isset( $tracking_data['carrier_other'] ) ? sanitize_text_field( $tracking_data['carrier_other'] ) : '' );
        $order->update_meta_data( '_parcelcue_pts_paypal_synced_tracking_at', current_time( 'mysql' ) );

        $transaction_id = '';
        if ( ! empty( $context['transaction_id_raw'] ) ) {
            $transaction_id = sanitize_text_field( $context['transaction_id_raw'] );
        } elseif ( ! empty( $context['pair']['capture_id'] ) ) {
            $transaction_id = sanitize_text_field( $context['pair']['capture_id'] );
        } elseif ( ! empty( $context['transaction_id'] ) ) {
            $transaction_id = sanitize_text_field( $context['transaction_id'] );
        }

        if ( '' !== $transaction_id && false === strpos( $transaction_id, '*' ) ) {
            $order->update_meta_data( '_parcelcue_pts_paypal_synced_transaction_id', $transaction_id );
        }
    }

    private function paypal_tracking_already_synced( $order, $tracking_data ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            return false;
        }

        $synced_tracking_number = trim( (string) $order->get_meta( '_parcelcue_pts_paypal_synced_tracking_number', true ) );
        if ( '' === $synced_tracking_number ) {
            return false;
        }

        $last_status = trim( (string) $order->get_meta( '_parcelcue_pts_last_sync_status', true ) );
        if ( 'success' !== $last_status ) {
            return false;
        }

        $synced = array(
            'tracking_number' => $synced_tracking_number,
            'carrier'         => trim( (string) $order->get_meta( '_parcelcue_pts_paypal_synced_carrier', true ) ),
            'carrier_other'   => trim( (string) $order->get_meta( '_parcelcue_pts_paypal_synced_carrier_other', true ) ),
        );

        return $this->paypal_tracking_data_compare_key( $synced ) === $this->paypal_tracking_data_compare_key( $tracking_data );
    }

    private function previous_paypal_tracking_data_for_order( $order ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            return array();
        }

        $tracking_number = trim( (string) $order->get_meta( '_parcelcue_pts_paypal_synced_tracking_number', true ) );
        $carrier         = trim( (string) $order->get_meta( '_parcelcue_pts_paypal_synced_carrier', true ) );
        $carrier_other   = trim( (string) $order->get_meta( '_parcelcue_pts_paypal_synced_carrier_other', true ) );

        if ( '' === $tracking_number ) {
            $tracking_number = trim( (string) $order->get_meta( '_parcelcue_pts_tracking_number', true ) );
        }
        if ( '' === $carrier ) {
            $carrier = trim( (string) $order->get_meta( '_parcelcue_pts_carrier', true ) );
        }
        if ( '' === $carrier_other ) {
            $carrier_other = trim( (string) $order->get_meta( '_parcelcue_pts_carrier_other', true ) );
        }

        if ( '' === $tracking_number && '' === $carrier && '' === $carrier_other ) {
            return array();
        }

        return array(
            'tracking_number' => $tracking_number,
            'carrier'         => $carrier ? $carrier : 'OTHER',
            'carrier_other'   => $carrier_other,
        );
    }

    private function paypal_tracking_correction_needed( $previous, $current ) {
        if ( empty( $previous ) || ! is_array( $previous ) || empty( $current ) || ! is_array( $current ) ) {
            return false;
        }

        $previous_number = isset( $previous['tracking_number'] ) ? trim( (string) $previous['tracking_number'] ) : '';
        $current_number  = isset( $current['tracking_number'] ) ? trim( (string) $current['tracking_number'] ) : '';

        if ( '' === $previous_number || '' === $current_number ) {
            return false;
        }

        $previous_key = $this->paypal_tracking_data_compare_key( $previous );
        $current_key  = $this->paypal_tracking_data_compare_key( $current );

        return ( $previous_key !== $current_key );
    }

    private function paypal_tracking_data_compare_key( $data ) {
        $data = is_array( $data ) ? $data : array();

        return implode(
            '|',
            array(
                strtoupper( trim( (string) ( isset( $data['tracking_number'] ) ? $data['tracking_number'] : '' ) ) ),
                strtoupper( trim( (string) ( isset( $data['carrier'] ) ? $data['carrier'] : '' ) ) ),
                strtolower( preg_replace( '/\s+/', ' ', trim( (string) ( isset( $data['carrier_other'] ) ? $data['carrier_other'] : '' ) ) ) ),
            )
        );
    }

    private function update_paypal_existing_tracking( $order, $token, $detected, $previous_tracking_data, $tracking_data ) {
        $candidates = $this->paypal_tracking_update_candidates( $order, $detected );
        if ( empty( $candidates ) ) {
            return array(
                'success' => false,
                'message' => __( 'No PayPal transaction ID was available for tracking correction.', 'parcelcue-tracking-for-woocommerce' ),
                'context' => array(),
            );
        }

        $old_tracking_number = isset( $previous_tracking_data['tracking_number'] ) ? trim( (string) $previous_tracking_data['tracking_number'] ) : '';
        $new_tracking_number = isset( $tracking_data['tracking_number'] ) ? trim( (string) $tracking_data['tracking_number'] ) : '';
        $tracking_numbers    = array();

        if ( '' !== $old_tracking_number ) {
            $tracking_numbers[] = $old_tracking_number;
        }
        if ( '' !== $new_tracking_number && ! in_array( $new_tracking_number, $tracking_numbers, true ) ) {
            $tracking_numbers[] = $new_tracking_number;
        }

        if ( empty( $tracking_numbers ) ) {
            return array(
                'success' => false,
                'message' => __( 'Tracking number was missing for PayPal tracking correction.', 'parcelcue-tracking-for-woocommerce' ),
                'context' => array(),
            );
        }

        $errors       = array();
        $last_context = array();

        foreach ( $candidates as $transaction_id ) {
            foreach ( $tracking_numbers as $lookup_tracking_number ) {
                $result = $this->update_paypal_tracker_by_id( $token, $transaction_id, $lookup_tracking_number, $tracking_data );
                $context = isset( $result['context'] ) && is_array( $result['context'] ) ? $result['context'] : array();
                $context['previous_tracking_number'] = $old_tracking_number;
                $context['lookup_tracking_number']   = $lookup_tracking_number;
                $context['transaction_id_raw']       = $transaction_id;
                $last_context = $context;

                if ( ! empty( $result['success'] ) ) {
                    $order->add_order_note( __( 'ParcelCue: PayPal tracking updated after tracking details were corrected.', 'parcelcue-tracking-for-woocommerce' ) );
                    return array(
                        'success' => true,
                        'message' => __( 'PayPal tracking updated successfully.', 'parcelcue-tracking-for-woocommerce' ),
                        'context' => $context,
                    );
                }

                if ( ! empty( $result['message'] ) ) {
                    $errors[] = $result['message'];
                }
            }
        }

        return array(
            'success' => false,
            'message' => ! empty( $errors ) ? end( $errors ) : __( 'PayPal tracking correction failed.', 'parcelcue-tracking-for-woocommerce' ),
            'context' => $last_context,
        );
    }

    private function paypal_tracking_update_candidates( $order, $detected ) {
        $candidates = array();

        if ( is_a( $order, 'WC_Order' ) ) {
            $stored = trim( (string) $order->get_meta( '_parcelcue_pts_paypal_synced_transaction_id', true ) );
            if ( '' !== $stored ) {
                $candidates[] = $stored;
            }
        }

        foreach ( array( 'capture_ids', 'generic_ids', 'order_ids' ) as $list_key ) {
            if ( ! empty( $detected[ $list_key ] ) && is_array( $detected[ $list_key ] ) ) {
                foreach ( $detected[ $list_key ] as $candidate ) {
                    $candidate = trim( (string) $candidate );
                    if ( '' !== $candidate && ! in_array( $candidate, $candidates, true ) ) {
                        $candidates[] = $candidate;
                    }
                }
            }
        }

        return array_slice( $candidates, 0, 12 );
    }

    private function update_paypal_tracker_by_id( $token, $transaction_id, $lookup_tracking_number, $tracking_data ) {
        $transaction_id         = trim( (string) $transaction_id );
        $lookup_tracking_number = trim( (string) $lookup_tracking_number );
        if ( '' === $transaction_id || '' === $lookup_tracking_number ) {
            return array( 'success' => false, 'message' => __( 'PayPal tracking correction ID was incomplete.', 'parcelcue-tracking-for-woocommerce' ), 'context' => array() );
        }

        $body = array(
            'transaction_id'  => $transaction_id,
            'tracking_number' => $tracking_data['tracking_number'],
            'status'          => 'SHIPPED',
            'carrier'         => $tracking_data['carrier'],
            'notify_buyer'    => false,
        );

        if ( ! empty( $tracking_data['shipped_date'] ) ) {
            $body['shipment_date'] = $tracking_data['shipped_date'];
        }

        if ( 'OTHER' === $tracking_data['carrier'] && ! empty( $tracking_data['carrier_other'] ) ) {
            $body['carrier_name_other'] = $tracking_data['carrier_other'];
        }

        $tracker_id = $transaction_id . '-' . $lookup_tracking_number;
        $path       = '/v1/shipping/trackers/' . rawurlencode( $tracker_id );
        $response   = wp_remote_request(
            $this->paypal_base_url() . $path,
            array(
                'timeout' => 30,
                'method'  => 'PUT',
                'headers' => array(
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                ),
                'body'    => wp_json_encode( $body ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return array(
                'success' => false,
                'message' => $response->get_error_message(),
                'context' => array( 'api' => 'legacy_tracking_update', 'tracker_id' => $this->mask_id( $tracker_id ), 'request' => $body ),
            );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $raw  = wp_remote_retrieve_body( $response );
        $json = json_decode( $raw, true );
        $context = array(
            'api'       => 'legacy_tracking_update',
            'http_code' => $code,
            'tracker_id'=> $this->mask_id( $tracker_id ),
            'request'   => $body,
            'response'  => is_array( $json ) ? $json : $raw,
        );

        if ( $code >= 200 && $code < 300 ) {
            return array( 'success' => true, 'message' => __( 'PayPal tracking updated successfully.', 'parcelcue-tracking-for-woocommerce' ), 'context' => $context );
        }

        return array( 'success' => false, 'message' => $this->paypal_error_message( $json, $raw, $code ), 'context' => $context );
    }

    private function friendly_sync_failure_message( $orders_v2_result, $legacy_result ) {
        $messages = array();
        foreach ( array( $orders_v2_result, $legacy_result ) as $result ) {
            if ( ! empty( $result['message'] ) ) {
                $messages[] = (string) $result['message'];
            }
        }

        $combined = strtolower( implode( ' ', $messages ) );

        if ( false !== strpos( $combined, 'resource does not exist' ) || false !== strpos( $combined, 'could not find' ) ) {
            return __( 'PayPal could not find this transaction. Please make sure ParcelCue and your PayPal gateway are using the same environment: Sandbox/Test or Live.', 'parcelcue-tracking-for-woocommerce' );
        }

        if ( false !== strpos( $combined, 'credentials' ) || false !== strpos( $combined, 'access token' ) ) {
            return __( 'PayPal sync failed. Please check the PayPal API credentials in ParcelCue settings.', 'parcelcue-tracking-for-woocommerce' );
        }

        return __( 'PayPal sync failed. Tracking was not saved. Please check the order payment details and try again.', 'parcelcue-tracking-for-woocommerce' );
    }

    private function sync_order_to_paypal_orders_v2( $order, $token, $detected, $tracking_data ) {
        $pairs = $this->build_paypal_orders_v2_pairs( $token, $detected );

        if ( empty( $pairs ) ) {
            return array(
                'success' => false,
                'message' => __( 'Could not find a valid PayPal Order ID and Capture ID for Orders v2 tracking. Please make sure the API credentials match the PayPal account that received this order.', 'parcelcue-tracking-for-woocommerce' ),
                'context' => array( 'detected' => $this->mask_detection_for_logs( $detected ) ),
            );
        }

        $errors = array();
        $last_context = array();

        foreach ( $pairs as $pair ) {
            if ( empty( $pair['order_id'] ) || empty( $pair['capture_id'] ) ) {
                continue;
            }

            $body = array(
                'capture_id'      => $pair['capture_id'],
                'tracking_number' => $tracking_data['tracking_number'],
                'carrier'         => $tracking_data['carrier'],
                'notify_payer'    => false,
            );

            if ( 'OTHER' === $tracking_data['carrier'] && ! empty( $tracking_data['carrier_other'] ) ) {
                $body['carrier_name_other'] = $tracking_data['carrier_other'];
            }

            $items = $this->paypal_tracking_items_from_order( $order );
            if ( ! empty( $items ) ) {
                $body['items'] = $items;
            }

            $path = '/v2/checkout/orders/' . rawurlencode( $pair['order_id'] ) . '/track';
            $response = wp_remote_post(
                $this->paypal_base_url() . $path,
                array(
                    'timeout' => 30,
                    'headers' => array(
                        'Authorization'     => 'Bearer ' . $token,
                        'Content-Type'      => 'application/json',
                        'PayPal-Request-Id' => 'parcelcue-v2-' . $order->get_id() . '-' . md5( $tracking_data['tracking_number'] . '|' . $tracking_data['carrier'] . '|' . $tracking_data['carrier_other'] . '|' . $pair['order_id'] . '|' . $pair['capture_id'] ),
                    ),
                    'body'    => wp_json_encode( $body ),
                )
            );

            if ( is_wp_error( $response ) ) {
                $errors[] = $response->get_error_message();
                $last_context = array( 'request' => $body, 'pair' => $pair );
                continue;
            }

            $code = wp_remote_retrieve_response_code( $response );
            $raw  = wp_remote_retrieve_body( $response );
            $json = json_decode( $raw, true );
            $context = array(
                'api'       => 'orders_v2',
                'http_code' => $code,
                'pair'      => $pair,
                'request'   => $body,
                'response'  => is_array( $json ) ? $json : $raw,
            );
            $last_context = $context;

            if ( $code >= 200 && $code < 300 ) {
                return array( 'success' => true, 'message' => __( 'Synced successfully.', 'parcelcue-tracking-for-woocommerce' ), 'context' => $context );
            }

            $errors[] = $this->paypal_error_message( $json, $raw, $code );
        }

        $message = ! empty( $errors ) ? end( $errors ) : __( 'PayPal Orders v2 tracking sync failed.', 'parcelcue-tracking-for-woocommerce' );

        return array( 'success' => false, 'message' => $message, 'context' => $last_context );
    }

    private function build_paypal_orders_v2_pairs( $token, $detected ) {
        $order_ids   = ! empty( $detected['order_ids'] ) && is_array( $detected['order_ids'] ) ? array_values( array_unique( $detected['order_ids'] ) ) : array();
        $capture_ids = ! empty( $detected['capture_ids'] ) && is_array( $detected['capture_ids'] ) ? array_values( array_unique( $detected['capture_ids'] ) ) : array();
        $generic_ids = ! empty( $detected['generic_ids'] ) && is_array( $detected['generic_ids'] ) ? array_values( array_unique( $detected['generic_ids'] ) ) : array();
        $pairs       = array();

        foreach ( array_unique( array_merge( $order_ids, $generic_ids ) ) as $candidate_order_id ) {
            $show_order = $this->paypal_api_get_json( $token, '/v2/checkout/orders/' . rawurlencode( $candidate_order_id ) );
            if ( ! empty( $show_order['success'] ) ) {
                $capture_id = $this->first_non_empty( $capture_ids );
                if ( ! $capture_id ) {
                    $capture_id = $this->extract_capture_id_from_order_response( $show_order['json'] );
                }
                if ( $capture_id ) {
                    $pairs[] = array(
                        'order_id'   => $candidate_order_id,
                        'capture_id' => $capture_id,
                        'source'     => 'verified_show_order',
                    );
                }
            }
        }

        foreach ( array_unique( array_merge( $capture_ids, $generic_ids ) ) as $candidate_capture_id ) {
            $show_capture = $this->paypal_api_get_json( $token, '/v2/payments/captures/' . rawurlencode( $candidate_capture_id ) );
            if ( ! empty( $show_capture['success'] ) ) {
                $order_id = $this->extract_order_id_from_capture_response( $show_capture['json'] );
                if ( $order_id ) {
                    $pairs[] = array(
                        'order_id'   => $order_id,
                        'capture_id' => $candidate_capture_id,
                        'source'     => 'verified_show_capture',
                    );
                }
            }
        }

        if ( empty( $pairs ) && ! empty( $order_ids ) && ! empty( $capture_ids ) ) {
            foreach ( $order_ids as $order_id ) {
                foreach ( $capture_ids as $capture_id ) {
                    $pairs[] = array(
                        'order_id'   => $order_id,
                        'capture_id' => $capture_id,
                        'source'     => 'detected_pair_unverified',
                    );
                }
            }
        }

        $unique = array();
        $out    = array();
        foreach ( $pairs as $pair ) {
            $key = $pair['order_id'] . '|' . $pair['capture_id'];
            if ( isset( $unique[ $key ] ) ) {
                continue;
            }
            $unique[ $key ] = true;
            $out[] = $pair;
        }

        return array_slice( $out, 0, 10 );
    }

    private function sync_order_to_paypal_legacy_tracking_api( $order, $token, $detected, $tracking_data ) {
        $candidates = array();
        foreach ( array( 'capture_ids', 'generic_ids', 'order_ids' ) as $list_key ) {
            if ( ! empty( $detected[ $list_key ] ) && is_array( $detected[ $list_key ] ) ) {
                foreach ( $detected[ $list_key ] as $candidate ) {
                    $candidate = trim( (string) $candidate );
                    if ( '' !== $candidate && ! in_array( $candidate, $candidates, true ) ) {
                        $candidates[] = $candidate;
                    }
                }
            }
        }

        if ( empty( $candidates ) ) {
            return array( 'success' => false, 'message' => __( 'No PayPal transaction ID was available for the legacy tracking API.', 'parcelcue-tracking-for-woocommerce' ), 'context' => array() );
        }

        $errors = array();
        $last_context = array();

        foreach ( array_slice( $candidates, 0, 10 ) as $transaction_id ) {
            $body = array(
                'trackers' => array(
                    array(
                        'transaction_id'  => $transaction_id,
                        'tracking_number' => $tracking_data['tracking_number'],
                        'status'          => 'SHIPPED',
                        'carrier'         => $tracking_data['carrier'],
                        'notify_buyer'    => false,
                    ),
                ),
            );

            if ( ! empty( $tracking_data['shipped_date'] ) ) {
                $body['trackers'][0]['shipment_date'] = $tracking_data['shipped_date'];
            }

            if ( 'OTHER' === $tracking_data['carrier'] && ! empty( $tracking_data['carrier_other'] ) ) {
                $body['trackers'][0]['carrier_name_other'] = $tracking_data['carrier_other'];
            }

            $response = wp_remote_post(
                $this->paypal_base_url() . '/v1/shipping/trackers-batch',
                array(
                    'timeout' => 30,
                    'headers' => array(
                        'Authorization'     => 'Bearer ' . $token,
                        'Content-Type'      => 'application/json',
                        'PayPal-Request-Id' => 'parcelcue-v1-' . $order->get_id() . '-' . md5( $tracking_data['tracking_number'] . '|' . $tracking_data['carrier'] . '|' . $tracking_data['carrier_other'] . '|' . $transaction_id ),
                    ),
                    'body'    => wp_json_encode( $body ),
                )
            );

            if ( is_wp_error( $response ) ) {
                $errors[] = $response->get_error_message();
                $last_context = array( 'request' => $body, 'transaction_id' => $this->mask_id( $transaction_id ) );
                continue;
            }

            $code = wp_remote_retrieve_response_code( $response );
            $raw  = wp_remote_retrieve_body( $response );
            $json = json_decode( $raw, true );
            $context = array(
                'api'            => 'legacy_tracking_api',
                'http_code'      => $code,
                'transaction_id'     => $this->mask_id( $transaction_id ),
                'transaction_id_raw' => $transaction_id,
                'request'        => $body,
                'response'       => is_array( $json ) ? $json : $raw,
            );
            $last_context = $context;

            if ( $code >= 200 && $code < 300 && is_array( $json ) && ! empty( $json['errors'] ) ) {
                $errors[] = $this->paypal_error_message( $json['errors'][0], $raw, $code );
                continue;
            }

            if ( $code >= 200 && $code < 300 ) {
                return array( 'success' => true, 'message' => __( 'Synced successfully.', 'parcelcue-tracking-for-woocommerce' ), 'context' => $context );
            }

            $errors[] = $this->paypal_error_message( $json, $raw, $code );
        }

        $message = ! empty( $errors ) ? end( $errors ) : __( 'PayPal legacy tracking sync failed.', 'parcelcue-tracking-for-woocommerce' );
        return array( 'success' => false, 'message' => $message, 'context' => $last_context );
    }

    private function paypal_api_get_json( $token, $path ) {
        $response = wp_remote_get(
            $this->paypal_base_url() . $path,
            array(
                'timeout' => 30,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return array( 'success' => false, 'message' => $response->get_error_message() );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $raw  = wp_remote_retrieve_body( $response );
        $json = json_decode( $raw, true );

        return array(
            'success' => ( $code >= 200 && $code < 300 && is_array( $json ) ),
            'code'    => $code,
            'json'    => is_array( $json ) ? $json : array(),
            'raw'     => $raw,
            'message' => $this->paypal_error_message( $json, $raw, $code ),
        );
    }

    private function extract_capture_id_from_order_response( $json ) {
        if ( empty( $json['purchase_units'] ) || ! is_array( $json['purchase_units'] ) ) {
            return '';
        }

        foreach ( $json['purchase_units'] as $purchase_unit ) {
            if ( empty( $purchase_unit['payments']['captures'] ) || ! is_array( $purchase_unit['payments']['captures'] ) ) {
                continue;
            }
            foreach ( $purchase_unit['payments']['captures'] as $capture ) {
                if ( ! empty( $capture['id'] ) ) {
                    return sanitize_text_field( (string) $capture['id'] );
                }
            }
        }

        return '';
    }

    private function extract_order_id_from_capture_response( $json ) {
        if ( ! empty( $json['supplementary_data']['related_ids']['order_id'] ) ) {
            return sanitize_text_field( (string) $json['supplementary_data']['related_ids']['order_id'] );
        }

        if ( ! empty( $json['links'] ) && is_array( $json['links'] ) ) {
            foreach ( $json['links'] as $link ) {
                if ( empty( $link['href'] ) ) {
                    continue;
                }
                if ( preg_match( '#/v2/checkout/orders/([^/?]+)#', (string) $link['href'], $matches ) ) {
                    return sanitize_text_field( $matches[1] );
                }
            }
        }

        return '';
    }

    private function paypal_tracking_items_from_order( $order ) {
        $items = array();
        foreach ( $order->get_items() as $item ) {
            if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
                continue;
            }

            $product = $item->get_product();
            $sku     = $product ? $product->get_sku() : '';
            $row     = array(
                'name'     => $item->get_name() ? substr( wp_strip_all_tags( $item->get_name() ), 0, 127 ) : __( 'Item', 'parcelcue-tracking-for-woocommerce' ),
                'quantity' => (string) max( 1, absint( $item->get_quantity() ) ),
            );
            if ( $sku ) {
                $row['sku'] = substr( wp_strip_all_tags( $sku ), 0, 127 );
            }
            $items[] = $row;
        }

        return array_slice( $items, 0, 20 );
    }

    private function first_non_empty( $values ) {
        if ( ! is_array( $values ) ) {
            return '';
        }
        foreach ( $values as $value ) {
            if ( '' !== trim( (string) $value ) ) {
                return trim( (string) $value );
            }
        }
        return '';
    }

    private function mask_detection_for_logs( $detected ) {
        $masked = array(
            'is_paypal'  => ! empty( $detected['is_paypal'] ),
            'order_ids'  => array(),
            'capture_ids'=> array(),
            'generic_ids'=> array(),
        );
        foreach ( array( 'order_ids', 'capture_ids', 'generic_ids' ) as $key ) {
            if ( ! empty( $detected[ $key ] ) && is_array( $detected[ $key ] ) ) {
                foreach ( $detected[ $key ] as $id ) {
                    $masked[ $key ][] = $this->mask_id( $id );
                }
            }
        }
        return $masked;
    }

    private function get_paypal_access_token( $force = false, $mode = null, $client_id = null, $client_secret = null ) {
        if ( null === $mode ) {
            $settings = $this->get_settings();
            $mode = ( 'live' === $settings['mode'] ) ? 'live' : 'sandbox';
        } else {
            $mode = ( 'live' === $mode ) ? 'live' : 'sandbox';
        }

        if ( null === $client_id || null === $client_secret ) {
            $credentials   = $this->get_paypal_credentials( $mode );
            $client_id     = $credentials['client_id'];
            $client_secret = $credentials['client_secret'];
        }

        if ( empty( $client_id ) || empty( $client_secret ) ) {
            return new WP_Error( 'parcelcue_pts_missing_credentials', __( 'PayPal API credentials are missing for the selected mode.', 'parcelcue-tracking-for-woocommerce' ) );
        }

        $cache_key = 'parcelcue_pts_token_' . md5( $mode . '|' . $client_id );
        if ( ! $force ) {
            $cached = get_transient( $cache_key );
            if ( $cached ) {
                return $cached;
            }
        }

        $response = wp_remote_post(
            $this->paypal_base_url( $mode ) . '/v1/oauth2/token',
            array(
                'timeout' => 30,
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode( $client_id . ':' . $client_secret ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
                    'Accept'        => 'application/json',
                    'Content-Type'  => 'application/x-www-form-urlencoded',
                ),
                'body'    => array( 'grant_type' => 'client_credentials' ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $raw  = wp_remote_retrieve_body( $response );
        $json = json_decode( $raw, true );

        if ( $code < 200 || $code >= 300 || empty( $json['access_token'] ) ) {
            return new WP_Error( 'parcelcue_pts_oauth_failed', $this->paypal_error_message( $json, $raw, $code ) );
        }

        $expires = ! empty( $json['expires_in'] ) ? max( 60, absint( $json['expires_in'] ) - 120 ) : HOUR_IN_SECONDS;
        set_transient( $cache_key, $json['access_token'], $expires );

        return $json['access_token'];
    }

    private function get_paypal_credentials( $mode = null ) {
        $settings = $this->get_settings();
        if ( 'live' === $mode || 'sandbox' === $mode ) {
            $mode = (string) $mode;
        } else {
            $mode = ( 'live' === $settings['mode'] ) ? 'live' : 'sandbox';
        }

        return array(
            'mode'          => $mode,
            'client_id'     => isset( $settings[ $mode . '_client_id' ] ) ? $settings[ $mode . '_client_id' ] : '',
            'client_secret' => isset( $settings[ $mode . '_client_secret' ] ) ? $settings[ $mode . '_client_secret' ] : '',
        );
    }

    private function paypal_base_url( $mode = null ) {
        if ( null === $mode ) {
            $settings = $this->get_settings();
            $mode = ( 'live' === $settings['mode'] ) ? 'live' : 'sandbox';
        }
        return ( 'live' === $mode ) ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    private function order_payment_method_looks_paypal( $order ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            return false;
        }

        $payment_method = strtolower( (string) $order->get_payment_method() );
        $payment_title  = strtolower( (string) $order->get_payment_method_title() );
        $haystack       = $payment_method . ' ' . $payment_title;

        foreach ( array( 'paypal', 'ppcp', 'woopay' ) as $needle ) {
            if ( false !== strpos( $haystack, $needle ) ) {
                return true;
            }
        }

        return false;
    }

    private function detect_paypal_payment( $order, $manual_order_id = '', $manual_capture_id = '', $manual_legacy_id = '' ) {
        $manual_order_id   = trim( (string) $manual_order_id );
        $manual_capture_id = trim( (string) $manual_capture_id );
        $manual_legacy_id  = trim( (string) $manual_legacy_id );

        $method_looks_paypal = $this->order_payment_method_looks_paypal( $order );
        $looks_paypal        = $method_looks_paypal;

        $order_ids   = array();
        $capture_ids = array();
        $generic_ids = array();

        $this->add_candidate_id( $order_ids, $manual_order_id );
        $this->add_candidate_id( $capture_ids, $manual_capture_id );
        $this->add_candidate_id( $generic_ids, $manual_legacy_id );

        if ( $manual_order_id || $manual_capture_id || $manual_legacy_id ) {
            $looks_paypal = true;
        }

        if ( $order->get_transaction_id() ) {
            $this->add_candidate_id( $generic_ids, $order->get_transaction_id() );
            if ( $method_looks_paypal ) {
                $looks_paypal = true;
            }
        }

        $order_meta_keys = array(
            '_parcelcue_pts_paypal_order_id',
            '_woopay_simple_paypal_order_id',
            '_woopay_simple_order_id',
            '_woopay_simple_order_data_id',
            '_woopay_paypal_order_id',
            '_woopay_order_id',
            '_paypal_order_id',
            'paypal_order_id',
            '_ppcp_order_id',
            '_ppcp_paypal_order_id',
            '_wc_paypal_order_id',
            '_paypal_rest_order_id',
            '_paypal_checkout_order_id',
        );

        $capture_meta_keys = array(
            '_parcelcue_pts_paypal_capture_id',
            '_woopay_simple_paypal_capture_id',
            '_woopay_simple_capture_id',
            '_woopay_capture_id',
            '_woopay_paypal_capture_id',
            '_paypal_capture_id',
            'paypal_capture_id',
            '_ppcp_capture_id',
            '_ppcp_paypal_capture_id',
            '_wc_paypal_capture_id',
            '_paypal_transaction_id',
            'paypal_transaction_id',
            '_paypal_txn_id',
            'paypal_txn_id',
        );

        $generic_transaction_meta_keys = array(
            '_transaction_id',
            'transaction_id',
            '_capture_id',
            'capture_id',
        );

        foreach ( $order_meta_keys as $key ) {
            $value = $order->get_meta( $key, true );
            if ( $value ) {
                $this->add_candidate_id( $order_ids, $value );
                $looks_paypal = true;
            }
        }

        foreach ( $capture_meta_keys as $key ) {
            $value = $order->get_meta( $key, true );
            if ( $value ) {
                $this->add_candidate_id( $capture_ids, $value );
                $looks_paypal = true;
            }
        }

        if ( $method_looks_paypal ) {
            foreach ( $generic_transaction_meta_keys as $key ) {
                $value = $order->get_meta( $key, true );
                if ( $value ) {
                    $this->add_candidate_id( $capture_ids, $value );
                    $looks_paypal = true;
                }
            }
        }

        foreach ( $order->get_meta_data() as $meta ) {
            if ( ! is_object( $meta ) || ! method_exists( $meta, 'get_data' ) ) {
                continue;
            }

            $data = $meta->get_data();
            if ( empty( $data['key'] ) ) {
                continue;
            }

            $key_lower = strtolower( (string) $data['key'] );

            // Ignore this plugin's own tracking/sync metadata. A COD order may contain a status message
            // mentioning PayPal (for example, "not paid through PayPal"), but that should never make
            // the order look like a PayPal-paid order after the page reloads.
            if ( 0 === strpos( $key_lower, '_parcelcue_pts_' ) ) {
                continue;
            }

            $value = isset( $data['value'] ) ? $data['value'] : '';

            $paypal_specific_key = false !== strpos( $key_lower, 'paypal' )
                || false !== strpos( $key_lower, 'woopay' )
                || false !== strpos( $key_lower, 'ppcp' );

            $generic_payment_key = false !== strpos( $key_lower, 'capture' )
                || false !== strpos( $key_lower, 'transaction' )
                || false !== strpos( $key_lower, 'txn' )
                || false !== strpos( $key_lower, 'payment' );

            $interesting = $paypal_specific_key || ( $method_looks_paypal && $generic_payment_key );

            if ( ! $interesting ) {
                continue;
            }

            $looks_paypal = true;

            if ( is_scalar( $value ) ) {
                if ( false !== strpos( $key_lower, 'order' ) && false === strpos( $key_lower, 'invoice' ) ) {
                    $this->add_candidate_id( $order_ids, $value );
                } elseif ( false !== strpos( $key_lower, 'capture' ) || false !== strpos( $key_lower, 'transaction' ) || false !== strpos( $key_lower, 'txn' ) ) {
                    $this->add_candidate_id( $capture_ids, $value );
                }

                $this->extract_paypal_ids_from_text( (string) $value, $key_lower, $order_ids, $capture_ids, $generic_ids );
            }

            $maybe_unserialized = is_string( $value ) ? maybe_unserialize( $value ) : $value;
            $this->extract_paypal_ids_from_payload( $maybe_unserialized, $order_ids, $capture_ids, $generic_ids );
        }

        if ( $looks_paypal ) {
            $this->extract_paypal_ids_from_order_notes( $order, $order_ids, $capture_ids, $generic_ids, $looks_paypal );
        }

        $order_ids   = array_values( array_unique( array_filter( $order_ids ) ) );
        $capture_ids = array_values( array_unique( array_filter( $capture_ids ) ) );
        $generic_ids = array_values( array_unique( array_filter( $generic_ids ) ) );

        $summary = $looks_paypal
            ? __( 'PayPal-related payment data found for this order.', 'parcelcue-tracking-for-woocommerce' )
            : __( 'No PayPal payment data found for this order yet.', 'parcelcue-tracking-for-woocommerce' );

        if ( $looks_paypal && ( ! empty( $order_ids ) || ! empty( $capture_ids ) || ! empty( $generic_ids ) ) ) {
            $parts = array();
            if ( ! empty( $order_ids ) ) {
                $parts[] = sprintf(
                    /* translators: %s: masked PayPal order ID */
                    __( 'Order ID %s', 'parcelcue-tracking-for-woocommerce' ),
                    $this->mask_id( $order_ids[0] )
                );
            }
            if ( ! empty( $capture_ids ) ) {
                $parts[] = sprintf(
                    /* translators: %s: masked PayPal capture ID */
                    __( 'Capture ID %s', 'parcelcue-tracking-for-woocommerce' ),
                    $this->mask_id( $capture_ids[0] )
                );
            }
            if ( empty( $parts ) && ! empty( $generic_ids ) ) {
                $parts[] = sprintf(
                    /* translators: %s: masked PayPal ID */
                    __( 'PayPal ID %s', 'parcelcue-tracking-for-woocommerce' ),
                    $this->mask_id( $generic_ids[0] )
                );
            }
            $summary = sprintf(
                /* translators: %s: masked PayPal IDs */
                __( 'PayPal ID found: %s', 'parcelcue-tracking-for-woocommerce' ),
                implode( ', ', $parts )
            );
        }

        return array(
            'is_paypal'   => $looks_paypal,
            'paypal_id'   => ! empty( $capture_ids ) ? $capture_ids[0] : ( ! empty( $generic_ids ) ? $generic_ids[0] : ( ! empty( $order_ids ) ? $order_ids[0] : '' ) ),
            'order_ids'   => $order_ids,
            'capture_ids' => $capture_ids,
            'generic_ids' => $generic_ids,
            'summary'     => $summary,
        );
    }

    private function add_candidate_id( &$list, $value ) {
        if ( is_array( $value ) || is_object( $value ) ) {
            return;
        }

        $value = trim( (string) $value );
        if ( '' === $value ) {
            return;
        }

        $value = preg_replace( '/[^A-Za-z0-9_-]/', '', $value );
        if ( '' === $value || strlen( $value ) < 8 || strlen( $value ) > 64 ) {
            return;
        }

        $list[] = $value;
    }

    private function extract_paypal_ids_from_payload( $value, &$order_ids, &$capture_ids, &$generic_ids ) {
        if ( is_string( $value ) ) {
            $trimmed = trim( $value );

            $maybe_unserialized = maybe_unserialize( $trimmed );
            if ( $maybe_unserialized !== $trimmed ) {
                $this->extract_paypal_ids_from_payload( $maybe_unserialized, $order_ids, $capture_ids, $generic_ids );
                return;
            }

            if ( ( '{' === substr( $trimmed, 0, 1 ) || '[' === substr( $trimmed, 0, 1 ) ) ) {
                $decoded = json_decode( $trimmed, true );
                if ( is_array( $decoded ) ) {
                    $this->extract_paypal_ids_from_payload( $decoded, $order_ids, $capture_ids, $generic_ids );
                    return;
                }
            }

            $this->extract_paypal_ids_from_text( $trimmed, '', $order_ids, $capture_ids, $generic_ids );
            return;
        }

        if ( is_object( $value ) ) {
            $value = (array) $value;
        }

        if ( ! is_array( $value ) ) {
            return;
        }

        if ( ! empty( $value['id'] ) && ! empty( $value['purchase_units'] ) ) {
            $this->add_candidate_id( $order_ids, $value['id'] );
        }

        foreach ( $value as $key => $child ) {
            $key_lower = strtolower( (string) $key );

            if ( is_scalar( $child ) ) {
                if ( in_array( $key_lower, array( 'order_id', 'paypal_order_id', 'paypalorderid', 'paypal_order', 'orderid' ), true ) ) {
                    $this->add_candidate_id( $order_ids, $child );
                }

                if ( in_array( $key_lower, array( 'capture_id', 'paypal_capture_id', 'paypalcaptureid', 'transaction_id', 'txn_id', 'paypal_transaction_id', 'paypal_txn_id', 'captureid' ), true ) ) {
                    $this->add_candidate_id( $capture_ids, $child );
                }

                $this->extract_paypal_ids_from_text( (string) $child, $key_lower, $order_ids, $capture_ids, $generic_ids );
            }

            if ( 'captures' === $key_lower && is_array( $child ) ) {
                foreach ( $child as $capture ) {
                    if ( is_array( $capture ) && ! empty( $capture['id'] ) ) {
                        $this->add_candidate_id( $capture_ids, $capture['id'] );
                    }
                }
            }

            if ( is_array( $child ) || is_object( $child ) ) {
                $this->extract_paypal_ids_from_payload( $child, $order_ids, $capture_ids, $generic_ids );
            }
        }
    }

    private function extract_paypal_ids_from_text( $text, $context, &$order_ids, &$capture_ids, &$generic_ids ) {
        $text = (string) $text;
        if ( '' === trim( $text ) ) {
            return;
        }

        $context = strtolower( (string) $context );

        if ( preg_match_all( '/\b[A-Z0-9]{13,24}\b/i', $text, $matches ) ) {
            foreach ( $matches[0] as $candidate ) {
                $candidate = strtoupper( $candidate );

                // Avoid obvious non-PayPal values that often appear in WooCommerce metadata.
                if ( preg_match( '/^WC[A-Z0-9_-]*$/', $candidate ) || preg_match( '/^ORDER[A-Z0-9_-]*$/', $candidate ) ) {
                    continue;
                }

                if ( false !== strpos( $context, 'capture' ) || false !== strpos( $context, 'transaction' ) || false !== strpos( $context, 'txn' ) ) {
                    $this->add_candidate_id( $capture_ids, $candidate );
                } elseif ( false !== strpos( $context, 'order' ) && false === strpos( $context, 'invoice' ) ) {
                    $this->add_candidate_id( $order_ids, $candidate );
                } else {
                    $this->add_candidate_id( $generic_ids, $candidate );
                }
            }
        }

        $patterns = array(
            'order' => array(
                '/(?:paypal\s*)?order\s*(?:id)?\s*[:#=\-]\s*([A-Z0-9]{13,24})/i',
                '/(?:paypal_order_id|paypalorderid|order_id)\s*["\']?\s*[:=]\s*["\']?([A-Z0-9]{13,24})/i',
            ),
            'capture' => array(
                '/(?:paypal\s*)?capture\s*(?:id)?\s*[:#=\-]\s*([A-Z0-9]{13,24})/i',
                '/(?:paypal\s*)?(?:transaction|txn)\s*(?:id)?\s*[:#=\-]\s*([A-Z0-9]{13,24})/i',
                '/(?:paypal_capture_id|paypalcaptureid|capture_id|transaction_id|txn_id)\s*["\']?\s*[:=]\s*["\']?([A-Z0-9]{13,24})/i',
            ),
        );

        foreach ( $patterns['order'] as $pattern ) {
            if ( preg_match_all( $pattern, $text, $matches ) ) {
                foreach ( $matches[1] as $id ) {
                    $this->add_candidate_id( $order_ids, $id );
                }
            }
        }

        foreach ( $patterns['capture'] as $pattern ) {
            if ( preg_match_all( $pattern, $text, $matches ) ) {
                foreach ( $matches[1] as $id ) {
                    $this->add_candidate_id( $capture_ids, $id );
                }
            }
        }
    }

    private function extract_paypal_ids_from_order_notes( $order, &$order_ids, &$capture_ids, &$generic_ids, &$looks_paypal ) {
        if ( ! function_exists( 'wc_get_order_notes' ) ) {
            return;
        }

        $notes = wc_get_order_notes(
            array(
                'order_id' => $order->get_id(),
                'limit'    => 20,
                'type'     => '',
            )
        );

        if ( empty( $notes ) || ! is_array( $notes ) ) {
            return;
        }

        foreach ( $notes as $note ) {
            $content = '';
            if ( is_object( $note ) && isset( $note->content ) ) {
                $content = (string) $note->content;
            } elseif ( is_array( $note ) && ! empty( $note['content'] ) ) {
                $content = (string) $note['content'];
            }

            if ( '' === $content ) {
                continue;
            }

            if ( false !== stripos( $content, 'paypal' ) || false !== stripos( $content, 'woopay' ) || false !== stripos( $content, 'capture' ) || false !== stripos( $content, 'transaction' ) ) {
                $looks_paypal = true;
                $this->extract_paypal_ids_from_text( wp_strip_all_tags( $content ), 'order_note', $order_ids, $capture_ids, $generic_ids );
            }
        }
    }

    private function record_sync_result( $order, $status, $message, $context = array() ) {
        $order->update_meta_data( '_parcelcue_pts_last_sync_status', $status );
        $order->update_meta_data( '_parcelcue_pts_last_sync_time', current_time( 'mysql' ) );
        $order->update_meta_data( '_parcelcue_pts_last_sync_message', $message );

        if ( ! empty( $context ) ) {
            $order->update_meta_data( '_parcelcue_pts_last_sync_context', wp_json_encode( $context ) );
        }

        $order->save();

        if ( 'success' === $status ) {
            $order->add_order_note( __( 'ParcelCue: PayPal tracking synced successfully.', 'parcelcue-tracking-for-woocommerce' ) );
        } elseif ( 'failed' === $status ) {
            /* translators: %s: PayPal tracking sync failure message. */
            $order->add_order_note( sprintf( __( 'ParcelCue: PayPal tracking sync failed. %s', 'parcelcue-tracking-for-woocommerce' ), $message ) );
        }

        $log_status = $status;
        if ( 'success' === $status ) {
            $log_message = isset( $context['api'] ) && 'paypal_no_change' === $context['api']
                ? __( 'PayPal sync skipped: tracking already up to date.', 'parcelcue-tracking-for-woocommerce' )
                : __( 'PayPal tracking synced successfully.', 'parcelcue-tracking-for-woocommerce' );
            $log_status = isset( $context['api'] ) && 'paypal_no_change' === $context['api'] ? 'skipped' : 'success';
        } elseif ( 'not_needed' === $status ) {
            $log_message = __( 'PayPal sync not required.', 'parcelcue-tracking-for-woocommerce' );
            $log_status = 'skipped';
        } elseif ( 'failed' === $status ) {
            // Never copy arbitrary API error text or response context into recent logs.
            $safe_failures = array(
                __( 'Could not find a PayPal transaction ID for this order.', 'parcelcue-tracking-for-woocommerce' ) => __( 'PayPal sync failed: transaction ID not found.', 'parcelcue-tracking-for-woocommerce' ),
                __( 'PayPal API credentials are missing for the selected mode. Please add them in ParcelCue settings.', 'parcelcue-tracking-for-woocommerce' ) => __( 'PayPal sync failed: API credentials missing.', 'parcelcue-tracking-for-woocommerce' ),
                __( 'Please enter a tracking number.', 'parcelcue-tracking-for-woocommerce' ) => __( 'PayPal sync failed: tracking number missing.', 'parcelcue-tracking-for-woocommerce' ),
            );
            $log_message = isset( $safe_failures[ $message ] ) ? $safe_failures[ $message ] : __( 'PayPal sync failed. Check the order sync status for details.', 'parcelcue-tracking-for-woocommerce' );
        } else {
            $log_message = __( 'PayPal sync skipped.', 'parcelcue-tracking-for-woocommerce' );
        }
        $this->add_log_entry( $order->get_id(), $log_status, $log_message );

        return array(
            'success' => ( 'success' === $status || 'not_needed' === $status || 'skipped' === $status ),
            'status'  => $status,
            'message' => $message,
        );
    }

    public function log_settings_updated( $old_value, $new_value ) {
        if ( $old_value !== $new_value ) {
            $this->add_log_entry( 0, 'info', __( 'Plugin settings saved.', 'parcelcue-tracking-for-woocommerce' ) );
        }
    }

    public function log_settings_added( $option, $value ) {
        $this->add_log_entry( 0, 'info', __( 'Plugin settings saved.', 'parcelcue-tracking-for-woocommerce' ) );
    }

    public function clear_recent_logs() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You do not have permission to clear logs.', 'parcelcue-tracking-for-woocommerce' ), '', array( 'response' => 403 ) );
        }
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
            wp_die( esc_html__( 'Invalid log clear request.', 'parcelcue-tracking-for-woocommerce' ), '', array( 'response' => 405 ) );
        }
        check_admin_referer( 'parcelcue_pts_clear_logs' );
        update_option( 'parcelcue_pts_recent_logs', array(), false );
        wp_safe_redirect( admin_url( 'admin.php?page=parcelcue-tracking-for-woocommerce&tab=tracking_paypal' ) );
        exit;
    }

    // Older PayPal-only entries may contain API response context. Retain their
    // time/order/outcome, but discard the old arbitrary message and context.
    private function safe_recent_logs( $logs ) {
        $safe = array();
        foreach ( array_slice( is_array( $logs ) ? $logs : array(), 0, 50 ) as $log ) {
            if ( ! is_array( $log ) ) {
                continue;
            }
            $status = isset( $log['status'] ) && is_string( $log['status'] ) ? sanitize_key( $log['status'] ) : 'info';
            $status = in_array( $status, array( 'info', 'success', 'failed', 'skipped', 'not_needed' ), true ) ? $status : 'info';
            $time = isset( $log['time'] ) && is_string( $log['time'] ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $log['time'] ) ? $log['time'] : '';
            $safe[] = array(
                'time' => $time,
                'order' => isset( $log['order'] ) && is_scalar( $log['order'] ) ? absint( $log['order'] ) : 0,
                'status' => $status,
                'message' => isset( $log['schema'], $log['message'] ) && 2 === $log['schema'] && is_string( $log['message'] )
                    ? $log['message'] : __( 'Historical PayPal sync activity.', 'parcelcue-tracking-for-woocommerce' ),
                'schema' => 2,
            );
        }
        return $safe;
    }

    public function normalize_recent_logs() {
        try {
            $logs = get_option( 'parcelcue_pts_recent_logs', array() );
            $safe = $this->safe_recent_logs( $logs );
            if ( $safe !== $logs ) {
                update_option( 'parcelcue_pts_recent_logs', $safe, false );
            }
        } catch ( \Throwable $e ) {
            // Diagnostics must not interrupt the plugin workflow.
        }
    }

    private function add_log_entry( $order_id, $status, $message ) {
        try {
            $logs = $this->safe_recent_logs( get_option( 'parcelcue_pts_recent_logs', array() ) );
            array_unshift( $logs, array(
                'time'    => current_time( 'mysql' ),
                'order'   => absint( $order_id ),
                'status'  => sanitize_key( $status ),
                'message' => wp_strip_all_tags( $message ),
                'schema'  => 2,
            ) );
            update_option( 'parcelcue_pts_recent_logs', array_slice( $logs, 0, 50 ), false );
        } catch ( \Throwable $e ) {
            // A logging failure must never block saving tracking or sending an email.
        }
    }

    private function render_recent_logs() {
        $logs = $this->safe_recent_logs( get_option( 'parcelcue_pts_recent_logs', array() ) );
        ?>
        <div class="parcelcue-pts-card parcelcue-pts-logs">
            <div class="parcelcue-pts-logs-header">
                <h2><?php esc_html_e( 'Recent Logs', 'parcelcue-tracking-for-woocommerce' ); ?></h2>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="parcelcue_pts_clear_logs">
                    <?php wp_nonce_field( 'parcelcue_pts_clear_logs' ); ?>
                    <button type="submit" class="button"<?php disabled( empty( $logs ) ); ?>><?php esc_html_e( 'Clear Logs', 'parcelcue-tracking-for-woocommerce' ); ?></button>
                </form>
            </div>
            <p class="description"><?php esc_html_e( 'Showing the latest 50 log entries.', 'parcelcue-tracking-for-woocommerce' ); ?></p>
            <?php if ( empty( $logs ) ) : ?>
                <p><?php esc_html_e( 'No logs recorded yet.', 'parcelcue-tracking-for-woocommerce' ); ?></p>
            <?php else : ?>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Time', 'parcelcue-tracking-for-woocommerce' ); ?></th>
                        <th><?php esc_html_e( 'Order', 'parcelcue-tracking-for-woocommerce' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'parcelcue-tracking-for-woocommerce' ); ?></th>
                        <th><?php esc_html_e( 'Message', 'parcelcue-tracking-for-woocommerce' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $logs as $log ) : ?>
                        <tr>
                            <td><?php echo esc_html( isset( $log['time'] ) ? $log['time'] : '' ); ?></td>
                            <td><?php echo ! empty( $log['order'] ) ? '<a href="' . esc_url( $this->order_edit_url( absint( $log['order'] ) ) ) . '">#' . esc_html( absint( $log['order'] ) ) . '</a>' : '&mdash;'; ?></td>
                            <td><?php echo esc_html( isset( $log['status'] ) ? $log['status'] : '' ); ?></td>
                            <td><?php echo esc_html( isset( $log['message'] ) ? $log['message'] : '' ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

    private function order_edit_url( $order_id ) {
        if ( function_exists( 'wc_get_container' ) && class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
            return admin_url( 'admin.php?page=wc-orders&action=edit&id=' . absint( $order_id ) );
        }
        return get_edit_post_link( $order_id, 'raw' );
    }

    private function format_sync_status( $order ) {
        if ( ! $order ) {
            return esc_html__( 'No sync status yet.', 'parcelcue-tracking-for-woocommerce' );
        }

        $status  = $order->get_meta( '_parcelcue_pts_last_sync_status', true );
        $time    = $order->get_meta( '_parcelcue_pts_last_sync_time', true );
        $message = $order->get_meta( '_parcelcue_pts_last_sync_message', true );

        if ( ! $status ) {
            return '<span class="parcelcue-pts-muted">' . esc_html__( 'No sync attempt yet.', 'parcelcue-tracking-for-woocommerce' ) . '</span>';
        }

        $class = 'parcelcue-pts-status-' . sanitize_html_class( $status );
        $text  = $message ? $message : ucfirst( str_replace( '_', ' ', $status ) );
        if ( 'not_needed' === $status ) {
            $text = '' !== trim( (string) $order->get_meta( '_parcelcue_pts_tracking_number', true ) )
                ? __( 'Tracking saved. PayPal sync not required.', 'parcelcue-tracking-for-woocommerce' )
                : __( 'PayPal sync not required.', 'parcelcue-tracking-for-woocommerce' );
        }

        if ( $time ) {
            $text .= ' ' . sprintf(
                /* translators: %s: sync time */
                __( '(%s)', 'parcelcue-tracking-for-woocommerce' ),
                $time
            );
        }

        return '<span class="' . esc_attr( $class ) . '">' . esc_html( $text ) . '</span>';
    }

    public function get_carriers() {
        $carriers = array(
            'OTHER'          => __( 'Other carrier', 'parcelcue-tracking-for-woocommerce' ),
            'USPS'           => __( 'USPS', 'parcelcue-tracking-for-woocommerce' ),
            'UPS'            => __( 'UPS', 'parcelcue-tracking-for-woocommerce' ),
            'FEDEX'          => __( 'FedEx', 'parcelcue-tracking-for-woocommerce' ),
            'DHL'            => __( 'DHL', 'parcelcue-tracking-for-woocommerce' ),
            'ROYAL_MAIL'     => __( 'Royal Mail', 'parcelcue-tracking-for-woocommerce' ),
            'CANADA_POST'    => __( 'Canada Post', 'parcelcue-tracking-for-woocommerce' ),
            'AUSTRALIA_POST' => __( 'Australia Post', 'parcelcue-tracking-for-woocommerce' ),
        );

        /**
         * Filters the free ParcelCue carrier list.
         *
         * The free plugin keeps this list intentionally small. Optional add-ons
         * may use their own provider-specific carrier selectors and can use this
         * filter only when they need to extend the shared basic list.
         *
         * @param array $carriers Carrier code => label pairs.
         */
        return apply_filters( 'parcelcue_tracking_carriers', $carriers );
    }

    private function paypal_error_message( $json, $raw, $code ) {
        if ( is_array( $json ) ) {
            if ( ! empty( $json['message'] ) ) {
                return sprintf(
                    /* translators: 1: HTTP code, 2: PayPal message */
                    __( 'PayPal error %1$s: %2$s', 'parcelcue-tracking-for-woocommerce' ),
                    absint( $code ),
                    sanitize_text_field( $json['message'] )
                );
            }
            if ( ! empty( $json['error_description'] ) ) {
                return sprintf(
                    /* translators: 1: HTTP code, 2: PayPal message */
                    __( 'PayPal error %1$s: %2$s', 'parcelcue-tracking-for-woocommerce' ),
                    absint( $code ),
                    sanitize_text_field( $json['error_description'] )
                );
            }
            if ( ! empty( $json['name'] ) ) {
                return sprintf(
                    /* translators: 1: HTTP code, 2: PayPal error name */
                    __( 'PayPal error %1$s: %2$s', 'parcelcue-tracking-for-woocommerce' ),
                    absint( $code ),
                    sanitize_text_field( $json['name'] )
                );
            }
        }

        $fallback = $raw ? wp_trim_words( wp_strip_all_tags( $raw ), 20 ) : __( 'Unknown PayPal API error.', 'parcelcue-tracking-for-woocommerce' );
        return sprintf(
            /* translators: 1: HTTP code, 2: error detail */
            __( 'PayPal error %1$s: %2$s', 'parcelcue-tracking-for-woocommerce' ),
            absint( $code ),
            $fallback
        );
    }

    private function mask_id( $id ) {
        $id = (string) $id;
        $len = strlen( $id );
        if ( $len <= 8 ) {
            return str_repeat( '*', $len );
        }
        return substr( $id, 0, 4 ) . str_repeat( '*', max( 0, $len - 8 ) ) . substr( $id, -4 );
    }
}
