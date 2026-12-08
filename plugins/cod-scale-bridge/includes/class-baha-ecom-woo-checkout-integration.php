<?php
/**
 * Safe WooCommerce placement for COD Scale checkout.
 */
if (! defined('ABSPATH')) {
    exit;
}

class Baha_Ecom_Woo_Checkout_Integration
{
    const OPTION_PRODUCT_PAGE_ENABLED = 'baha_ecom_product_page_checkout_enabled';

    const OPTION_REPLACE_CHECKOUT_ENABLED = 'baha_ecom_replace_woo_checkout_enabled';

    private $product_checkout_rendered = false;

    private $checkout;

    public function __construct($checkout = null)
    {
        $this->checkout = $checkout instanceof Baha_Ecom_Checkout ? $checkout : null;
        add_action('wp_enqueue_scripts', [$this, 'maybe_enqueue_assets'], 20);
        add_action('woocommerce_after_add_to_cart_form', [$this, 'render_product_page_checkout'], 20);
        add_filter('the_content', [$this, 'replace_checkout_content'], 9);
    }

    public function maybe_enqueue_assets()
    {
        if (! $this->is_frontend_request() || ! Baha_Ecom_Api::is_configured()) {
            return;
        }

        $product_page = self::productPageEnabled()
            && function_exists('is_product')
            && is_product();
        $store_checkout = self::checkoutReplacementEnabled()
            && $this->is_native_checkout_page();

        if ($product_page || $store_checkout) {
            Baha_Ecom_Checkout::enqueue_assets();
        }
    }

    public function render_product_page_checkout()
    {
        if ($this->product_checkout_rendered
            || ! self::productPageEnabled()
            || ! $this->is_frontend_request()
            || ! Baha_Ecom_Api::is_configured()
            || ! function_exists('is_product')
            || ! is_product()
            || $this->current_product_has_checkout()) {
            return;
        }

        $product_id = absint(get_the_ID());
        if ($product_id < 1 || ! $this->product_schema_ready($product_id)) {
            return;
        }

        $this->product_checkout_rendered = true;
        Baha_Ecom_Checkout::enqueue_assets();

        $checkout_markup_safe = $this->render_checkout([
            'mode' => 'product_page',
            'external_product_id' => (string) $product_id,
        ]);

        echo '<section class="baha-ecom-product-page-checkout" aria-label="'.esc_attr__('Cash on delivery checkout', 'cod-scale-bridge').'">';
        echo $checkout_markup_safe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- generated and escaped by the plugin's renderer.
        echo '</section>';
    }

    public function replace_checkout_content($content)
    {
        if (! self::checkoutReplacementEnabled()
            || ! $this->is_frontend_request()
            || ! $this->is_native_checkout_page()
            || ! $this->is_main_checkout_content()
            || ! $this->store_checkout_ready()) {
            return $content;
        }

        Baha_Ecom_Checkout::enqueue_assets();

        $checkout_markup_safe = $this->render_checkout(['mode' => 'store_checkout']);

        return '<div class="baha-ecom-store-checkout">'.$checkout_markup_safe.'</div>';
    }

    public static function productPageEnabled()
    {
        return get_option(self::OPTION_PRODUCT_PAGE_ENABLED, '0') === '1';
    }

    public static function checkoutReplacementEnabled()
    {
        return get_option(self::OPTION_REPLACE_CHECKOUT_ENABLED, '0') === '1';
    }

    /**
     * Render only COD Scale's own escaped checkout output. Calling the renderer
     * directly avoids executing arbitrary third-party shortcodes inside the
     * WooCommerce content filter.
     */
    private function render_checkout(array $attributes)
    {
        if (! $this->checkout instanceof Baha_Ecom_Checkout) {
            $this->checkout = new Baha_Ecom_Checkout();
        }

        return $this->checkout->render_form($attributes);
    }

