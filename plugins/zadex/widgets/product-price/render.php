<?php
/**
 * Product price (WooCommerce): `$product->get_price_html()` in WooCommerce's `p.price` markup.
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
$zx_product = \Zadex\WooCommerce\Product::current($renderer);
if (!$zx_product) {
    echo wp_kses(\Zadex\WooCommerce\Product::placeholder($attrs), \Zadex\Frontend\Kses::allowed_html());
    return;
}
$zx_attrs = \Zadex\WooCommerce\Product::woo_attrs($attrs);
if (!empty($settings['stacked'])) {
    $zx_attrs = preg_replace('/\bclass="/', 'class="zx-product-price--stacked ', $zx_attrs, 1) ?? $zx_attrs;
}
$zx_html = '<div ' . $zx_attrs . '><p class="price">' . wp_kses_post((string) $zx_product->get_price_html()) . '</p></div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
