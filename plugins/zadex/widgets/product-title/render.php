<?php
/**
 * Product title (WooCommerce): the current product's name.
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
$zx_tag = in_array($settings['tag'] ?? '', ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div'], true) ? $settings['tag'] : 'h1';
$zx_attrs = preg_replace('/\bclass="/', 'class="product_title entry-title ', $attrs, 1) ?? $attrs;
$zx_name = esc_html($zx_product->get_name());
$zx_inner = !empty($settings['link']) ? '<a href="' . esc_url($zx_product->get_permalink()) . '">' . $zx_name . '</a>' : $zx_name;
$zx_html = '<' . $zx_tag . ' ' . $zx_attrs . '>' . $zx_inner . '</' . $zx_tag . '>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
