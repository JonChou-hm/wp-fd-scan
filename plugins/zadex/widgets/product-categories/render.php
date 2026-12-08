<?php
/**
 * Product categories (WooCommerce): a grid of `product_cat` terms (top level, the current product's categories or
 * chosen ones) with the category thumbnail (`thumbnail_id` term meta, WooCommerce placeholder otherwise), name and
 * product count.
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
use Zadex\WooCommerce\ProductsQuery;

if (!function_exists('get_terms') || !taxonomy_exists('product_cat')) {
    return;
}
$zx_source = in_array($settings['source'] ?? '', ['top', 'current', 'ids'], true) ? $settings['source'] : 'top';
$zx_orderby = in_array($settings['orderby'] ?? '', ['name', 'count', 'menu_order', 'id'], true) ? $settings['orderby'] : 'name';
$zx_args = [
    'taxonomy'   => 'product_cat',
    'hide_empty' => !array_key_exists('hide_empty', $settings) || !empty($settings['hide_empty']),
    'number'     => max(1, min(100, (int) ($settings['limit'] ?? 8))),
    'orderby'    => $zx_orderby === 'menu_order' ? 'meta_value_num' : $zx_orderby,
    'order'      => $zx_orderby === 'count' ? 'DESC' : 'ASC',
];
if ($zx_orderby === 'menu_order') {
    $zx_args['meta_key'] = 'order'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- WooCommerce stores the category sort order in term meta 'order'; only used when "Menu order" sorting is chosen, on a query capped at 100 terms.
}
if ($zx_source === 'top') {
    $zx_args['parent'] = 0;
} elseif ($zx_source === 'current') {
    $zx_product = Product::current($renderer);
    $zx_args['include'] = $zx_product ? ((array) $zx_product->get_category_ids() ?: [0]) : [0];
} else {
    $zx_args['include'] = ProductsQuery::ids($settings['ids'] ?? []) ?: [0];
}
$zx_terms = get_terms($zx_args);
$zx_terms = is_array($zx_terms) ? $zx_terms : [];
if (!$zx_terms && !Product::previewing()) {
    return;
}
$zx_image = !array_key_exists('show_image', $settings) || !empty($settings['show_image']);
$zx_count = !array_key_exists('show_count', $settings) || !empty($settings['show_count']);
$zx_html = '<div ' . $attrs . '>';
if (!$zx_terms) {
    $zx_html .= '<p class="zx-woo-placeholder">' . esc_html__('No product categories found.', 'zadex') . '</p>';
} else {
    $zx_html .= '<ul class="zx-product-categories__grid">';
    foreach ($zx_terms as $zx_term) {
        $zx_link = get_term_link($zx_term);
        $zx_html .= '<li class="zx-product-categories__item product-category"><a class="zx-product-categories__link" href="' . esc_url(is_string($zx_link) ? $zx_link : '#') . '">';
        if ($zx_image) {
            $zx_thumb = (int) get_term_meta($zx_term->term_id, 'thumbnail_id', true);
            $zx_img = $zx_thumb > 0 ? (string) wp_get_attachment_image($zx_thumb, 'woocommerce_thumbnail', false, ['class' => 'zx-product-categories__img', 'alt' => $zx_term->name]) : '';
            if ($zx_img === '' && function_exists('wc_placeholder_img_src')) {
                $zx_img = '<img class="zx-product-categories__img" src="' . esc_url(wc_placeholder_img_src('woocommerce_thumbnail')) . '" alt="" loading="lazy">';
            }
            $zx_html .= '<span class="zx-product-categories__image">' . $zx_img . '</span>';
        }
        $zx_html .= '<span class="zx-product-categories__name">' . esc_html($zx_term->name) . '</span>';
        if ($zx_count) {
            /* translators: %d: number of products */
            $zx_html .= ' <span class="zx-product-categories__count">' . esc_html(sprintf(_n('%d product', '%d products', (int) $zx_term->count, 'zadex'), (int) $zx_term->count)) . '</span>';
        }
        $zx_html .= '</a></li>';
    }
    $zx_html .= '</ul>';
}
$zx_html .= '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
