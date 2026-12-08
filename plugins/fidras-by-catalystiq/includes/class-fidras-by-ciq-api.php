<?php
/**
 * Fidras by CatalystIQ REST API - Endpoints for the Fidras server to call
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Fidras_By_CIQ_API {

    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Register REST API routes
     */
    public function register_routes() {
        $namespace = 'fidras-by-catalystiq/v1';

        // Handshake endpoint (called by Fidras server to verify connection)
        register_rest_route( $namespace, '/handshake', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'handle_handshake' ),
            'permission_callback' => array( $this, 'verify_fidras_request' ),
        ) );

        // Brand endpoint - intentionally public: returns only the site name,
        // description, logo URL, and icon URL, all of which are already
        // publicly visible on the front-end of the site.
        register_rest_route( $namespace, '/brand', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_brand' ),
            'permission_callback' => '__return_true',
        ) );

        // Status endpoint (authenticated - exposes version fingerprinting)
        register_rest_route( $namespace, '/status', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_status' ),
            'permission_callback' => array( $this, 'verify_fidras_request' ),
        ) );

        // Store info (authenticated)
        register_rest_route( $namespace, '/store-info', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_store_info' ),
            'permission_callback' => array( $this, 'verify_fidras_request' ),
        ) );
    }

    /**
     * Verify request is from Fidras server
     */
    public function verify_fidras_request( $request ) {
        $auth_header = $request->get_header( 'Authorization' );
        if ( ! $auth_header ) {
            return false;
        }

        $token        = str_replace( 'Bearer ', '', $auth_header );
        $stored_token = get_option( 'fidras_by_ciq_auth_token', '' );

        return ! empty( $stored_token ) && hash_equals( $stored_token, $token );
    }

    /**
     * Handle handshake from Fidras server
     */
    public function handle_handshake( $request ) {
        return rest_ensure_response( array(
            'success' => true,
            'store'   => array(
                'url'                  => get_site_url(),
                'name'                 => get_bloginfo( 'name' ),
                'woocommerce_version'  => defined( 'WC_VERSION' ) ? WC_VERSION : 'unknown',
                'wordpress_version'    => get_bloginfo( 'version' ),
                'plugin_version'       => FIDRAS_BY_CIQ_VERSION,
            ),
        ) );
    }

    /**
     * Get brand info - public endpoint for the Fidras server
     */
    public function get_brand( $request ) {
        $custom_logo_id = get_theme_mod( 'custom_logo' );
        $logo_url       = $custom_logo_id ? wp_get_attachment_image_url( $custom_logo_id, 'full' ) : '';

        $site_icon_id = get_option( 'site_icon' );
        $icon_url     = $site_icon_id ? wp_get_attachment_image_url( $site_icon_id, 'full' ) : '';

        return rest_ensure_response( array(
            'name'        => get_bloginfo( 'name' ),
            'description' => get_bloginfo( 'description' ),
            'logoUrl'     => $logo_url,
            'iconUrl'     => $icon_url,
            'siteUrl'     => get_site_url(),
        ) );
    }

    /**
     * Get status - health check endpoint
     */
    public function get_status( $request ) {
        $wc_active = class_exists( 'WooCommerce' );

        return rest_ensure_response( array(
            'status'               => 'ok',
            'plugin_version'       => FIDRAS_BY_CIQ_VERSION,
            'wordpress_version'    => get_bloginfo( 'version' ),
            'woocommerce_active'   => $wc_active,
            'woocommerce_version'  => $wc_active && defined( 'WC_VERSION' ) ? WC_VERSION : null,
            'php_version'          => phpversion(),
            'timestamp'            => current_time( 'c' ),
        ) );
    }

    /**
     * Get detailed store info (authenticated)
     */
    public function get_store_info( $request ) {
        $customer_count = 0;
        $order_count    = 0;
        $product_count  = 0;

        if ( class_exists( 'WooCommerce' ) ) {
            $customer_count = (int) get_user_count();
            $order_count    = function_exists( 'wc_orders_count' ) ? (int) wc_orders_count( 'completed' ) : (int) wp_count_posts( 'shop_order' )->publish;
            $product_count  = (int) wp_count_posts( 'product' )->publish;
        }

        return rest_ensure_response( array(
            'success' => true,
            'store'   => array(
                'url'         => get_site_url(),
                'name'        => get_bloginfo( 'name' ),
                'description' => get_bloginfo( 'description' ),
                'currency'    => get_woocommerce_currency(),
                'customers'   => $customer_count,
                'orders'      => $order_count,
                'products'    => $product_count,
            ),
        ) );
    }
}
