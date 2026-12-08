<?php
/**
 * Product data tabs (WooCommerce): `woocommerce_output_product_data_tabs()` (tabs from the `woocommerce_product_tabs`
 * filter: description, additional information, reviews + plugin tabs). The built-in tabs can be switched off; the
 * tab behaviour and the review form come from WooCommerce's wc-single-product script.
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
if (!$zx_product || !function_exists('woocommerce_output_product_data_tabs')) {
    echo wp_kses(Product::placeholder($attrs), \Zadex\Frontend\Kses::allowed_html());
    return;
}
$zx_off = [];
foreach (['description' => 'description', 'additional' => 'additional_information', 'reviews' => 'reviews'] as $zx_key => $zx_tab) {
    if (array_key_exists($zx_key, $settings) && empty($settings[$zx_key])) {
        $zx_off[] = $zx_tab;
    }
}
$zx_filter = static function ($tabs) use ($zx_off) {
    return is_array($tabs) ? array_diff_key($tabs, array_flip($zx_off)) : $tabs;
};
add_filter('woocommerce_product_tabs', $zx_filter, 98);
$zx_html = Product::with($zx_product, static function (): void {
    woocommerce_output_product_data_tabs();
});
remove_filter('woocommerce_product_tabs', $zx_filter, 98);
if (function_exists('wp_enqueue_script')) {
    \Zadex\WooCommerce\WooCommerce::asset('wc-single-product');
}
// WooCommerce template output: stored by protect() and restored at the output boundary.
$zx_html = '<div ' . Product::woo_attrs($attrs) . '>' . \Zadex\Frontend\Kses::protect($zx_html) . '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
