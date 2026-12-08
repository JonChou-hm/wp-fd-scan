<?php
/**
 * Fidras by CatalystIQ Admin - Settings page and dashboard iframe
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Fidras_By_CIQ_Admin {

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu_pages' ) );
        add_action( 'wp_ajax_fidras_by_ciq_connect', array( $this, 'ajax_connect' ) );
        add_action( 'wp_ajax_fidras_by_ciq_disconnect', array( $this, 'ajax_disconnect' ) );
        add_action( 'wp_ajax_fidras_by_ciq_test_connection', array( $this, 'ajax_test_connection' ) );
    }

    /**
     * Add admin menu pages
     */
    public function add_menu_pages() {
        add_menu_page(
            esc_html__( 'Fidras by CatalystIQ', 'fidras-by-catalystiq' ),
            esc_html__( 'Fidras by CatalystIQ', 'fidras-by-catalystiq' ),
            'manage_woocommerce',
            'fidras-by-ciq-dashboard',
            array( $this, 'render_dashboard_page' ),
            'dashicons-chart-area',
            56
        );

        add_submenu_page(
            'fidras-by-ciq-dashboard',
            esc_html__( 'Dashboard', 'fidras-by-catalystiq' ),
            esc_html__( 'Dashboard', 'fidras-by-catalystiq' ),
            'manage_woocommerce',
            'fidras-by-ciq-dashboard',
            array( $this, 'render_dashboard_page' )
        );

        add_submenu_page(
            'fidras-by-ciq-dashboard',
            esc_html__( 'Settings', 'fidras-by-catalystiq' ),
            esc_html__( 'Settings', 'fidras-by-catalystiq' ),
            'manage_woocommerce',
            'fidras-by-ciq-settings',
            array( $this, 'render_settings_page' )
        );
    }

    /**
     * Render the dashboard page (iframe to Fidras app)
     */
    public function render_dashboard_page() {
        $auth_token   = get_option( 'fidras_by_ciq_auth_token', '' );
        $is_connected = ! empty( $auth_token );

        if ( ! $is_connected ) {
            $this->render_settings_page();
            return;
        }

        $store_url  = get_site_url();
        $iframe_url = FIDRAS_BY_CIQ_SERVER_URL . '/app/home?' . http_build_query( array(
            'token'    => $auth_token,
            'store'    => $store_url,
            'embedded' => '1',
        ) );

        echo '<div class="wrap fidras-by-ciq-dashboard-wrap">';
        echo '<iframe id="fidras-by-ciq-dashboard-frame" src="' . esc_url( $iframe_url ) . '" ';
        echo 'style="width:100%;height:calc(100vh - 80px);border:none;border-radius:8px;"></iframe>';
        echo '</div>';
    }

    /**
     * Render the settings page
     */
    public function render_settings_page() {
        $auth_token   = get_option( 'fidras_by_ciq_auth_token', '' );
        $is_connected = ! empty( $auth_token );
        $store_url    = get_site_url();
        $store_name   = get_bloginfo( 'name' );

        ?>
        <div class="fidras-by-ciq-connect-wrap">
            <?php if ( ! $is_connected ) : ?>
                <div class="fidras-by-ciq-connect-card">
                    <div class="fidras-logo">F</div>
                    <h1><?php esc_html_e( 'Connect your store', 'fidras-by-catalystiq' ); ?></h1>
                    <p class="fidras-subtitle"><?php esc_html_e( 'Link your WooCommerce store to Fidras in one click to unlock powerful analytics and marketing tools.', 'fidras-by-catalystiq' ); ?></p>

                    <div class="fidras-by-ciq-features">
                        <div class="fidras-by-ciq-feature">
                            <span class="fidras-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path d="M15.98 1.804a1 1 0 00-1.96 0l-.24 1.192a1 1 0 01-.784.785l-1.192.238a1 1 0 000 1.962l1.192.238a1 1 0 01.785.785l.238 1.192a1 1 0 001.962 0l.238-1.192a1 1 0 01.785-.785l1.192-.238a1 1 0 000-1.962l-1.192-.238a1 1 0 01-.785-.785l-.238-1.192zM6.949 5.684a1 1 0 00-1.898 0l-.683 2.051a1 1 0 01-.633.633l-2.051.683a1 1 0 000 1.898l2.051.684a1 1 0 01.633.632l.683 2.051a1 1 0 001.898 0l.683-2.051a1 1 0 01.633-.633l2.051-.683a1 1 0 000-1.898l-2.051-.683a1 1 0 01-.633-.633L6.95 5.684zM13.949 13.684a1 1 0 00-1.898 0l-.184.551a1 1 0 01-.632.633l-.551.183a1 1 0 000 1.898l.551.183a1 1 0 01.633.633l.183.551a1 1 0 001.898 0l.184-.551a1 1 0 01.632-.633l.551-.183a1 1 0 000-1.898l-.551-.184a1 1 0 01-.633-.632l-.183-.551z"/></svg></span>
                            <span><?php esc_html_e( 'AI-powered customer insights and segmentation', 'fidras-by-catalystiq' ); ?></span>
                        </div>
                        <div class="fidras-by-ciq-feature">
                            <span class="fidras-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path d="M2 11a1 1 0 011-1h2a1 1 0 011 1v5a1 1 0 01-1 1H3a1 1 0 01-1-1v-5zm6-4a1 1 0 011-1h2a1 1 0 011 1v9a1 1 0 01-1 1H9a1 1 0 01-1-1V7zm6-3a1 1 0 011-1h2a1 1 0 011 1v12a1 1 0 01-1 1h-2a1 1 0 01-1-1V4z"/></svg></span>
                            <span><?php esc_html_e( 'Real-time sales and performance reports', 'fidras-by-catalystiq' ); ?></span>
                        </div>
                        <div class="fidras-by-ciq-feature">
                            <span class="fidras-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z"/><path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z"/></svg></span>
                            <span><?php esc_html_e( 'Automated email and WhatsApp campaigns', 'fidras-by-catalystiq' ); ?></span>
                        </div>
                    </div>

                    <button id="fidras-by-ciq-connect-btn" class="fidras-by-ciq-connect-btn">
                        <span class="fidras-btn-text"><?php esc_html_e( 'Connect Store', 'fidras-by-catalystiq' ); ?></span>
                        <span class="fidras-spinner"></span>
                    </button>

                    <div id="fidras-by-ciq-connect-status" class="fidras-by-ciq-status-msg"></div>

                    <div class="fidras-by-ciq-connect-footer">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/></svg>
                        <?php esc_html_e( 'Secure connection. Your data stays private.', 'fidras-by-catalystiq' ); ?>
                    </div>
                </div>

            <?php else : ?>
                <div class="fidras-by-ciq-connected-card">
                    <div class="fidras-by-ciq-connected-badge">
                        <span class="fidras-dot"></span>
                        <?php esc_html_e( 'Connected', 'fidras-by-catalystiq' ); ?>
                    </div>
                    <h1><?php echo esc_html( $store_name ); ?></h1>
                    <p class="fidras-store-url"><?php echo esc_html( $store_url ); ?></p>

                    <div class="fidras-by-ciq-connected-actions">
                        <button id="fidras-by-ciq-test-btn" class="fidras-by-ciq-btn-secondary">
                            <?php esc_html_e( 'Test Connection', 'fidras-by-catalystiq' ); ?>
                        </button>
                        <button id="fidras-by-ciq-disconnect-btn" class="fidras-by-ciq-btn-secondary fidras-by-ciq-btn-disconnect">
                            <?php esc_html_e( 'Disconnect', 'fidras-by-catalystiq' ); ?>
                        </button>
                    </div>
                    <div id="fidras-by-ciq-connect-status" class="fidras-by-ciq-status-msg"></div>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * AJAX: Connect to Fidras server
     */
    public function ajax_connect() {
        check_ajax_referer( 'fidras_by_ciq_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( esc_html__( 'Unauthorized', 'fidras-by-catalystiq' ) );
        }

        $server_url = FIDRAS_BY_CIQ_SERVER_URL;

        // Generate WooCommerce API keys
        $keys = $this->generate_wc_api_keys();
        if ( ! $keys ) {
            wp_send_json_error( esc_html__( 'Failed to generate WooCommerce API keys', 'fidras-by-catalystiq' ) );
        }

        $store_url      = get_site_url();
        $store_name     = get_bloginfo( 'name' );
        $webhook_secret = get_option( 'fidras_by_ciq_webhook_secret', wp_generate_password( 32, false ) );

        // Gather store info to send during connection
        $admin_email   = get_option( 'admin_email', '' );
        $wc_email      = get_option( 'woocommerce_email_from_address', $admin_email );
        $wc_email_name = get_option( 'woocommerce_email_from_name', get_bloginfo( 'name' ) );
        $wc_phone      = '';
        $owner_name    = '';

        // Get store phone from WooCommerce settings
        $wc_phone = get_option( 'woocommerce_store_phone', '' );
        if ( empty( $wc_phone ) ) {
            $wc_phone = get_option( 'woocommerce_store_address_phone', '' );
        }

        // Get admin user name
        $current_user = wp_get_current_user();
        if ( $current_user && $current_user->ID ) {
            $owner_name = trim( $current_user->first_name . ' ' . $current_user->last_name );
            if ( empty( $owner_name ) ) {
                $owner_name = $current_user->display_name;
            }
        }

        // Get store logo
        $logo_url       = '';
        $custom_logo_id = get_theme_mod( 'custom_logo' );
        if ( $custom_logo_id ) {
            $logo_url = wp_get_attachment_image_url( $custom_logo_id, 'full' );
        }
        if ( empty( $logo_url ) ) {
            $site_icon_id = get_option( 'site_icon' );
            if ( $site_icon_id ) {
                $logo_url = wp_get_attachment_image_url( $site_icon_id, 'full' );
            }
        }

        // Get WooCommerce store address info
        $store_address         = get_option( 'woocommerce_store_address', '' );
        $store_address2        = get_option( 'woocommerce_store_address_2', '' );
        $store_city            = get_option( 'woocommerce_store_city', '' );
        $store_default_country = get_option( 'woocommerce_default_country', '' );
        $store_postcode        = get_option( 'woocommerce_store_postcode', '' );
        $currency              = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
        $currency_symbol       = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';

        // Parse country:state format (e.g. "US:CA" or "AE")
        $store_country = $store_default_country;
        $store_state   = '';
        if ( false !== strpos( $store_default_country, ':' ) ) {
            list( $store_country, $store_state ) = explode( ':', $store_default_country, 2 );
        }

        // Get store description/tagline
        $store_description = get_bloginfo( 'description' );

        // Get locale and timezone
        $store_locale   = get_locale();
        $store_timezone = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : get_option( 'timezone_string', 'UTC' );

        // Get WordPress and WooCommerce versions
        $wp_version = get_bloginfo( 'version' );
        $wc_version = '';
        if ( defined( 'WC_VERSION' ) ) {
            $wc_version = WC_VERSION;
        } elseif ( function_exists( 'WC' ) && isset( WC()->version ) ) {
            $wc_version = WC()->version;
        }

        // Send handshake to Fidras server
        $response = wp_remote_post( $server_url . '/api/wc/connect', array(
            'timeout' => 60,
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'siteUrl'          => $store_url,
                'storeName'        => $store_name,
                'storeDescription' => $store_description ? $store_description : null,
                'consumerKey'      => $keys['consumer_key'],
                'consumerSecret'   => $keys['consumer_secret'],
                'webhookSecret'    => $webhook_secret,
                'ownerEmail'       => $wc_email,
                'ownerEmailName'   => $wc_email_name ? $wc_email_name : null,
                'ownerPhone'       => $wc_phone,
                'ownerName'        => $owner_name,
                'logoUrl'          => $logo_url ? $logo_url : null,
                'storeAddress'     => $store_address ? $store_address : null,
                'storeAddress2'    => $store_address2 ? $store_address2 : null,
                'storeCity'        => $store_city ? $store_city : null,
                'storeState'       => $store_state ? $store_state : null,
                'storeCountry'     => $store_country ? $store_country : null,
                'storePostcode'    => $store_postcode ? $store_postcode : null,
                'currency'         => $currency,
                'currencySymbol'   => $currency_symbol ? $currency_symbol : null,
                'storeLocale'      => $store_locale ? $store_locale : null,
                'storeTimezone'    => $store_timezone ? $store_timezone : null,
                'wcVersion'        => $wc_version ? $wc_version : null,
                'wpVersion'        => $wp_version ? $wp_version : null,
            ) ),
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error(
                /* translators: %s: error message */
                sprintf( esc_html__( 'Connection failed: %s', 'fidras-by-catalystiq' ), $response->get_error_message() )
            );
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        $body        = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( 200 !== $status_code || empty( $body['success'] ) ) {
            $error = isset( $body['error'] ) ? $body['error'] : __( 'Unknown error', 'fidras-by-catalystiq' );
            wp_send_json_error(
                /* translators: %s: error message from server */
                sprintf( esc_html__( 'Server rejected connection: %s', 'fidras-by-catalystiq' ), $error )
            );
        }

        // Store connection details
        update_option( 'fidras_by_ciq_webhook_secret', $webhook_secret, false );
        update_option( 'fidras_by_ciq_auth_token', isset( $body['token'] ) ? $body['token'] : ( isset( $body['authToken'] ) ? $body['authToken'] : '' ), false );
        update_option( 'fidras_by_ciq_connected_at', current_time( 'mysql' ), false );

        // Explicitly cleanup old webhooks and re-register with current secret
        $webhooks = new Fidras_By_CIQ_Webhooks();
        $webhooks->cleanup_webhooks();
        $webhooks->register_webhooks();

        wp_send_json_success( array(
            'message'  => esc_html__( 'Connected successfully!', 'fidras-by-catalystiq' ),
            'redirect' => admin_url( 'admin.php?page=fidras-by-ciq-dashboard' ),
        ) );
    }

    /**
     * AJAX: Disconnect from Fidras server
     */
    public function ajax_disconnect() {
        check_ajax_referer( 'fidras_by_ciq_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( esc_html__( 'Unauthorized', 'fidras-by-catalystiq' ) );
        }

        $auth_token = get_option( 'fidras_by_ciq_auth_token', '' );

        // Notify server
        if ( $auth_token ) {
            wp_remote_post( FIDRAS_BY_CIQ_SERVER_URL . '/api/wc/disconnect', array(
                'timeout' => 10,
                'headers' => array(
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Bearer ' . $auth_token,
                ),
                'body' => wp_json_encode( array( 'storeUrl' => get_site_url() ) ),
            ) );
        }

        // Clear local settings
        delete_option( 'fidras_by_ciq_auth_token' );
        delete_option( 'fidras_by_ciq_connected_at' );

        wp_send_json_success( array( 'message' => esc_html__( 'Disconnected successfully', 'fidras-by-catalystiq' ) ) );
    }

    /**
     * AJAX: Test connection
     */
    public function ajax_test_connection() {
        check_ajax_referer( 'fidras_by_ciq_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( esc_html__( 'Unauthorized', 'fidras-by-catalystiq' ) );
        }

        $auth_token = get_option( 'fidras_by_ciq_auth_token', '' );

        if ( ! $auth_token ) {
            wp_send_json_error( esc_html__( 'Not connected', 'fidras-by-catalystiq' ) );
        }

        $response = wp_remote_get( FIDRAS_BY_CIQ_SERVER_URL . '/api/wc/status', array(
            'timeout' => 15,
            'headers' => array(
                'Authorization' => 'Bearer ' . $auth_token,
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error(
                /* translators: %s: error message */
                sprintf( esc_html__( 'Connection failed: %s', 'fidras-by-catalystiq' ), $response->get_error_message() )
            );
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        wp_send_json_success( $body );
    }

    /**
     * Generate WooCommerce REST API keys
     */
    private function generate_wc_api_keys() {
        global $wpdb;

        $user_id     = get_current_user_id();
        $description = 'Fidras by CatalystIQ - ' . wp_date( 'Y-m-d H:i:s' );

        // Check if we already have keys and delete them
        $existing_id = $wpdb->get_var( $wpdb->prepare(
            "SELECT key_id FROM {$wpdb->prefix}woocommerce_api_keys WHERE description LIKE %s AND user_id = %d",
            'Fidras by CatalystIQ%',
            $user_id
        ) );

        if ( $existing_id ) {
            $wpdb->delete(
                $wpdb->prefix . 'woocommerce_api_keys',
                array( 'key_id' => $existing_id ),
                array( '%d' )
            );
        }

        // Generate new keys
        $consumer_key    = 'ck_' . wc_rand_hash();
        $consumer_secret = 'cs_' . wc_rand_hash();

        $wpdb->insert(
            $wpdb->prefix . 'woocommerce_api_keys',
            array(
                'user_id'         => $user_id,
                'description'     => $description,
                'permissions'     => 'read_write',
                'consumer_key'    => wc_api_hash( $consumer_key ),
                'consumer_secret' => $consumer_secret,
                'truncated_key'   => substr( $consumer_key, -7 ),
            ),
            array( '%d', '%s', '%s', '%s', '%s', '%s' )
        );

        if ( $wpdb->insert_id ) {
            return array(
                'consumer_key'    => $consumer_key,
                'consumer_secret' => $consumer_secret,
                'key_id'          => $wpdb->insert_id,
            );
        }

        return null;
    }
}
