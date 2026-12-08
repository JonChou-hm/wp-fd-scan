<?php
/**
 * Related products (WooCommerce): `wc_get_related_products()` of the current product rendered as Zadex product
 * cards (includes/WooCommerce/Cards.php), ordered with `wc_products_array_orderby()`.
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
use Zadex\WooCommerce\Cards;
use Zadex\WooCommerce\Product;

$zx_product = Product::current($renderer);
if (!$zx_product || !function_exists('wc_get_related_products')) {
    echo wp_kses(Product::placeholder($attrs), \Zadex\Frontend\Kses::allowed_html());
    return;
}
$zx_limit = max(1, min(24, (int) ($settings['limit'] ?? 4)));
$zx_ids = wc_get_related_products($zx_product->get_id(), $zx_limit, (array) $zx_product->get_upsell_ids());
$zx_products = array_values(array_filter(array_map('wc_get_product', $zx_ids), static fn($zx_p): bool => Product::is_product($zx_p) && $zx_p->is_visible()));
if (function_exists('wc_products_array_orderby')) {
    $zx_products = wc_products_array_orderby($zx_products, (string) ($settings['orderby'] ?? 'rand'), (string) ($settings['order'] ?? 'desc'));
}
$zx_grid = Cards::render(array_slice($zx_products, 0, $zx_limit), $settings);
if ($zx_grid === '' && !Product::previewing()) {
    return;
}
$zx_heading = trim((string) ($settings['heading'] ?? ''));
$zx_html = '<section ' . Product::woo_attrs($attrs) . '>'
    . ($zx_heading !== '' ? '<h2 class="zx-products__heading">' . esc_html($zx_heading) . '</h2>' : '')
    . ($zx_grid !== '' ? $zx_grid : '<p class="zx-woo-placeholder">' . esc_html__('This product has no related products yet.', 'zadex') . '</p>')
    . '</section>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
