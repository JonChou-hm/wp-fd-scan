<?php
/**
 * Products grid (WooCommerce, T152). Source `current` renders the main query of a product archive (shop,
 * category / tag pages: product archive templates) with WooCommerce's result count, ordering select and the
 * archive pagination; every other source runs its own WP_Query (includes/WooCommerce/ProductsQuery.php) with
 * `columns x rows` products per page and `?product-page=N` pagination. Cards: includes/WooCommerce/Cards.php.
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
use Zadex\WooCommerce\ProductsQuery;

if (!function_exists('wc_get_product')) {
    return;
}
$zx_archive = ($settings['source'] ?? '') === 'current';
$zx_main = \Zadex\Theme\Widgets\ThemeData::main_query();
$zx_is_product_query = is_object($zx_main) && method_exists($zx_main, 'is_singular') && !$zx_main->is_singular() && (in_array('product', (array) $zx_main->get('post_type'), true) || $zx_main->get('wc_query') === 'product_query' || (function_exists('is_product_taxonomy') && is_product_taxonomy()) || (function_exists('is_shop') && is_shop()));
$zx_toolbar = '';
if ($zx_archive && $zx_is_product_query) {
    $zx_query = $zx_main;
    $zx_page = max(1, (int) get_query_var('paged'));
    if (!empty($settings['show_result_count']) && function_exists('woocommerce_result_count')) {
        wc_setup_loop();
        ob_start();
        woocommerce_result_count();
        woocommerce_catalog_ordering();
        $zx_toolbar = '<div class="zx-products__toolbar">' . \Zadex\Frontend\Kses::protect((string) ob_get_clean()) . '</div>';
    }
} else {
    // Editor previews of an archive grid (no archive query in REST): the latest products stand in.
    $zx_query_settings = $zx_archive ? array_merge($settings, ['source' => 'latest']) : $settings;
    $zx_env = ProductsQuery::env();
    $zx_query = ProductsQuery::run(ProductsQuery::args($zx_query_settings, $zx_env));
    $zx_page = (int) $zx_env['page'];
}
if (!$zx_query) {
    return;
}
$zx_products = [];
foreach ((array) $zx_query->posts as $zx_post) {
    $zx_p = wc_get_product($zx_post);
    if (Product::is_product($zx_p)) {
        $zx_products[] = $zx_p;
    }
}
$zx_grid = Cards::render($zx_products, $settings);
$zx_pagination = !empty($settings['pagination']) ? Cards::pagination((int) $zx_query->max_num_pages, $zx_page, $zx_archive && $zx_is_product_query) : '';
if (function_exists('wc_reset_loop')) {
    wc_reset_loop();
}
$zx_empty = trim((string) ($settings['empty_text'] ?? ''));
$zx_html = '<div ' . Product::woo_attrs($attrs) . '>' . $zx_toolbar;
if ($zx_grid !== '') {
    $zx_html .= $zx_grid . $zx_pagination;
} elseif ($zx_empty !== '') {
    $zx_html .= '<p class="zx-products__empty woocommerce-info">' . esc_html($zx_empty) . '</p>';
}
$zx_html .= '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
