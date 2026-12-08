<?php
/**
 * Product meta (WooCommerce): SKU, categories and tags in WooCommerce's `.product_meta` markup, with its
 * `woocommerce_product_meta_start` / `_end` hooks.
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
$zx_on = static fn(string $key): bool => !array_key_exists($key, $settings) || !empty($settings[$key]);
$zx_label = static fn(string $text): string => '<span class="zx-product-meta__label">' . esc_html($text) . '</span> ';
$zx_inline = ($settings['view'] ?? 'stacked') === 'inline';

$zx_html = Product::with($zx_product, static function (object $zx_p) use ($zx_on, $zx_label): void {
    do_action('woocommerce_product_meta_start'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce action, fired exactly as WooCommerce's own meta template does.
    $sku = (string) $zx_p->get_sku();
    if ($zx_on('show_sku') && (!function_exists('wc_product_sku_enabled') || wc_product_sku_enabled()) && ($sku !== '' || $zx_p->is_type('variable'))) {
        echo wp_kses('<span class="sku_wrapper">' . $zx_label(__('SKU:', 'zadex')) . '<span class="sku">' . esc_html($sku !== '' ? $sku : __('N/A', 'zadex')) . '</span></span>', \Zadex\Frontend\Kses::allowed_html());
    }
    if ($zx_on('show_categories') && function_exists('wc_get_product_category_list')) {
        $count = count((array) $zx_p->get_category_ids());
        echo wp_kses((string) wc_get_product_category_list($zx_p->get_id(), ', ', '<span class="posted_in">' . $zx_label(_n('Category:', 'Categories:', $count, 'zadex')), '</span>'), \Zadex\Frontend\Kses::allowed_html());
    }
    if ($zx_on('show_tags') && function_exists('wc_get_product_tag_list')) {
        $count = count((array) $zx_p->get_tag_ids());
        echo wp_kses((string) wc_get_product_tag_list($zx_p->get_id(), ', ', '<span class="tagged_as">' . $zx_label(_n('Tag:', 'Tags:', $count, 'zadex')), '</span>'), \Zadex\Frontend\Kses::allowed_html());
    }
    do_action('woocommerce_product_meta_end'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce action, fired exactly as WooCommerce's own meta template does.
});
$zx_attrs = $zx_inline ? (preg_replace('/\bclass="/', 'class="zx-product-meta--inline ', $attrs, 1) ?? $attrs) : $attrs;
// The buffer also holds what WooCommerce's meta hooks print (third-party): stored by protect(), restored at the boundary.
$zx_html = '<div ' . $zx_attrs . '><div class="product_meta">' . \Zadex\Frontend\Kses::protect($zx_html) . '</div></div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
