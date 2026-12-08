<?php
/**
 * GA4 Enhanced Ecommerce for WooCommerce
 *
 * Trimite automat toate evenimentele GA4 Enhanced Ecommerce:
 * view_item, add_to_cart, remove_from_cart, view_cart,
 * begin_checkout, add_payment_info, purchase
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * GA4 Enhanced Ecommerce class
 */
class GA4_Ecommerce
{
    /**
     * Google Analytics Measurement ID
     *
     * @var string
     */
    private $ga_id = '';

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->ga_id = get_option('ruxoseo_ga_measurement_id', '');
        $gtm_id = get_option('ruxoseo_gtm_id', '');
        $datalayer_enabled = get_option('ruxoseo_datalayer_enabled', true);

        // Nu face nimic dacă niciun tracking nu e configurat
        if (empty($this->ga_id) && empty($gtm_id) && !$datalayer_enabled) {
            return;
        }

        // Nu rula pentru administratori dacă opțiunea e activă
        $exclude_admins = get_option('ruxoseo_ga_exclude_admins', true);
        if ($exclude_admins && current_user_can('manage_options')) {
            return;
        }

        // -------------------------------------------------------
        // Frontend: injectare date produs în <head>
        // -------------------------------------------------------

        // view_item — pagina produsului
        add_action('wp_head', [$this, 'event_view_item'], 20);

        // view_cart — pagina coș
        add_action('wp_head', [$this, 'event_view_cart'], 20);

        // begin_checkout — pagina checkout
        add_action('wp_head', [$this, 'event_begin_checkout'], 20);

        // purchase — pagina confirmare comandă
        add_action('wp_head', [$this, 'event_purchase'], 20);

        // -------------------------------------------------------
        // Frontend: evenimente JavaScript inline (add/remove cart)
        // -------------------------------------------------------

        // add_to_cart și remove_from_cart via JS pe butoane
        add_action('wp_footer', [$this, 'inject_cart_events_js'], 99);

