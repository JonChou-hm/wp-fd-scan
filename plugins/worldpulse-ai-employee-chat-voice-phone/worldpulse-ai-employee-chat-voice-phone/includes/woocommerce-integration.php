<?php
/**
 * WooCommerce Integration Module
 * 
 * Provides ChatAgentix chatbot with access to WooCommerce product data,
 * cart management, and customer interactions.
 * 
 * @package ChatAgentix
 * @since 1.1.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ChatAI_WooCommerce_Integration {
    
    /**
     * Constructor
     */
    public function __construct() {
        // Only initialize if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            return;
        }
        
        // Register REST API endpoints for chatbot access
        add_action('rest_api_init', array($this, 'register_rest_routes'));
        
        // Add chatbot context data to pages
        add_action('wp_footer', array($this, 'inject_woocommerce_context'), 5);

        // Tell ChatAgentix when products or stock change so the agent's
        // catalog re-syncs within minutes instead of waiting for the next
        // scheduled sync. Sends only the public agent ID, no store data.
        add_action('woocommerce_new_product', array($this, 'notify_catalog_changed'));
        add_action('woocommerce_update_product', array($this, 'notify_catalog_changed'));
        add_action('woocommerce_product_set_stock', array($this, 'notify_catalog_changed'));
        add_action('woocommerce_variation_set_stock', array($this, 'notify_catalog_changed'));
        add_action('woocommerce_product_set_stock_status', array($this, 'notify_catalog_changed'));
        add_action('woocommerce_trash_product', array($this, 'notify_catalog_changed'));
        add_action('woocommerce_delete_product', array($this, 'notify_catalog_changed'));
    }

    /**
     * Non-blocking "catalog changed" ping, at most once per 5 minutes.
     */
    public function notify_catalog_changed() {
        if (get_transient('chatai_catalog_ping')) {
            return;
        }
        $settings = function_exists('chatai_widget_settings') ? chatai_widget_settings() : array();
        $widget_id = isset($settings['widget_id']) ? $settings['widget_id'] : '';
        if (!function_exists('chatai_valid_widget_id') || !chatai_valid_widget_id($widget_id)) {
            return;
        }
        set_transient('chatai_catalog_ping', 1, 5 * MINUTE_IN_SECONDS);
        wp_safe_remote_post('https://chatagentix.com/api/public/catalog/' . rawurlencode($widget_id) . '/changed', array(
            'timeout' => 3,
            'blocking' => false,
        ));
    }
    
    /**
     * Register custom REST API endpoints for chatbot
     */
    public function register_rest_routes() {
        // Product search endpoint
        register_rest_route('chatai/v1', '/products/search', array(
            'methods' => 'GET',
            'callback' => array($this, 'search_products'),
            'permission_callback' => array($this, 'public_products_allowed'),
        ));
        
        // Get product by ID
        register_rest_route('chatai/v1', '/products/(?P<id>\d+)', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_product'),
            'permission_callback' => array($this, 'public_products_allowed'),
        ));
        
        // Get cart contents (session/customer scoped — requires a valid REST
        // nonce so it cannot be read cross-site/CSRF style).
        register_rest_route('chatai/v1', '/cart', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_cart'),
            'permission_callback' => array($this, 'verify_rest_nonce'),
        ));
        
        // Add to cart (state-changing — requires a valid REST nonce).
        register_rest_route('chatai/v1', '/cart/add', array(
            'methods' => 'POST',
            'callback' => array($this, 'add_to_cart'),
            'permission_callback' => array($this, 'verify_rest_nonce'),
        ));
        
        // Get categories
        register_rest_route('chatai/v1', '/categories', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_categories'),
            'permission_callback' => array($this, 'public_products_allowed'),
        ));
    }
    
    /**
     * Verify the WordPress REST cookie nonce.
     *
     * The cart endpoints operate on the visitor's own WooCommerce session, so
     * they must be called same-origin by the embedded widget with a valid
     * `wp_rest` nonce (exposed via window.chatagentixWooCommerce.restNonce).
     * This blocks unauthenticated cross-site reads/writes of the cart.
     */
    public function public_products_allowed() {
        $settings = chatai_widget_settings();
        return !empty($settings['enabled']) && chatai_valid_widget_id($settings['widget_id']);
    }

    public function verify_rest_nonce($request) {
        if (!$this->public_products_allowed()) {
            return false;
        }
        // WordPress guest nonces share user ID 0; a nonce alone is NOT a
        // customer identity. Reject browser cross-origin/cart requests too.
        $origin = $request->get_header('Origin');
        if ($request->get_header('Sec-Fetch-Site') === 'cross-site') {
            return false;
        }
        if ($origin) {
            $site = wp_parse_url(home_url());
            $source = wp_parse_url($origin);
            if (!$source || !isset($source['scheme'], $source['host']) ||
                $source['scheme'] !== $site['scheme'] || $source['host'] !== $site['host'] ||
                ($source['port'] ?? null) !== ($site['port'] ?? null)) {
                return false;
            }
        }
        $nonce = $request->get_header('X-WP-Nonce');
        if (!$nonce) {
            $nonce = $request->get_param('_wpnonce');
        }
        return (bool) wp_verify_nonce($nonce, 'wp_rest');
    }

    private function public_product($product) {
        return $product && $product->get_status() === 'publish' && $product->is_visible()
            && !post_password_required($product->get_id());
    }

    private function ensure_cart() {
        if (!WC()->cart && function_exists('wc_load_cart')) {
            wc_load_cart();
        }
        if (!WC()->cart) {
            return new WP_Error('cart_unavailable', 'Cart is unavailable.', array('status' => 503));
        }
        return WC()->cart;
    }

    /**
     * Search products by keyword
     */
    public function search_products($request) {
        $query = sanitize_text_field((string) $request->get_param('q'));
        $limit = (int) ($request->get_param('limit') ?: 10);
        $limit = max(1, min(50, $limit));
        
        $args = array(
            'post_type' => 'product',
            'posts_per_page' => $limit,
            's' => $query,
            'post_status' => 'publish',
        );
        
        $products = new WP_Query($args);
        $results = array();
        
        foreach ($products->posts as $post) {
            $product = wc_get_product($post->ID);
            if ($this->public_product($product)) {
                $results[] = $this->format_product_data($product);
            }
        }
        
        return rest_ensure_response($results);
    }
    
    /**
     * Get single product details
     */
    public function get_product($request) {
        $product_id = $request['id'];
        $product = wc_get_product($product_id);
        
        if (!$this->public_product($product)) {
            return new WP_Error('product_not_found', 'Product not found', array('status' => 404));
        }
        
        return rest_ensure_response($this->format_product_data($product));
    }
    
    /**
     * Get cart contents
     */
    public function get_cart($request) {
        $cart = $this->ensure_cart();
        if (is_wp_error($cart)) {
            return $cart;
        }
        
        $items = array();
        foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
            $product = $cart_item['data'];
            $items[] = array(
                'key' => $cart_item_key,
                'product_id' => $cart_item['product_id'],
                'name' => $product->get_name(),
                'variation' => $product->is_type('variation') ? wc_get_formatted_variation($product, true, false, false) : '',
                'quantity' => $cart_item['quantity'],
                'price' => $product->get_price(),
                'subtotal' => $cart_item['line_subtotal'],
                'image' => wp_get_attachment_url($product->get_image_id()),
            );
        }
        
        return rest_ensure_response(array(
            'items' => $items,
            'total' => $cart->get_cart_total(),
            'count' => $cart->get_cart_contents_count(),
            'subtotal' => $cart->get_cart_subtotal(),
            'cart_url' => wc_get_cart_url(),
            'checkout_url' => wc_get_checkout_url(),
        ));
    }
    
    /**
     * Add product to cart
     */
    public function add_to_cart($request) {
        $product_id = (int) $request->get_param('product_id');
        $quantity = filter_var($request->get_param('quantity') ?? 1, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
        if ($quantity === false) {
            return new WP_Error('invalid_quantity', 'Quantity must be a positive integer.', array('status' => 400));
        }
        $variation_id = (int) ($request->get_param('variation_id') ?: 0);
        
        if (!$product_id) {
            return new WP_Error('invalid_product', 'Product ID is required', array('status' => 400));
        }

        // Only allow adding real, purchasable, published products.
        $product = wc_get_product($product_id);
        if (!$this->public_product($product)) {
            return new WP_Error('product_not_found', 'Product not found', array('status' => 404));
        }
        $variation = array();
        if ($variation_id) {
            $selected = wc_get_product($variation_id);
            if (!$selected || !$selected->is_type('variation') || $selected->get_parent_id() !== $product_id ||
                $selected->get_status() !== 'publish' || !$selected->is_purchasable()) {
                return new WP_Error('invalid_variation', 'Select a valid variation of this product.', array('status' => 400));
            }
            $variation = $selected->get_variation_attributes();
            foreach ((array) $request->get_param('variation') as $key => $value) {
                if (isset($variation[$key]) && $variation[$key] === '' && is_scalar($value)) {
                    $variation[$key] = sanitize_text_field($value);
                }
            }
        } elseif ($product->is_type('variable')) {
            return new WP_Error('variation_required', 'Select product options before adding to cart.', array('status' => 400));
        }
        if (!$product->is_purchasable()) {
            return new WP_Error('not_purchasable', 'This product is not available to purchase.', array('status' => 400));
        }
        $cart = $this->ensure_cart();
        if (is_wp_error($cart)) {
            return $cart;
        }
        try {
            $cart_item_key = $cart->add_to_cart($product_id, $quantity, $variation_id, $variation);
            $cart->calculate_totals();
        } catch (Exception $error) {
            return new WP_Error('add_to_cart_failed', 'Could not add this product. Check availability and options.', array('status' => 400));
        }
        
        if (!$cart_item_key) {
            return new WP_Error('add_to_cart_failed', 'Failed to add product to cart', array('status' => 400));
        }
        
        return rest_ensure_response(array(
            'success' => true,
            'message' => 'Product added to cart',
            'cart_item_key' => $cart_item_key,
            'cart' => $this->get_cart($request)->data,
        ));
    }
    
    /**
     * Get product categories
     */
    public function get_categories($request) {
        $categories = get_terms(array(
            'taxonomy' => 'product_cat',
            'hide_empty' => true,
        ));
        if (is_wp_error($categories)) {
            return new WP_Error('categories_unavailable', 'Categories are unavailable.', array('status' => 503));
        }
        
        $results = array();
        foreach ($categories as $category) {
            $results[] = array(
                'id' => $category->term_id,
                'name' => $category->name,
                'slug' => $category->slug,
                'count' => $category->count,
            );
        }
        
        return rest_ensure_response($results);
    }
    
    /**
     * Format product data for API response
     */
    private function format_product_data($product) {
        return array(
            'id' => $product->get_id(),
            'name' => $product->get_name(),
            'slug' => $product->get_slug(),
            'price' => $product->get_price(),
            'regular_price' => $product->get_regular_price(),
            'sale_price' => $product->get_sale_price(),
            'on_sale' => $product->is_on_sale(),
            'in_stock' => $product->is_in_stock(),
            'stock_quantity' => $this->public_stock_quantity($product),
            'description' => wp_kses_post($product->get_description()),
            'short_description' => wp_kses_post($product->get_short_description()),
            'image' => wp_get_attachment_url($product->get_image_id()),
            'categories' => wp_get_post_terms($product->get_id(), 'product_cat', array('fields' => 'names')),
            'permalink' => get_permalink($product->get_id()),
            'sku' => $product->get_sku(),
        );
    }
    
    /**
     * Exact stock count, only when the store itself shows it to shoppers
     * (WooCommerce > Settings > Products > Inventory > Stock display format).
     */
    private function public_stock_quantity($product) {
        if (!$product->managing_stock()) {
            return null;
        }
        $quantity = $product->get_stock_quantity();
        $format = get_option('woocommerce_stock_format');
        if ($format === 'no_amount' || $quantity === null) {
            return null;
        }
        if ($format === 'low_amount' && $quantity > wc_get_low_stock_amount($product)) {
            return null;
        }
        return $quantity;
    }

    /**
     * Inject WooCommerce context data for chatbot
     */
    public function inject_woocommerce_context() {
        $settings = chatai_widget_settings();
        
        if (!chatai_should_show_widget() || !chatai_valid_widget_id($settings['widget_id'])) {
            return;
        }
        
        // Get current page product (if on product page)
        $current_product = null;
        if (is_product()) {
            global $product;
            if ($this->public_product($product)) {
                $current_product = $this->format_product_data($product);
            }
        }
        
        // Get cart info
        $cart_data = null;
        if (WC()->cart) {
            $cart_data = array(
                'count' => WC()->cart->get_cart_contents_count(),
                'total' => WC()->cart->get_cart_total(),
            );
        }

        // Detect logged-in WooCommerce customer
        $customer_id   = null;
        if ( is_user_logged_in() ) {
            $current_user   = wp_get_current_user();
            $customer_id    = (string) $current_user->ID;
        } elseif ( WC()->session ) {
            // Guest with an active WooCommerce session — use the session-generated customer ID
            $session_customer_id = WC()->session->get_customer_id();
            if ( $session_customer_id ) {
                $customer_id = 'wc_guest_' . $session_customer_id;
            }
        }

        // The restNonce lets the same-origin widget call the session-scoped
        // cart endpoints. No email or phone is exported into the page; the
        // customer ID is context, not proof of identity.
        $context = array(
            'enabled' => true,
            'customerId' => $customer_id,
            'isLoggedIn' => is_user_logged_in(),
            'currentProduct' => $current_product,
            'cart' => $cart_data,
            'restNonce' => wp_create_nonce('wp_rest'),
            'endpoints' => array(
                'searchProducts' => esc_url_raw(rest_url('chatai/v1/products/search')),
                'getProduct' => esc_url_raw(rest_url('chatai/v1/products')),
                'getCart' => esc_url_raw(rest_url('chatai/v1/cart')),
                'addToCart' => esc_url_raw(rest_url('chatai/v1/cart/add')),
                'getCategories' => esc_url_raw(rest_url('chatai/v1/categories')),
            ),
            'cartUrl' => esc_url_raw(wc_get_cart_url()),
            'checkoutUrl' => esc_url_raw(wc_get_checkout_url()),
            'shopUrl' => esc_url_raw(get_permalink(wc_get_page_id('shop'))),
        );
        $script = 'window.chatagentixWooCommerce = ' . wp_json_encode($context, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';';
        // Print the context just before the widget script when it is queued.
        $handle = 'chatai-widget-embed-' . $settings['widget_id'];
        if (wp_script_is($handle, 'enqueued')) {
            wp_add_inline_script($handle, $script, 'before');
            return;
        }
        wp_register_script('chatai-woocommerce-context', false, array(), CHATAI_PLUGIN_VERSION, true);
        wp_enqueue_script('chatai-woocommerce-context');
        wp_add_inline_script('chatai-woocommerce-context', $script);
    }
}

// Initialize the integration
new ChatAI_WooCommerce_Integration();
