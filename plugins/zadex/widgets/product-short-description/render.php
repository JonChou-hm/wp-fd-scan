<?php
/**
 * Product short description (WooCommerce): the product excerpt through `woocommerce_short_description`
 * (WooCommerce's own filter: wpautop, shortcodes …), like single-product/short-description.php.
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
if (!$zx_product) {
    echo wp_kses(Product::placeholder($attrs), \Zadex\Frontend\Kses::allowed_html());
    return;
}
$zx_html = Product::with($zx_product, static function (object $zx_p): string {
    return (string) apply_filters('woocommerce_short_description', (string) $zx_p->get_short_description()); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce filter, applied exactly as WooCommerce's own short-description template does.
});
if (trim($zx_html) === '' && !Product::previewing()) {
    return;
}
$zx_attrs = preg_replace('/\bclass="/', 'class="woocommerce-product-details__short-description ', $attrs, 1) ?? $attrs;
$zx_html = '<div ' . $zx_attrs . '>' . wp_kses_post($zx_html) . '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
