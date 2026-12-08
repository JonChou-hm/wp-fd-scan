<?php
/**
 * Product rating (WooCommerce): average rating stars (`wc_get_rating_html`) and the "(n customer reviews)" link,
 * in WooCommerce's `.woocommerce-product-rating` markup.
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
if (!$zx_product || !function_exists('wc_get_rating_html')) {
    echo wp_kses(Product::placeholder($attrs), \Zadex\Frontend\Kses::allowed_html());
    return;
}
if (function_exists('wc_review_ratings_enabled') && !wc_review_ratings_enabled()) {
    echo wp_kses(Product::placeholder($attrs), \Zadex\Frontend\Kses::allowed_html());
    return;
}
$zx_count = (int) $zx_product->get_rating_count();
$zx_reviews = (int) $zx_product->get_review_count();
$zx_average = (float) $zx_product->get_average_rating();
$zx_show_empty = !empty($settings['show_empty']);
if ($zx_count <= 0 && !$zx_show_empty) {
    // Nothing to show on the site; the editor keeps a visible, empty root.
    if (Product::previewing()) {
        echo wp_kses('<div ' . Product::woo_attrs($attrs) . '><p class="zx-woo-placeholder">' . esc_html__('This product has no ratings yet.', 'zadex') . '</p></div>', \Zadex\Frontend\Kses::allowed_html());
    }
    return;
}
$zx_stars = $zx_count > 0
    ? wc_get_rating_html($zx_average, $zx_count)
    /* translators: %s: rating */
    : '<div class="star-rating" role="img" aria-label="' . esc_attr(sprintf(__('Rated %s out of 5', 'zadex'), '0')) . '"><span style="width:0%"></span></div>';
$zx_link = !array_key_exists('show_link', $settings) || !empty($settings['show_link']);
$zx_html = '<div ' . Product::woo_attrs($attrs) . '><div class="woocommerce-product-rating">' . (string) $zx_stars;
if ($zx_link) {
    /* translators: %s: number of reviews */
    $zx_text = sprintf(esc_html(_n('%s customer review', '%s customer reviews', $zx_reviews, 'zadex')), '<span class="count">' . (int) $zx_reviews . '</span>');
    $zx_html .= ' <a href="' . esc_url($zx_product->get_permalink() . '#reviews') . '" class="woocommerce-review-link" rel="nofollow">(' . $zx_text . ')</a>';
}
$zx_html .= '</div></div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
