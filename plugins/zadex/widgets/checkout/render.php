<?php
/**
 * Checkout (WooCommerce, T153): WooCommerce's checkout shortcode output (`WC_Shortcodes::checkout()`): customer
 * details, order review, payment and, on the `order-received` endpoint, the thank-you page (unless
 * `hide_on_received`: a Purchase summary widget shows the order there instead). A page holding this widget counts
 * as the checkout (`woocommerce_is_checkout`), so wc-checkout and the payment gateways load.
 *
 * @var array  $settings
 * @var string $attrs
 * @var array  $element
 * @var \Zadex\Frontend\Renderer $renderer
 */
if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables are local to Zadex\Frontend\Renderer::include_template().
use Zadex\WooCommerce\MenuCart;
use Zadex\WooCommerce\Product;

if (!class_exists('WC_Shortcodes')) {
    return;
}
$zx_received = function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-received');
if ($zx_received && !empty($settings['hide_on_received'])) {
    return;
}
MenuCart::cart();
$zx_html = (string) WC_Shortcodes::checkout([]);
if (function_exists('wp_enqueue_script')) {
    \Zadex\WooCommerce\WooCommerce::asset('wc-checkout');
}
$zx_layout = ($settings['layout'] ?? 'stacked') === 'columns' ? 'columns' : 'stacked';
$zx_attrs = preg_replace('/\bclass="/', 'class="zx-woo-page zx-checkout--' . esc_attr($zx_layout) . ' ', Product::woo_attrs($attrs), 1) ?? $attrs;
// WooCommerce's own markup is stored by Kses::protect() and restored at the output boundary.
echo wp_kses('<div ' . $zx_attrs . '>' . \Zadex\Frontend\Kses::protect($zx_html) . "</div>\n", \Zadex\Frontend\Kses::allowed_html());