    private function product_schema_ready($product_id)
    {
        $schema = Baha_Ecom_Api::get_checkout_schema([
            'placement_mode' => 'product_page',
            'external_product_id' => (string) absint($product_id),
        ]);
        $checkout = is_array($schema) ? ($schema['data']['checkout'] ?? []) : [];
        $behavior = is_array($checkout['behavior'] ?? null) ? $checkout['behavior'] : [];
        $mirroring = is_array($checkout['order_mirroring'] ?? null) ? $checkout['order_mirroring'] : [];

        return ! empty($checkout['enabled'])
            && ! empty($behavior['product_page_auto_detection_enabled'])
            && ! empty($mirroring['enabled'])
            && ($mirroring['target'] ?? '') === 'woocommerce'
            && ($mirroring['direction'] ?? '') === 'laravel_to_woocommerce'
            && ! empty($checkout['product']['id']);
    }

    private function store_checkout_ready()
    {
        if (! Baha_Ecom_Api::is_configured()
            || ! function_exists('WC')
            || ! WC()
            || ! WC()->cart
            || WC()->cart->is_empty()) {
            return false;
        }

        $schema = Baha_Ecom_Api::get_checkout_schema([
            'placement_mode' => 'store_checkout',
        ]);
        $checkout = is_array($schema) ? ($schema['data']['checkout'] ?? []) : [];
        $behavior = is_array($checkout['behavior'] ?? null) ? $checkout['behavior'] : [];
        $mirroring = is_array($checkout['order_mirroring'] ?? null) ? $checkout['order_mirroring'] : [];

        if (empty($checkout['enabled'])
            || empty($behavior['store_checkout_enabled'])
            || ! empty($checkout['store_checkout_deferred'])
            || empty($mirroring['enabled'])
            || ($mirroring['target'] ?? '') !== 'woocommerce'
            || ($mirroring['direction'] ?? '') !== 'laravel_to_woocommerce') {
            return false;
        }

        foreach (WC()->cart->get_cart() as $line) {
            $product_id = absint($line['product_id'] ?? 0);
            $variant_id = absint($line['variation_id'] ?? 0);
            if ($product_id < 1 || ! $this->cart_item_is_mapped($product_id, $variant_id)) {
                return false;
            }
        }

        return true;
    }

    private function cart_item_is_mapped($product_id, $variant_id)
    {
        $schema = Baha_Ecom_Api::get_checkout_schema(array_filter([
            'placement_mode' => 'product_page',
            'external_product_id' => (string) absint($product_id),
            'external_variant_id' => $variant_id > 0 ? (string) absint($variant_id) : '',
        ]));

        return is_array($schema) && ! empty($schema['data']['checkout']['product']['id']);
    }

    private function current_product_has_checkout()
    {
        $post_id = absint(get_the_ID());
        $post = $post_id > 0 && function_exists('get_post') ? get_post($post_id) : null;
        $content = is_object($post) ? (string) ($post->post_content ?? '') : '';

        if ($content !== '' && has_shortcode($content, 'baha_checkout_form')) {
            return true;
        }

        $elementor_data = $post_id > 0 && function_exists('get_post_meta')
            ? (string) get_post_meta($post_id, '_elementor_data', true)
            : '';

        return $elementor_data !== ''
            && (strpos($elementor_data, '"widgetType":"baha_checkout"') !== false
                || strpos($elementor_data, '"widgetType": "baha_checkout"') !== false);
    }

    private function is_native_checkout_page()
    {
        if (! function_exists('is_checkout') || ! is_checkout()) {
            return false;
        }

        if (function_exists('is_order_received_page') && is_order_received_page()) {
            return false;
        }

        if (function_exists('is_wc_endpoint_url')) {
            foreach (['order-pay', 'order-received', 'add-payment-method', 'delete-payment-method', 'set-default-payment-method'] as $endpoint) {
                if (is_wc_endpoint_url($endpoint)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function is_main_checkout_content()
    {
        if (function_exists('is_main_query') && ! is_main_query()) {
            return false;
        }

        if (function_exists('in_the_loop') && ! in_the_loop()) {
            return false;
        }

        if (function_exists('wc_get_page_id')) {
            $checkout_page_id = (int) wc_get_page_id('checkout');
            if ($checkout_page_id > 0 && absint(get_the_ID()) !== $checkout_page_id) {
                return false;
            }
        }

        return true;
    }

    private function is_frontend_request()
    {
        if (is_admin() && ! (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
            return false;
        }

        return ! (defined('REST_REQUEST') && REST_REQUEST);
    }
}
