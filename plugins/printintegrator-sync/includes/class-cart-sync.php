<?php
/**
 * Handles adding Odoo designs to the WooCommerce cart and modifying cart UI.
 */
defined( 'ABSPATH' ) || exit;

class StoreCanvas_Cart_Sync {
    private static $instance = null;
    /** @var string Last cart signature we already isolated for this request. */
    private $last_enforced_signature = '';
    /** @var bool Avoid double thank-you panel (classic hook + block template). */
    private $thankyou_rendered = false;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Intercept return URL to add to cart
        add_action( 'wp_loaded', [ $this, 'intercept_design_return' ] );

        // Apache on this host often has AllowOverride None, so /cart/ 404s.
        // Force query-string cart/checkout URLs that always work.
        add_filter( 'woocommerce_get_cart_url', [ $this, 'force_plain_cart_url' ], 99 );
        add_filter( 'woocommerce_get_checkout_url', [ $this, 'force_plain_checkout_url' ], 99 );
        add_filter( 'woocommerce_get_myaccount_url', [ $this, 'force_plain_myaccount_url' ], 99 );
        add_filter( 'woocommerce_get_endpoint_url', [ $this, 'force_plain_endpoint_url' ], 99, 4 );
        add_filter( 'woocommerce_get_checkout_order_received_url', [ $this, 'force_plain_order_received_url' ], 99, 2 );
        add_filter( 'page_link', [ $this, 'force_plain_wc_page_link' ], 99, 2 );
        add_filter( 'redirect_canonical', [ $this, 'disable_canonical_for_wc_pages' ], 10, 2 );

        // Cart UI
        add_filter( 'woocommerce_get_item_data', [ $this, 'display_design_metadata' ], 10, 2 );
        add_filter( 'woocommerce_cart_item_thumbnail', [ $this, 'replace_cart_thumbnail' ], 10, 3 );
        
