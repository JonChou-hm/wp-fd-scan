<?php
/**
 * Product images (WooCommerce): WooCommerce's own gallery template (single-product/product-image.php) and scripts
 * (flexslider thumbnails, jQuery zoom, PhotoSwipe lightbox, wc-single-product), switched per widget through the
 * `woocommerce_single_product_*_enabled` filters (they are read when wc-single-product is printed in the footer).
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
if (!$zx_product || !function_exists('wc_get_template')) {
    echo wp_kses(Product::placeholder($attrs), \Zadex\Frontend\Kses::allowed_html());
    return;
}
$zx_on = static fn(string $key): bool => !array_key_exists($key, $settings) || !empty($settings[$key]);
$zx_zoom = $zx_on('zoom');
$zx_lightbox = $zx_on('lightbox');
$zx_slider = $zx_on('slider');
$zx_columns = max(1, min(8, (int) ($settings['thumbs_columns'] ?? 4)));

add_filter('woocommerce_single_product_zoom_enabled', static fn() => $zx_zoom);
add_filter('woocommerce_single_product_photoswipe_enabled', static fn() => $zx_lightbox);
add_filter('woocommerce_single_product_flexslider_enabled', static fn() => $zx_slider);
if (function_exists('wp_enqueue_script')) {
    if ($zx_zoom) {
        \Zadex\WooCommerce\WooCommerce::asset('wc-zoom');
    }
    if ($zx_slider) {
        \Zadex\WooCommerce\WooCommerce::asset('wc-flexslider');
    }
    if ($zx_lightbox) {
        \Zadex\WooCommerce\WooCommerce::asset('wc-photoswipe-ui-default');
        \Zadex\WooCommerce\WooCommerce::asset('photoswipe-default-skin', 'style');
        if (function_exists('woocommerce_photoswipe') && !has_action('wp_footer', 'woocommerce_photoswipe')) {
            add_action('wp_footer', 'woocommerce_photoswipe');
        }
    }
    \Zadex\WooCommerce\WooCommerce::asset('wc-single-product');
}

$zx_columns_filter = static fn() => $zx_columns;
add_filter('woocommerce_product_thumbnails_columns', $zx_columns_filter, 99);
$zx_html = Product::with($zx_product, static function () use ($settings, $zx_on): void {
    if ($zx_on('sale_flash') && function_exists('woocommerce_show_product_sale_flash')) {
        woocommerce_show_product_sale_flash();
    }
    wc_get_template('single-product/product-image.php');
});
remove_filter('woocommerce_product_thumbnails_columns', $zx_columns_filter, 99);
$zx_attrs = Product::woo_attrs($attrs) . ' data-zx-gallery="' . esc_attr(wp_json_encode(['zoom' => $zx_zoom, 'lightbox' => $zx_lightbox, 'slider' => $zx_slider])) . '"';
// WooCommerce template output: stored by protect() and restored at the output boundary.
$zx_html = '<div ' . $zx_attrs . '>' . \Zadex\Frontend\Kses::protect($zx_html) . '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
