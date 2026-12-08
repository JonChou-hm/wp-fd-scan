<?php
/**
 * Cart (WooCommerce, T153): WooCommerce's cart shortcode output (`WC_Shortcodes::cart()`: items table, coupon,
 * cross-sells, totals, proceed to checkout), so its forms, AJAX updates (wc-cart) and hooks keep working. A page
 * holding this widget counts as a cart page (`woocommerce_is_cart`, see includes/WooCommerce/WooCommerce.php).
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
MenuCart::cart(); // loads the cart in editor previews
$zx_cross = !array_key_exists('show_cross_sells', $settings) || !empty($settings['show_cross_sells']);
$zx_removed = !$zx_cross && remove_action('woocommerce_cart_collaterals', 'woocommerce_cross_sell_display');
$zx_html = (string) WC_Shortcodes::cart();
if ($zx_removed) {
    add_action('woocommerce_cart_collaterals', 'woocommerce_cross_sell_display');
}
if (function_exists('wp_enqueue_script')) {
    \Zadex\WooCommerce\WooCommerce::asset('wc-cart');
}
$zx_layout = ($settings['layout'] ?? 'stacked') === 'columns' ? 'columns' : 'stacked';
$zx_attrs = preg_replace('/\bclass="/', 'class="zx-woo-page zx-cart--' . esc_attr($zx_layout) . ' ', Product::woo_attrs($attrs), 1) ?? $attrs;
// WooCommerce's own markup is stored by Kses::protect() and restored at the output boundary.
echo wp_kses('<div ' . $zx_attrs . '>' . \Zadex\Frontend\Kses::protect($zx_html) . "</div>\n", \Zadex\Frontend\Kses::allowed_html());