        // Order Placement
        add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'save_design_to_order' ], 10, 4 );
        add_action( 'woocommerce_thankyou', [ $this, 'push_order_to_odoo' ], 20 );
        add_action( 'woocommerce_order_status_processing', [ $this, 'push_order_to_odoo' ], 20 );
        add_action( 'woocommerce_order_status_completed', [ $this, 'push_order_to_odoo' ], 20 );

        // Custom Dynamic Cart Price Override
        add_action( 'woocommerce_cart_loaded_from_session', [ $this, 'enforce_single_store_cart' ], 5 );
        add_action( 'woocommerce_before_calculate_totals', [ $this, 'enforce_single_store_cart' ], 1, 1 );
        add_action( 'woocommerce_before_calculate_totals', [ $this, 'calculate_custom_cart_price' ], 10, 1 );
        add_action( 'template_redirect', [ $this, 'enforce_single_store_cart' ], 99 );

        add_filter( 'woocommerce_cart_item_name', [ $this, 'display_design_product_name' ], 10, 3 );

        add_action( 'woocommerce_proceed_to_checkout', [ $this, 'render_add_product_button' ], 5 );
        add_action( 'woocommerce_cart_is_empty', [ $this, 'render_empty_cart_confirmed_orders' ], 5 );
        add_action( 'woocommerce_cart_is_empty', [ $this, 'render_add_product_button' ], 20 );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_storefront_styles' ] );
        add_filter( 'body_class', [ $this, 'storefront_body_class' ] );
        add_action( 'wp_body_open', [ $this, 'render_storefront_chrome' ], 5 );
        add_action( 'woocommerce_before_cart', [ $this, 'render_cart_header' ], 5 );
        add_action( 'woocommerce_before_checkout_form', [ $this, 'render_checkout_header' ], 5 );
        add_action( 'woocommerce_before_thankyou', [ $this, 'render_thankyou_actions' ], 5 );
        add_filter( 'woocommerce_thankyou_order_received_text', [ $this, 'suppress_default_thankyou_text' ], 99 );
        add_filter( 'render_block', [ $this, 'replace_block_thankyou_status' ], 20, 2 );
        add_filter( 'render_block_core/template-part', [ $this, 'strip_theme_chrome_template_parts' ], 20, 2 );
        add_filter( 'woocommerce_has_block_template', [ $this, 'prefer_classic_checkout_templates' ], 10, 2 );

        // Never send shoppers to the default WooCommerce product archive or the bare WP theme blog.
        add_filter( 'woocommerce_return_to_shop_redirect', [ $this, 'filter_shop_redirect' ] );
        add_filter( 'woocommerce_continue_shopping_redirect', [ $this, 'filter_shop_redirect' ] );
        add_action( 'template_redirect', [ $this, 'maybe_redirect_theme_pages_to_collection' ], 5 );
        add_action( 'admin_bar_menu', [ $this, 'retarget_admin_bar_site_home' ], 85 );
    }

    /**
     * Enqueue modern styling for WooCommerce checkout and cart pages.
     */
    public function enqueue_checkout_styles() {
        // Retained for backward compatibility without overriding theme styles
    }

    /**
     * Intercept the Design Studio return URL and add the verified design to the cart.
     *
     * Public GET params only identify the session. Price, store, product name, and
     * WooCommerce product id come exclusively from the Design Studio session API
     * after the access token is validated — never from query-string fallbacks.
     */
    public function intercept_design_return() {
        if ( ! isset( $_GET['odoo_design_session'], $_GET['odoo_design_token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- capability is the Design Studio session token, verified server-side below.
            return;
        }

        $session_id = absint( wp_unslash( $_GET['odoo_design_session'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $token      = sanitize_text_field( wp_unslash( $_GET['odoo_design_token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! $session_id || ! $token ) {
            return;
        }

        if ( ! function_exists( 'WC' ) || ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        $conn          = $this->get_odoo_connection();
        $odoo_base_url = $conn['base_url'];

        if ( ! $odoo_base_url ) {
            wc_add_notice(
                __( 'Design Studio URL is not configured. Open PrintIntegrator Product Design Connector → Sync and save the URL, then add the design to cart again.', 'printintegrator-sync' ),
                'error'
            );
            return;
        }

        $body = $this->fetch_odoo_session_data( $session_id, $token );
        if ( empty( $body['success'] ) ) {
            wc_add_notice(
                __( 'This design session could not be verified. Please return from Design Studio and try again.', 'printintegrator-sync' ),
                'error'
            );
            if ( function_exists( 'wc_get_cart_url' ) ) {
                wp_safe_redirect( wc_get_cart_url() );
                exit;
            }
            return;
        }

        // Trusted fields only — never prefer raw query args over the verified session payload.
        $raw_woo_id    = isset( $body['woo_product_id'] ) ? (string) $body['woo_product_id'] : '';
        $product_name  = sanitize_text_field( (string) ( $body['product_name'] ?? '' ) );
        $preview_url   = esc_url_raw( (string) ( $body['preview_url'] ?? '' ) );
        $custom_price  = floatval( $body['custom_price'] ?? 0 );
        $odoo_store_id = absint( $body['store_id'] ?? 0 );

        $product = $this->resolve_cart_product( $raw_woo_id, $product_name );
        if ( ! $product ) {
            wc_add_notice( __( 'Could not create a cart product for this design.', 'printintegrator-sync' ), 'error' );
            wp_safe_redirect( wc_get_cart_url() );
            exit;
        }
        $woo_product_id = $product->get_id();

        if ( $custom_price <= 0 ) {
            $custom_price = floatval( $product->get_price() );
        }
        if ( $custom_price <= 0 ) {
            wc_add_notice( __( 'Design Studio did not return a valid price for this design.', 'printintegrator-sync' ), 'error' );
            wp_safe_redirect( wc_get_cart_url() );
            exit;
        }

        if ( class_exists( 'StoreCanvas_Design_Preview' ) ) {
            $preview_url = StoreCanvas_Design_Preview::resolve_preview_url(
                (int) $session_id,
                (string) $token,
                (string) $preview_url
            );
        }

        $cart_item_data = array(
            'odoo_design_session' => $session_id,
            'odoo_design_token'   => $token,
            'odoo_preview_url'    => $preview_url,
            'odoo_custom_price'   => $custom_price,
            'odoo_store_id'       => $odoo_store_id,
            'odoo_product_name'   => $product_name ? $product_name : $product->get_name(),
            'unique_key'          => 'odoo_design_' . $session_id,
        );

        if ( null === WC()->cart ) {
            wc_load_cart();
        }

        foreach ( WC()->cart->get_cart() as $item ) {
            if ( intval( $item['odoo_design_session'] ?? 0 ) === $session_id ) {
                $this->remember_cart_store( $odoo_store_id ?: absint( $item['odoo_store_id'] ?? 0 ) );
                wp_safe_redirect( $this->get_cart_url_for_store( $odoo_store_id ?: absint( $item['odoo_store_id'] ?? 0 ) ) );
                exit;
            }
        }

        $this->remember_cart_store( $odoo_store_id );
        if ( $odoo_store_id ) {
            $this->purge_other_store_cart_items( $odoo_store_id );
        }

        $added = WC()->cart->add_to_cart( $woo_product_id, 1, 0, array(), $cart_item_data );
        if ( ! $added ) {
            wc_add_notice( __( 'WooCommerce could not add this customized product to the cart.', 'printintegrator-sync' ), 'error' );
        }

        wp_safe_redirect( $this->get_cart_url_for_store( $odoo_store_id ) );
        exit;
    }

    /**
     * Saved Design Studio connection, with a localhost fallback for this machine.
     *
     * @return array{base_url:string,db:string}
     */
    private function get_odoo_connection() {
        $opts = get_option( 'storecanvas_settings', array() );
        if ( ! is_array( $opts ) || empty( $opts['odoo_url'] ) ) {
            $legacy = get_option( 'odoo_wc_sync_settings', array() );
            if ( is_array( $legacy ) ) {
                $opts = $legacy;
            }
        }
        $url = isset( $opts['odoo_url'] ) ? untrailingslashit( (string) $opts['odoo_url'] ) : '';
        $db  = isset( $opts['odoo_db'] ) ? trim( (string) $opts['odoo_db'] ) : '';
        return array(
            'base_url' => $url,
            'db'       => $db,
        );
    }

    /**
     * Map Odoo/Woo ids (including mock_123) to a purchasable WooCommerce product.
     *
     * @param string $raw_id       ID from query or session.
     * @param string $product_name Display name from Design Studio.
     * @return WC_Product|false
     */
    private function resolve_cart_product( $raw_id, $product_name ) {
        $raw_id = trim( (string) $raw_id );
        if ( ctype_digit( $raw_id ) ) {
            $product = wc_get_product( (int) $raw_id );
            if ( $product && $product->is_purchasable() ) {
                return $product;
            }
        }

        $name = $product_name ? $product_name : __( 'Custom Personalized Product', 'printintegrator-sync' );
        $found = get_posts(
            array(
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'title'          => $name,
                'posts_per_page' => 1,
                'fields'         => 'ids',
            )
        );
        if ( ! empty( $found ) ) {
            $product = wc_get_product( (int) $found[0] );
            if ( $product ) {
                return $product;
            }
        }

        try {
            $new_prod = new WC_Product_Simple();
            $new_prod->set_name( $name );
            $new_prod->set_status( 'publish' );
            $new_prod->set_catalog_visibility( 'hidden' );
            $new_prod->set_regular_price( '45.00' );
            $new_prod->set_price( '45.00' );
            $new_prod->set_sold_individually( false );
            $new_prod->set_manage_stock( false );
            $new_prod->set_stock_status( 'instock' );
            $new_id = $new_prod->save();
            return $new_id ? wc_get_product( $new_id ) : false;
        } catch ( Exception $e ) {
            return false;
        }
    }

    /**
     * Cart page URL scoped to the active Odoo store when known.
     */
    private function get_cart_url_for_store( $store_id = 0 ) {
        $url = $this->force_plain_cart_url( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' ) );
        $store_id = absint( $store_id );
        if ( ! $store_id ) {
            return $url;
        }
        return add_query_arg( 'store_id', $store_id, $url );
    }

    /**
     * Build a working WooCommerce page URL without relying on Apache rewrites.
     *
     * @param string $page cart|checkout|shop.
     * @return string
     */
    private function get_plain_wc_page_url( $page ) {
        $page_id = function_exists( 'wc_get_page_id' ) ? absint( wc_get_page_id( $page ) ) : 0;
        if ( $page_id > 0 ) {
            return home_url( '/?page_id=' . $page_id );
        }
        return home_url( '/' );
    }

    /**
     * @param string $url Cart URL.
     * @return string
     */
    public function force_plain_cart_url( $url ) {
        return $this->get_plain_wc_page_url( 'cart' );
    }

    /**
     * @param string $url Checkout URL.
     * @return string
     */
    public function force_plain_checkout_url( $url ) {
        return $this->get_plain_wc_page_url( 'checkout' );
    }

    /**
     * @param string $url My Account URL.
     * @return string
     */
    public function force_plain_myaccount_url( $url ) {
        return $this->get_plain_wc_page_url( 'myaccount' );
    }

    /**
     * Pretty endpoints like /order-received/338/ 404 when Apache ignores .htaccess.
     *
     * @param string $url       Endpoint URL.
     * @param string $endpoint  Endpoint id.
     * @param string $value     Endpoint value (order id).
     * @param string $permalink Base permalink.
     * @return string
     */
    public function force_plain_endpoint_url( $url, $endpoint, $value, $permalink ) {
        if ( 'order-received' !== $endpoint ) {
            return $url;
        }
        $page_id = function_exists( 'wc_get_page_id' ) ? absint( wc_get_page_id( 'checkout' ) ) : 0;
        if ( ! $page_id ) {
            return $url;
        }
        return add_query_arg(
            array(
                'page_id'         => $page_id,
                'order-received'  => $value,
            ),
            home_url( '/' )
        );
    }

    /**
     * Thank-you page after Place order.
     *
     * @param string   $url   Order received URL.
     * @param WC_Order $order Order.
     * @return string
     */
    public function force_plain_order_received_url( $url, $order ) {
        $page_id = function_exists( 'wc_get_page_id' ) ? absint( wc_get_page_id( 'checkout' ) ) : 0;
        if ( ! $page_id || ! is_object( $order ) || ! is_callable( array( $order, 'get_id' ) ) ) {
            return $url;
        }
        $args = array(
            'page_id'        => $page_id,
            'order-received' => $order->get_id(),
            'key'            => $order->get_order_key(),
        );
        return add_query_arg( $args, home_url( '/' ) );
    }

    /**
     * Keep cart/checkout page links on ?page_id= when pretty permalinks 404.
     *
     * @param string $link    Page permalink.
     * @param int    $post_id Page ID.
     * @return string
     */
    public function force_plain_wc_page_link( $link, $post_id ) {
        $post_id = absint( $post_id );
        if ( ! $post_id || ! function_exists( 'wc_get_page_id' ) ) {
            return $link;
        }
        if ( $post_id === absint( wc_get_page_id( 'cart' ) ) ) {
            return $this->get_plain_wc_page_url( 'cart' );
        }
        if ( $post_id === absint( wc_get_page_id( 'checkout' ) ) ) {
            return $this->get_plain_wc_page_url( 'checkout' );
        }
        if ( $post_id === absint( wc_get_page_id( 'myaccount' ) ) ) {
            return $this->get_plain_wc_page_url( 'myaccount' );
        }
        return $link;
    }

    /**
     * Stop WordPress from redirecting ?page_id=144 to /cart/ (which 404s).
     *
     * @param string|false $redirect Redirect URL.
     * @param string       $request  Requested URL.
     * @return string|false
     */
    public function disable_canonical_for_wc_pages( $redirect, $request ) {
        if ( empty( $_GET['page_id'] ) || ! function_exists( 'wc_get_page_id' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return $redirect;
        }
        $page_id = absint( wp_unslash( $_GET['page_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $wc_pages = array_filter(
            array(
                absint( wc_get_page_id( 'cart' ) ),
                absint( wc_get_page_id( 'checkout' ) ),
                absint( wc_get_page_id( 'myaccount' ) ),
                absint( wc_get_page_id( 'shop' ) ),
            )
        );
        if ( in_array( $page_id, $wc_pages, true ) ) {
            return false;
        }
        return $redirect;
    }

    /**
     * Remember which Odoo store currently owns the WooCommerce cart.
     */
    private function remember_cart_store( $store_id ) {
        $store_id = absint( $store_id );
        if ( ! $store_id ) {
            return;
        }
        if ( function_exists( 'WC' ) && WC()->session ) {
            WC()->session->set( 'odoo_cart_store_id', $store_id );
        }
        if ( is_user_logged_in() ) {
            update_user_meta( get_current_user_id(), 'odoo_active_store_id', $store_id );
        }
    }

    /**
     * Current store for cart isolation.
     *
     * Never trusts a raw ?store_id= query arg for destructive cart changes —
     * that would let anyone purge another store's lines. Source of truth is
     * cart line metadata, then the WC session / user meta set when a verified
     * design was added.
     */
    private function get_active_cart_store_id() {
        $inferred     = 0;
        $best_session = 0;
        if ( function_exists( 'WC' ) && WC()->cart ) {
            foreach ( WC()->cart->get_cart() as $item ) {
                $sess  = absint( $item['odoo_design_session'] ?? 0 );
                $store = absint( $item['odoo_store_id'] ?? 0 );
                if ( ! $store ) {
                    continue;
                }
                if ( $sess >= $best_session ) {
                    $best_session = $sess;
                    $inferred     = $store;
                }
            }
        }

        if ( $inferred ) {
            return $inferred;
        }

        if ( function_exists( 'WC' ) && WC()->session ) {
            $session_store = absint( WC()->session->get( 'odoo_cart_store_id' ) );
            if ( $session_store ) {
                return $session_store;
            }
        }
        if ( is_user_logged_in() ) {
            return absint( get_user_meta( get_current_user_id(), 'odoo_active_store_id', true ) );
        }
        return 0;
    }

    /**
     * Backfill missing store tags on legacy cart lines via the Odoo session API.
     */
    private function backfill_missing_cart_store_ids() {
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
            return;
        }
        foreach ( WC()->cart->get_cart() as $key => $item ) {
            if ( ! empty( $item['odoo_store_id'] ) || empty( $item['odoo_design_session'] ) ) {
                continue;
            }
            $session_data = $this->fetch_odoo_session_data(
                absint( $item['odoo_design_session'] ),
                $item['odoo_design_token'] ?? ''
            );
            $store_id = absint( $session_data['store_id'] ?? 0 );
            if ( $store_id ) {
                WC()->cart->cart_contents[ $key ]['odoo_store_id'] = $store_id;
            }
        }
    }

    /**
     * Stable signature for the current cart contents (keys + store tags).
     */
    private function get_cart_isolation_signature() {
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
            return '';
        }
        $parts = [];
        foreach ( WC()->cart->get_cart() as $key => $item ) {
            $parts[] = $key . ':' . absint( $item['odoo_store_id'] ?? 0 );
        }
        return implode( '|', $parts );
    }

    /**
     * Drop cart lines that belong to a different Odoo store (or have no store tag).
     */
    private function purge_other_store_cart_items( $store_id ) {
        $store_id = absint( $store_id );
        if ( ! $store_id || ! function_exists( 'WC' ) || ! WC()->cart ) {
            return;
        }
        $remove_keys = [];
        foreach ( WC()->cart->get_cart() as $key => $item ) {
            $is_odoo_line = ! empty( $item['odoo_design_session'] ) || isset( $item['odoo_store_id'] );
            if ( ! $is_odoo_line ) {
                continue;
            }
            if ( absint( $item['odoo_store_id'] ?? 0 ) !== $store_id ) {
                $remove_keys[] = $key;
            }
        }
        foreach ( $remove_keys as $key ) {
            WC()->cart->remove_cart_item( $key );
        }
    }

    /**
     * Keep only the active store's products whenever the cart is loaded.
     */
    public function enforce_single_store_cart( $cart = null ) {
        if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
            return;
        }
        if ( ! function_exists( 'WC' ) ) {
            return;
        }
        if ( null === WC()->cart ) {
            wc_load_cart();
        }
        if ( ! WC()->cart ) {
            return;
        }

        $this->backfill_missing_cart_store_ids();
        $signature = $this->get_cart_isolation_signature();
        if ( $signature && $signature === $this->last_enforced_signature ) {
            return;
        }

        $store_id = $this->get_active_cart_store_id();
        if ( ! $store_id ) {
            return;
        }
        $this->remember_cart_store( $store_id );
        $this->purge_other_store_cart_items( $store_id );
        $this->last_enforced_signature = $this->get_cart_isolation_signature();
    }

    /**
     * Odoo connection settings for session price lookups.
     */
    private function get_odoo_settings() {
        $opts = get_option( 'storecanvas_settings', array() );
        if ( ! is_array( $opts ) ) {
            $opts = array();
        }
        return [
            'base_url'   => rtrim( $opts['odoo_url'] ?? '', '/' ),
            'db'         => $opts['odoo_db'] ?? '',
            'ssl_verify' => apply_filters( 'storecanvas_ssl_verify', true ),
        ];
    }

    /**
     * Fetch design session metadata from Odoo (cached per request).
     */
    private function fetch_odoo_session_data( $session_id, $token ) {
        if ( ! $session_id || ! $token ) {
            return [];
        }
        static $cache = [];
        $cache_key = absint( $session_id ) . '|' . $token;
        if ( isset( $cache[ $cache_key ] ) ) {
            return $cache[ $cache_key ];
        }
        $settings = $this->get_odoo_settings();
        $api_url  = sprintf(
            '%s/wordpress/design/session/%d?token=%s&db=%s',
            $settings['base_url'],
            absint( $session_id ),
            urlencode( $token ),
            urlencode( $settings['db'] )
        );
        $response = wp_remote_get( $api_url, [
            'timeout'   => 10,
            'headers'   => [ 'X-Odoo-Database' => $settings['db'] ],
            'sslverify' => $settings['ssl_verify'],
        ] );
        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            $cache[ $cache_key ] = [];
            return [];
        }
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $body['success'] ) ) {
            $cache[ $cache_key ] = [];
            return [];
        }
        $cache[ $cache_key ] = $body;
        return $body;
    }

    /**
     * Fetch the resolved cart price from Odoo for a design session.
     */
    private function fetch_odoo_session_price( $session_id, $token ) {
        $body = $this->fetch_odoo_session_data( $session_id, $token );
        return floatval( $body['custom_price'] ?? 0 );
    }

    /**
     * Set dynamic price for customized design cart items.
     */
    public function calculate_custom_cart_price( $cart ) {
        if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;

        foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
            $session_id = $cart_item['odoo_design_session'] ?? 0;
            if ( ! $session_id ) {
                continue;
            }
            $token = $cart_item['odoo_design_token'] ?? '';
            $price = $this->fetch_odoo_session_price( $session_id, $token );
            if ( ! $price ) {
                $price = floatval( $cart_item['odoo_custom_price'] ?? 0 );
            }
            if ( ! $price || $price <= 0 || $price == 29.99 ) {
                $price = floatval( $cart_item['data']->get_regular_price() );
            }
            if ( ! $price || $price <= 0 || $price == 29.99 ) {
                $price = 45.00;
            }
            $cart_item['data']->set_price( $price );
        }
    }

    /**
     * Display Design ID in the cart.
     */
    public function display_design_metadata( $item_data, $cart_item ) {
        $session_id = $cart_item['odoo_design_session'] ?? $cart_item['odoo_design_id'] ?? $cart_item['design_id'] ?? 0;
        if ( $session_id ) {
            $item_data[] = [
                'key'   => __( 'Custom Design ID', 'printintegrator-sync' ),
                'value' => '#' . $session_id
            ];
        }
        return $item_data;
    }

    public function display_design_product_name( $name, $cart_item, $cart_item_key ) {
        $custom_name = $cart_item['odoo_product_name'] ?? '';
        if ( $custom_name ) {
            return esc_html( $custom_name );
        }
        return $name;
    }

    /**
     * Replace cart thumbnail with custom preview image.
     */
    public function replace_cart_thumbnail( $thumbnail, $cart_item, $cart_item_key ) {
        $session_id    = $cart_item['odoo_design_session'] ?? $cart_item['odoo_design_id'] ?? $cart_item['design_id'] ?? 0;
        $token         = $cart_item['odoo_design_token'] ?? $cart_item['access_token'] ?? '';
        $opts          = get_option( 'storecanvas_settings', [] );
        $odoo_base_url = rtrim( $opts['odoo_url'] ?? '', '/' );
        $odoo_db       = $opts['odoo_db'] ?? '';

        $fallback_src = wc_placeholder_img_src( 'woocommerce_thumbnail' );

        if ( $session_id ) {
            $image_url = sprintf(
                '%s/wordpress/preview/%d/image?db=%s',
                $odoo_base_url,
                $session_id,
                urlencode( $odoo_db )
            );
            if ( ! empty( $token ) ) {
                $image_url .= '&token=' . urlencode( $token );
            }

            return sprintf(
                '<img src="%s" data-fallback="%s" class="attachment-woocommerce_thumbnail size-woocommerce_thumbnail" alt="%s" style="width: 75px; height: 75px; object-fit: cover; border-radius: 8px; border: 1px solid #e2e8f0; display: inline-block; vertical-align: middle;" onerror="this.onerror=null;this.src=this.dataset.fallback;" />',
                esc_url( $image_url ),
                esc_url( $fallback_src ),
                esc_attr__( 'Custom Design Preview', 'printintegrator-sync' )
            );
        }

        $preview_url = $cart_item['odoo_preview_url'] ?? '';
        if ( ! empty( $preview_url ) ) {
            if ( strpos( $preview_url, 'http://' ) !== 0 && strpos( $preview_url, 'https://' ) !== 0 ) {
                $preview_url = $odoo_base_url . '/' . ltrim( $preview_url, '/' );
            }
            if ( strpos( $preview_url, '/wordpress/preview/' ) !== false && strpos( $preview_url, '/image' ) === false ) {
                $preview_url = preg_replace( '#/wordpress/preview/(\d+)#', '/wordpress/preview/$1/image', $preview_url );
            }
            return sprintf(
                '<img src="%s" data-fallback="%s" class="attachment-woocommerce_thumbnail size-woocommerce_thumbnail" alt="%s" style="width: 75px; height: 75px; object-fit: cover; border-radius: 8px; border: 1px solid #e2e8f0; display: inline-block; vertical-align: middle;" onerror="this.onerror=null;this.src=this.dataset.fallback;" />',
                esc_url( $preview_url ),
                esc_url( $fallback_src ),
                esc_attr__( 'Custom Design Preview', 'printintegrator-sync' )
            );
        }

        return $thumbnail;
    }

    /**
     * Save the design metadata to the order permanently.
     */
    public function save_design_to_order( $item, $cart_item_key, $values, $order ) {
        $session_id = $values['odoo_design_session'] ?? $values['odoo_design_id'] ?? $values['design_id'] ?? 0;
        if ( $session_id ) {
            $item->add_meta_data( '_odoo_design_session', $session_id );
            $item->add_meta_data( '_odoo_design_token', $values['odoo_design_token'] ?? '' );
            $item->add_meta_data( '_odoo_preview_url', $values['odoo_preview_url'] ?? '' );
            $item->add_meta_data( __( 'Custom Design ID', 'printintegrator-sync' ), '#' . $session_id );
        }
        $store_id = absint( $values['odoo_store_id'] ?? 0 );
        if ( $store_id ) {
            $item->add_meta_data( '_odoo_store_id', $store_id );
            if ( $order && ! $order->get_meta( '_odoo_store_id' ) ) {
                $order->update_meta_data( '_odoo_store_id', $store_id );
            }
        }
    }

    /**
     * Push a placed WooCommerce order into Odoo with design sessions attached.
     */
    public function push_order_to_odoo( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }
        $opts          = get_option( 'storecanvas_settings', [] );
        $odoo_base_url = rtrim( $opts['odoo_url'] ?? '', '/' );
        $odoo_db       = ! empty( $opts['odoo_db'] ) ? $opts['odoo_db'] : '';
        if ( ! $odoo_base_url ) {
            return;
        }

        $store_id = absint( $order->get_meta( '_odoo_store_id' ) );
        $line_items = [];
        foreach ( $order->get_items() as $item ) {
            $item_store = absint( $item->get_meta( '_odoo_store_id' ) );
            if ( ! $store_id && $item_store ) {
                $store_id = $item_store;
            }
            $qty   = max( 1, (float) $item->get_quantity() );
            $total = (float) $item->get_total();
            $line_items[] = [
                'id'                 => $item->get_id(),
                'product_id'         => $item->get_product_id(),
                'name'               => $item->get_name(),
                'quantity'           => $qty,
                'price'              => $qty ? $total / $qty : $total,
                'total'              => $total,
                'odoo_design_session'=> $item->get_meta( '_odoo_design_session' ),
                'odoo_design_token'  => $item->get_meta( '_odoo_design_token' ),
                'odoo_preview_url'   => $item->get_meta( '_odoo_preview_url' ),
                'odoo_store_id'      => $item_store,
                'meta_data'          => [
                    [ 'key' => '_odoo_design_session', 'value' => $item->get_meta( '_odoo_design_session' ) ],
                    [ 'key' => '_odoo_design_token', 'value' => $item->get_meta( '_odoo_design_token' ) ],
                    [ 'key' => '_odoo_preview_url', 'value' => $item->get_meta( '_odoo_preview_url' ) ],
                    [ 'key' => '_odoo_store_id', 'value' => $item_store ],
                ],
            ];
        }
        if ( ! $store_id ) {
            $store_id = absint( storecanvas_get_store_id( ) );
        }
        if ( ! $store_id ) {
            return;
        }

        $billing = [
            'first_name' => $order->get_billing_first_name(),
            'last_name'  => $order->get_billing_last_name(),
            'email'      => $order->get_billing_email(),
            'phone'      => $order->get_billing_phone(),
            'address_1'  => $order->get_billing_address_1(),
            'city'       => $order->get_billing_city(),
            'postcode'   => $order->get_billing_postcode(),
        ];
        $payload = [
            'store_id' => $store_id,
            'order'    => [
                'id'         => $order->get_id(),
                'number'     => $order->get_order_number(),
                'status'     => $order->get_status(),
                'currency'   => $order->get_currency(),
                'total'      => $order->get_total(),
                'billing'    => $billing,
                'line_items' => $line_items,
                'store_id'   => $store_id,
            ],
        ];

        $api_url = sprintf(
            '%s/wordpress/order/sync?db=%s',
            $odoo_base_url,
            rawurlencode( $odoo_db )
        );
        $response = wp_remote_post( $api_url, [
            'timeout'   => 20,
            'headers'   => [
                'Content-Type'    => 'application/json',
                'X-Odoo-Database' => $odoo_db,
            ],
            'body'      => wp_json_encode( $payload ),
            'sslverify' => apply_filters( 'storecanvas_ssl_verify', true ),
        ] );
        if ( is_wp_error( $response ) ) {
            $order->add_order_note( 'Odoo order sync failed: ' . $response->get_error_message() );
            return;
        }
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! empty( $body['success'] ) ) {
            $order->update_meta_data( '_odoo_sale_order_id', $body['sale_order_id'] ?? '' );
            $order->update_meta_data( '_odoo_sale_order_name', $body['sale_order_name'] ?? '' );
            $order->save();
            $order->add_order_note(
                sprintf(
                    'Synced to Odoo as %s.',
                    $body['sale_order_name'] ?? ( '#' . ( $body['sale_order_id'] ?? '' ) )
                )
            );
        } else {
            $order->add_order_note( 'Odoo order sync failed: ' . ( $body['error'] ?? 'unknown error' ) );
        }
    }

    /**
     * Odoo base URL and current store id for cart / checkout / thank-you links.
     */
    private function get_odoo_context( $order = null ) {
        $opts          = get_option( 'storecanvas_settings', [] );
        $odoo_base_url = rtrim( $opts['odoo_url'] ?? '', '/' );
        $store_id      = absint( storecanvas_get_store_id( ) ?: ( $opts['store_id'] ?? 0 ) );

        if ( $order instanceof WC_Order ) {
            $from_order = absint( $order->get_meta( '_odoo_store_id' ) );
            if ( $from_order ) {
                $store_id = $from_order;
            } else {
                foreach ( $order->get_items() as $item ) {
                    $item_store = absint( $item->get_meta( '_odoo_store_id' ) );
                    if ( $item_store ) {
                        $store_id = $item_store;
                        break;
                    }
                }
            }
        } else {
            $active = $this->get_active_cart_store_id();
            if ( $active ) {
                $store_id = $active;
            }
        }

        return [ $odoo_base_url, $store_id ];
    }

    /**
     * Odoo collection page for the active store (not the WC shop archive).
     */
    private function get_collection_url( $order = null ) {
        list( $odoo_base_url, $store_id ) = $this->get_odoo_context( $order );
        if ( $odoo_base_url && $store_id ) {
            return sprintf( '%s/wordpress/shop?store_id=%d', $odoo_base_url, $store_id );
        }
        return '';
    }

    /**
     * WooCommerce "Return to shop" / "Continue shopping" → Odoo collection.
     */
    public function filter_shop_redirect( $url ) {
        $collection = $this->get_collection_url();
        return $collection ?: $url;
    }

    /**
     * Redirect bare WordPress theme pages (blog home, Sample Page, shop archive, etc.)
     * to the Odoo collection — never show the default theme UI in any panel.
     */
    public function maybe_redirect_theme_pages_to_collection() {
        if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return;
        }
        if ( ! empty( $_GET['odoo_design_session'] ) || ! empty( $_GET['odoo_design_token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        if ( ! empty( $_GET['storecanvas_design_preview'] ) || ! empty( $_GET['pi_design_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        // Pretty WC paths 404 when Apache ignores .htaccess — bounce to ?page_id=.
        if ( $this->maybe_fix_pretty_wc_path() ) {
            return;
        }
        if ( $this->is_allowed_storefront_request() ) {
            return;
        }
        if ( ! $this->should_hide_theme_page() ) {
            return;
        }
        $collection = $this->get_collection_url();
        if ( ! $collection ) {
            return;
        }
        wp_safe_redirect( $collection );
        exit;
    }

    /**
     * Map /cart/, /checkout/, /my-account/, /shop/ → working query URLs or collection.
     *
     * @return bool True when a redirect was issued.
     */
    private function maybe_fix_pretty_wc_path() {
        if ( ! function_exists( 'wc_get_page_id' ) ) {
            return false;
        }
        $path = trim( (string) wp_parse_url( home_url( add_query_arg( array() ) ), PHP_URL_PATH ), '/' );
        $home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
        if ( $home && 0 === strpos( $path, $home . '/' ) ) {
            $path = substr( $path, strlen( $home ) + 1 );
        } elseif ( $home && $path === $home ) {
            $path = '';
        }
        $path = strtolower( trim( $path, '/' ) );
        $map  = array(
            'cart'       => 'cart',
            'checkout'   => 'checkout',
            'my-account' => 'myaccount',
        );
        foreach ( $map as $slug => $page ) {
            if ( $path === $slug || 0 === strpos( $path, $slug . '/' ) ) {
                wp_safe_redirect( $this->get_plain_wc_page_url( $page ) );
                exit;
            }
        }
        if ( 'shop' === $path || 0 === strpos( $path, 'shop/' ) ) {
            $collection = $this->get_collection_url();
            if ( $collection ) {
                wp_safe_redirect( $collection );
                exit;
            }
        }
        return false;
    }

    /**
     * Cart / checkout / account / order-received stay on WordPress.
     */
    private function is_allowed_storefront_request() {
        if ( ! function_exists( 'is_cart' ) ) {
            return false;
        }
        if ( is_cart() || is_checkout() || is_account_page() ) {
            return true;
        }
        if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) {
            return true;
        }
        $page_id = absint( get_queried_object_id() );
        if ( ! $page_id ) {
            return false;
        }
        $wc_pages = array_filter(
            array_map(
                'absint',
                array(
                    get_option( 'woocommerce_cart_page_id' ),
                    get_option( 'woocommerce_checkout_page_id' ),
                    get_option( 'woocommerce_myaccount_page_id' ),
                )
            )
        );
        return in_array( $page_id, $wc_pages, true );
    }

    /**
     * Pages that would render the cheap default theme blog/layout.
     */
    private function should_hide_theme_page() {
        if ( is_front_page() || is_home() ) {
            return true;
        }
        if ( function_exists( 'is_shop' ) && is_shop() ) {
            return true;
        }
        if ( function_exists( 'is_product' ) && is_product() ) {
            return true;
        }
        if ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
            return true;
        }
        if ( is_singular( 'post' ) || is_singular( 'page' ) ) {
            return true;
        }
        if ( is_archive() || is_search() ) {
            return true;
        }
        return false;
    }

    /**
     * Point the admin-bar site name at the storefront collection, not the WP blog home.
     *
     * @param WP_Admin_Bar $wp_admin_bar Admin bar.
     */
    public function retarget_admin_bar_site_home( $wp_admin_bar ) {
        $collection = $this->get_collection_url();
        if ( ! $collection ) {
            return;
        }
        $node = $wp_admin_bar->get_node( 'site-name' );
        if ( $node ) {
            $node->href = $collection;
            $wp_admin_bar->add_node( $node );
        }
        $view = $wp_admin_bar->get_node( 'view-site' );
        if ( $view ) {
            $view->href = $collection;
            $wp_admin_bar->add_node( $view );
        }
    }

    private function get_design_studio_url( $order = null ) {
        list( $odoo_base_url, $store_id ) = $this->get_odoo_context( $order );
        if ( $odoo_base_url && $store_id ) {
            return sprintf( '%s/design-studio/products?store_id=%d', $odoo_base_url, $store_id );
        }
        return $odoo_base_url ? ( $odoo_base_url . '/design-studio/products' ) : home_url( '/' );
    }

    private function get_add_product_url() {
        return $this->get_collection_url();
    }

    /**
     * Whether the current request is a cart / checkout / thank-you view.
     */
    private function is_storefront_view() {
        if ( ! function_exists( 'is_cart' ) ) {
            return false;
        }
        return is_cart() || is_checkout() || ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) );
    }

    public function enqueue_storefront_styles() {
        if ( ! $this->is_storefront_view() ) {
            return;
        }
        wp_enqueue_style(
            'storecanvas-storefront',
            STORECANVAS_PLUGIN_URL . 'assets/css/storecanvas-storefront.css',
            [],
            defined( 'STORECANVAS_VERSION' ) ? STORECANVAS_VERSION : '1.2.0'
        );
    }

    /**
     * @param string[] $classes Body classes.
     * @return string[]
     */
    public function storefront_body_class( $classes ) {
        if ( $this->is_storefront_view() ) {
            $classes[] = 'storecanvas-storefront';
        }
        return $classes;
    }

    /**
     * Collection-style top bar — replaces the cheap theme header on storefront pages.
     */
    public function render_storefront_chrome() {
        if ( ! $this->is_storefront_view() ) {
            return;
        }
        $collection = $this->get_collection_url();
        $studio     = $this->get_design_studio_url();
        $cart_url   = $this->force_plain_cart_url( '' );
        $home       = $collection ?: home_url( '/' );
        $mark       = function_exists( 'mb_substr' ) ? mb_substr( get_bloginfo( 'name' ), 0, 1 ) : substr( get_bloginfo( 'name' ), 0, 1 );

        echo '<header class="sc-site-header"><div class="sc-header-inner">';
        printf(
            '<a class="sc-brand" href="%1$s"><span class="sc-brand-mark">%2$s</span><span class="sc-brand-name">%3$s</span></a>',
            esc_url( $home ),
            esc_html( strtoupper( $mark ?: 'S' ) ),
            esc_html( get_bloginfo( 'name' ) ?: 'PrintIntegrator Product Design Connector' )
        );
        echo '<nav class="sc-nav" aria-label="' . esc_attr__( 'Storefront', 'printintegrator-sync' ) . '">';
        if ( $collection ) {
            printf( '<a href="%s"%s>%s</a>', esc_url( $collection ), is_cart() || is_checkout() ? '' : ' class="is-active"', esc_html__( 'Collection', 'printintegrator-sync' ) );
        }
        printf( '<a href="%s"%s>%s</a>', esc_url( $cart_url ), is_cart() ? ' class="is-active"' : '', esc_html__( 'Cart', 'printintegrator-sync' ) );
        if ( $studio ) {
            printf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( $studio ), esc_html__( 'Design Studio', 'printintegrator-sync' ) );
        }
        echo '</nav></div></header>';
    }

    /**
     * Hide WooCommerce’s default thank-you sentence — we render our own.
     *
     * @param string $text Default text.
     * @return string
     */
    public function suppress_default_thankyou_text( $text ) {
        return '';
    }

    /**
     * Prefer classic cart/checkout/thank-you so StoreCanvas chrome + hooks apply.
     *
     * @param bool   $has      Whether a block template exists.
     * @param string $template Template slug.
     * @return bool
     */
    public function prefer_classic_checkout_templates( $has, $template ) {
        if ( in_array( (string) $template, array( 'cart', 'checkout', 'order-confirmation' ), true ) ) {
            return false;
        }
        return $has;
    }

    /**
     * Drop theme header/footer template parts on cart / checkout / thank-you.
     *
     * @param string $content Block HTML.
     * @param array  $block   Parsed block.
     * @return string
     */
    public function strip_theme_chrome_template_parts( $content, $block ) {
        if ( ! $this->is_storefront_view() ) {
            return $content;
        }
        $area = isset( $block['attrs']['area'] ) ? (string) $block['attrs']['area'] : '';
        $slug = isset( $block['attrs']['slug'] ) ? (string) $block['attrs']['slug'] : '';
        if ( in_array( $area, array( 'header', 'footer' ), true ) || in_array( $slug, array( 'header', 'footer' ), true ) ) {
            return '';
        }
        return $content;
    }

    /**
     * Block-theme order confirmation — swap the status block for our collection-style panel.
     *
     * @param string $content Block HTML.
     * @param array  $block   Parsed block.
     * @return string
     */
    public function replace_block_thankyou_status( $content, $block ) {
        $name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
        if ( 'woocommerce/order-confirmation-status-description' === $name ) {
            return '';
        }
        if ( 'woocommerce/order-confirmation-status' !== $name ) {
            return $content;
        }
        $order_id = absint( $_GET['order-received'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! $order_id && ! empty( $block['attrs']['orderId'] ) ) {
            $order_id = absint( $block['attrs']['orderId'] );
        }
        ob_start();
        $this->render_thankyou_actions( $order_id );
        return (string) ob_get_clean();
    }

    public function render_cart_header() {
        $collection_url = $this->get_collection_url();
        echo '<div class="pi-page-header"><h1>' . esc_html__( 'Your cart', 'printintegrator-sync' ) . '</h1>';
        echo '<p>' . esc_html__( 'Review your customized products before checkout.', 'printintegrator-sync' ) . '</p>';
        if ( $collection_url ) {
            printf(
                '<p class="pi-back-to-collection"><a href="%s">%s</a></p>',
                esc_url( $collection_url ),
                esc_html__( '← Return to collection', 'printintegrator-sync' )
            );
        }
        echo '</div>';
    }

    public function render_checkout_header() {
        echo '<div class="pi-page-header"><h1>' . esc_html__( 'Secure checkout', 'printintegrator-sync' ) . '</h1>';
        echo '<p>' . esc_html__( 'Enter your details to complete this order.', 'printintegrator-sync' ) . '</p>';
        echo '<div class="pi-checkout-steps">';
        echo '<span>' . esc_html__( '1. Cart', 'printintegrator-sync' ) . '</span>';
        echo '<span class="is-active">' . esc_html__( '2. Details & payment', 'printintegrator-sync' ) . '</span>';
        echo '<span>' . esc_html__( '3. Confirmation', 'printintegrator-sync' ) . '</span>';
        echo '</div></div>';
    }

    public function render_add_product_button() {
        printf(
            '<a class="button pi-add-product-btn" href="%s">%s</a>',
            esc_url( $this->get_add_product_url() ),
            esc_html__( 'Add another product', 'printintegrator-sync' )
        );
    }

    /**
     * Empty cart still shows confirmed Design Studio orders for this store.
     */
    public function render_empty_cart_confirmed_orders() {
        // Session / remembered store only — do not trust ?store_id= for listing.
        $store_id = $this->get_active_cart_store_id();
        if ( ! $store_id ) {
            return;
        }

        $orders = $this->get_confirmed_orders_for_store( $store_id, 8 );
        if ( empty( $orders ) ) {
            return;
        }

        $opts     = get_option( 'storecanvas_settings', array() );
        $odoo_url = is_array( $opts ) ? rtrim( (string) ( $opts['odoo_url'] ?? '' ), '/' ) : '';
        $orders_url = $odoo_url
            ? sprintf( '%s/design-studio/orders?store_id=%d', $odoo_url, $store_id )
            : '';

        echo '<div class="pi-confirmed-orders">';
        echo '<div class="pi-confirmed-orders-head">';
        echo '<h2>' . esc_html__( 'Confirmed orders', 'printintegrator-sync' ) . '</h2>';
        echo '<p>' . esc_html__( 'Your shopping cart is empty, but these checkouts are already confirmed.', 'printintegrator-sync' ) . '</p>';
        echo '</div><div class="pi-confirmed-orders-list">';

        foreach ( $orders as $order ) {
            $thankyou = $order->get_checkout_order_received_url();
            $status   = $order->get_status();
            printf(
                '<a class="pi-confirmed-order" href="%1$s"><span class="pi-confirmed-order-main"><strong>%2$s</strong><em>%3$s</em></span><span class="pi-confirmed-order-side"><span class="pi-confirmed-order-status">%4$s</span><strong>%5$s</strong></span></a>',
                esc_url( $thankyou ),
                esc_html( sprintf( /* translators: %s: order number */ __( 'Order #%s', 'printintegrator-sync' ), $order->get_order_number() ) ),
                esc_html( $order->get_date_created() ? $order->get_date_created()->date_i18n( 'M j, Y' ) : '' ),
                esc_html( wc_get_order_status_name( $status ) ),
                wp_kses_post( $order->get_formatted_order_total() )
            );
        }

        echo '</div>';
        if ( $orders_url ) {
            printf(
                '<p class="pi-confirmed-orders-all"><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>',
                esc_url( $orders_url ),
                esc_html__( 'Open all orders in Design Studio', 'printintegrator-sync' )
            );
        }
        echo '</div>';
    }

    /**
     * @param int $store_id Store id.
     * @param int $limit    Max rows.
     * @return WC_Order[]
     */
    private function get_confirmed_orders_for_store( $store_id, $limit = 8 ) {
        if ( ! function_exists( 'wc_get_orders' ) ) {
            return array();
        }
        $store_id = absint( $store_id );
        $limit    = max( 1, absint( $limit ) );
        $orders   = wc_get_orders(
            array(
                'limit'      => 30,
                'orderby'    => 'date',
                'order'      => 'DESC',
                'status'     => array( 'processing', 'completed', 'on-hold' ),
                'return'     => 'objects',
            )
        );
        $matched = array();
        foreach ( $orders as $order ) {
            $order_store = absint( $order->get_meta( '_odoo_store_id' ) );
            if ( ! $order_store ) {
                foreach ( $order->get_items() as $item ) {
                    $order_store = absint( $item->get_meta( '_odoo_store_id' ) );
                    if ( $order_store ) {
                        break;
                    }
                }
            }
            if ( $order_store === $store_id ) {
                $matched[] = $order;
            }
            if ( count( $matched ) >= $limit ) {
                break;
            }
        }
        return $matched;
    }

    public function render_thankyou_actions( $order_id ) {
        if ( $this->thankyou_rendered ) {
            return;
        }
        $this->thankyou_rendered = true;

        $order = $order_id ? wc_get_order( $order_id ) : false;
        $collection_url = $this->get_collection_url( $order );
        $studio_url     = $this->get_design_studio_url( $order );
        $order_no       = $order ? $order->get_order_number() : '';

        echo '<div class="pi-thankyou">';
        echo '<p class="pi-thankyou-kicker">' . esc_html__( 'Print studio', 'printintegrator-sync' ) . '</p>';
        echo '<h2>' . esc_html__( 'Order confirmed', 'printintegrator-sync' ) . '</h2>';
        if ( $order_no ) {
            echo '<p>' . esc_html(
                sprintf(
                    /* translators: %s: order number */
                    __( 'Thank you — order #%s is confirmed and synced to Design Studio. Your customized pieces are ready for fulfillment.', 'printintegrator-sync' ),
                    $order_no
                )
            ) . '</p>';
        } else {
            echo '<p>' . esc_html__( 'Thank you — your customized order is confirmed and synced to Design Studio.', 'printintegrator-sync' ) . '</p>';
        }
        echo '<div class="pi-thankyou-actions">';
        if ( $collection_url ) {
            printf(
                '<a class="pi-action-btn sc-btn-dark" href="%s">%s</a>',
                esc_url( $collection_url ),
                esc_html__( 'Back to collection', 'printintegrator-sync' )
            );
        }
        if ( $studio_url ) {
            printf(
                '<a class="pi-action-btn is-secondary sc-btn-outline" href="%s">%s</a>',
                esc_url( $studio_url ),
                esc_html__( 'Open Design Studio', 'printintegrator-sync' )
            );
        }
        echo '</div></div>';
    }
}