        // -------------------------------------------------------
        // AJAX WooCommerce: add_to_cart via AJAX (fără refresh)
        // -------------------------------------------------------
        add_filter('woocommerce_add_to_cart_fragments', [$this, 'ajax_add_to_cart_fragment']);
    }

    /**
     * Construiește array-ul de date produs pentru GA4
     *
     * @param \WC_Product $product
     * @param int         $quantity
     * @param int         $position  Poziția în listă (pentru view_item_list)
     * @return array
     */
    private function build_item_data($product, $quantity = 1, $position = 1)
    {
        if (!$product instanceof \WC_Product) {
            return [];
        }

        $categories = [];
        $terms = get_the_terms($product->get_id(), 'product_cat');
        if ($terms && !is_wp_error($terms)) {
            foreach ($terms as $term) {
                $categories[] = $term->name;
            }
        }

        $item = [
            'item_id'         => (string) $product->get_id(),
            'item_name'       => $product->get_name(),
            'currency'        => get_woocommerce_currency(),
            'price'           => (float) $product->get_price(),
            'quantity'        => (int) $quantity,
            'index'           => (int) $position,
        ];

        if (!empty($categories)) {
            $item['item_category'] = $categories[0];
            // GA4 suportă până la item_category5
            for ($i = 1; $i < min(count($categories), 5); $i++) {
                $item['item_category' . ($i + 1)] = $categories[$i];
            }
        }

        // Brand (dacă există atribut)
        $brand = $product->get_attribute('brand') ?: $product->get_attribute('pa_brand');
        if ($brand) {
            $item['item_brand'] = $brand;
        }

        // Variantă (pentru produse variabile)
        if ($product instanceof \WC_Product_Variation) {
            $variation_attrs = $product->get_variation_attributes();
            $variant_parts   = [];
            foreach ($variation_attrs as $attr => $val) {
                if ($val) {
                    $variant_parts[] = $val;
                }
            }
            if (!empty($variant_parts)) {
                $item['item_variant'] = implode(' / ', $variant_parts);
            }
        }

        return $item;
    }

    /**
     * EVENT: view_item — pagina produsului
     *
     * @return void
     */
    public function event_view_item()
    {
        if (!is_product()) {
            return;
        }

        global $post;
        $product = wc_get_product($post->ID);
        if (!$product) {
            return;
        }

        $item = $this->build_item_data($product, 1, 1);
        if (empty($item)) {
            return;
        }

        $data = [
            'currency' => get_woocommerce_currency(),
            'value'    => (float) $product->get_price(),
            'items'    => [$item],
        ];

        $this->push_event('view_item', $data);
    }

    /**
     * EVENT: view_cart — pagina coș
     *
     * @return void
     */
    public function event_view_cart()
    {
        if (!is_cart()) {
            return;
        }

        $cart = WC()->cart;
        if (!$cart || $cart->is_empty()) {
            return;
        }

        $items = [];
        $position = 1;
        foreach ($cart->get_cart() as $cart_item) {
            $product = $cart_item['data'];
            $items[] = $this->build_item_data($product, $cart_item['quantity'], $position++);
        }

        $data = [
            'currency' => get_woocommerce_currency(),
            'value'    => (float) $cart->get_cart_contents_total(),
            'items'    => $items,
        ];

        $this->push_event('view_cart', $data);
    }

    /**
     * EVENT: begin_checkout — pagina checkout
     *
     * @return void
     */
    public function event_begin_checkout()
    {
        if (!is_checkout() || is_order_received_page()) {
            return;
        }

        $cart = WC()->cart;
        if (!$cart || $cart->is_empty()) {
            return;
        }

        $items = [];
        $position = 1;
        foreach ($cart->get_cart() as $cart_item) {
            $product = $cart_item['data'];
            $items[] = $this->build_item_data($product, $cart_item['quantity'], $position++);
        }

        $data = [
            'currency' => get_woocommerce_currency(),
            'value'    => (float) $cart->get_cart_contents_total(),
            'coupon'   => implode(',', $cart->get_applied_coupons()),
            'items'    => $items,
        ];

        $this->push_event('begin_checkout', $data);
    }

    /**
     * EVENT: purchase — pagina confirmare comandă (thank you page)
     *
     * @return void
     */
    public function event_purchase()
    {
        if (!is_order_received_page()) {
            return;
        }

        $order_id = get_query_var('order-received');
        if (!$order_id) {
            return;
        }

        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        // Evită trimiterea dublă la refresh (stocare în order meta)
        if ($order->get_meta('_ruxoseo_ga4_purchase_sent')) {
            return;
        }
        $order->update_meta_data('_ruxoseo_ga4_purchase_sent', '1');
        $order->save();

        $items = [];
        $position = 1;
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if ($product) {
                $items[] = $this->build_item_data($product, $item->get_quantity(), $position++);
            }
        }

        // Coupons
        $coupons = [];
        foreach ($order->get_coupon_codes() as $code) {
            $coupons[] = $code;
        }

        $data = [
            'transaction_id' => (string) $order->get_order_number(),
            'value'          => (float) $order->get_total(),
            'tax'            => (float) $order->get_total_tax(),
            'shipping'       => (float) $order->get_shipping_total(),
            'currency'       => $order->get_currency(),
            'coupon'         => implode(',', $coupons),
            'items'          => $items,
        ];

        $this->push_event('purchase', $data);
    }

    /**
     * Injectează JavaScript pentru add_to_cart și remove_from_cart
     * Interceptează click-urile pe butoanele WooCommerce
     *
     * @return void
     */
    public function inject_cart_events_js()
    {
        if (is_admin()) {
            return;
        }

        // Construim catalog de produse din paginile curente (listing, produs)
        $products_data = [];

        // Pagina produs singular
        if (is_product()) {
            global $post;
            $product = wc_get_product($post->ID);
            if ($product) {
                $products_data[$product->get_id()] = $this->build_item_data($product);
            }
        }

        // Pagina coș — pentru remove_from_cart
        if (is_cart() && WC()->cart) {
            foreach (WC()->cart->get_cart() as $cart_key => $cart_item) {
                $product = $cart_item['data'];
                if ($product) {
                    $item                          = $this->build_item_data($product, $cart_item['quantity']);
                    $item['cart_item_key']         = $cart_key;
                    $products_data[$product->get_id()] = $item;
                }
            }
        }

        $currency = get_woocommerce_currency();

        $js = RUXOSEO_DIR . 'assets/js/ga4-cart-events.js';
        wp_enqueue_script(
            'ruxoseo-ga4-cart',
            RUXOSEO_URL . 'assets/js/ga4-cart-events.js',
            ['jquery'],
            file_exists($js) ? filemtime($js) : RUXOSEO_VERSION,
            true
        );
        wp_localize_script('ruxoseo-ga4-cart', 'ruxoGA4Data', [
            'gaId'             => $this->ga_id,
            'currency'         => $currency,
            'products'         => $products_data,
            'datalayerEnabled' => (bool) get_option('ruxoseo_datalayer_enabled', true),
        ]);
    }

    /**
     * add_to_cart via AJAX WooCommerce
     * Adaugă datele produsului în fragmentele AJAX returnate
     * ca să poată fi interceptate de JS
     *
     * @param array $fragments
     * @return array
     */
    public function ajax_add_to_cart_fragment($fragments)
    {
        // Această metodă nu mai e necesară deoarece interceptăm
        // evenimentul 'adding_to_cart' direct în JS (înainte de AJAX)
        return $fragments;
    }

    /**
     * Helper: injectează un eveniment gtag în <head>
     *
     * @param string $event_name Numele evenimentului GA4
     * @param array  $data       Datele evenimentului
     * @return void
     */
    private function push_event($event_name, $data)
    {
        $datalayer_enabled = get_option('ruxoseo_datalayer_enabled', true);
        $ev = wp_json_encode($event_name);
        $json = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);

        $inline = "window.dataLayer = window.dataLayer || [];\n";
        if ($datalayer_enabled) {
            $inline .= "window.dataLayer.push({ ecommerce: null });\n";
            $inline .= "window.dataLayer.push({ event: {$ev}, ecommerce: {$json} });\n";
        }
        $inline .= "window.addEventListener('load', function() {\n";
        $inline .= "    if (typeof gtag !== 'undefined') { gtag('event', {$ev}, {$json}); }\n";
        $inline .= "});";

        $handle = 'ruxoseo-ga4-' . sanitize_key($event_name);
        wp_register_script($handle, false, [], RUXOSEO_VERSION, false);
        wp_enqueue_script($handle);
        wp_add_inline_script($handle, $inline);
    }
}
