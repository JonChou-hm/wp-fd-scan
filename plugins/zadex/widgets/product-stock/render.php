<?php
/**
 * Product stock (WooCommerce): `wc_get_stock_html()` (`<p class="stock in-stock">…</p>`). "In stock" without a
 * quantity can be hidden (`show_in_stock` off); WooCommerce itself prints nothing for products without stock info.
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
use Zadex\WooCommerce\Product;

$zx_product = Product::current($renderer);
if (!$zx_product || !function_exists('wc_get_stock_html')) {
    echo wp_kses(Product::placeholder($attrs), \Zadex\Frontend\Kses::allowed_html());
    return;
}
$zx_html = (string) wc_get_stock_html($zx_product);
$zx_in = !array_key_exists('show_in_stock', $settings) || !empty($settings['show_in_stock']);
if ($zx_html === '' && $zx_in && $zx_product->is_in_stock()) {
    // Products that do not manage stock: WooCommerce prints nothing, the widget says "In stock".
    $zx_html = '<p class="stock in-stock">' . esc_html__('In stock', 'zadex') . '</p>';
}
if (!$zx_in && $zx_product->is_in_stock() && !$zx_product->is_on_backorder() && !$zx_product->managing_stock()) {
    $zx_html = '';
}
if ($zx_html === '' && !Product::previewing()) {
    return;
}
$zx_html = '<div ' . $attrs . '>' . wp_kses_post($zx_html) . '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
