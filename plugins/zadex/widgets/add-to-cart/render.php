<?php
/**
 * Add to cart (WooCommerce): WooCommerce's own add-to-cart form of the current product
 * (`woocommerce_template_single_add_to_cart`: simple, variable with the variation form + wc-add-to-cart-variation,
 * grouped, external), so its hooks and validation keep working. With `ajax` on, frontend.ts submits the form to
 * `?wc-ajax=add_to_cart` and applies the returned cart fragments (menu cart); without JS the form posts as usual.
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
if (!$zx_product || !function_exists('woocommerce_template_single_add_to_cart')) {
    echo wp_kses(Product::placeholder($attrs), \Zadex\Frontend\Kses::allowed_html());
    return;
}
$zx_text = is_string($settings['button_text'] ?? null) ? trim($settings['button_text']) : '';
$zx_text_filter = static fn($text) => $zx_text !== '' ? $zx_text : $text;
add_filter('woocommerce_product_single_add_to_cart_text', $zx_text_filter, 99);
$zx_html = Product::with($zx_product, static function (): void {
    woocommerce_template_single_add_to_cart();
});
remove_filter('woocommerce_product_single_add_to_cart_text', $zx_text_filter, 99);

$zx_ajax = !array_key_exists('ajax', $settings) || !empty($settings['ajax']);
if ($zx_ajax && function_exists('wp_enqueue_script')) {
    \Zadex\WooCommerce\WooCommerce::asset('wc-add-to-cart'); // provides wc_add_to_cart_params + the added_to_cart handlers
    \Zadex\WooCommerce\WooCommerce::asset('wc-cart-fragments');
}
$zx_classes = ['zx-add-to-cart--' . (($settings['layout'] ?? 'inline') === 'stacked' ? 'stacked' : 'inline'), 'zx-add-to-cart--' . $zx_product->get_type()];
if (array_key_exists('show_quantity', $settings) && empty($settings['show_quantity'])) {
    $zx_classes[] = 'zx-add-to-cart--no-qty';
}
$zx_attrs = preg_replace('/\bclass="/', 'class="' . esc_attr(implode(' ', $zx_classes)) . ' ', Product::woo_attrs($attrs), 1) ?? $attrs;
$zx_attrs .= ' data-product-id="' . esc_attr((string) (int) $zx_product->get_id()) . '"' . ($zx_ajax ? ' data-zx-ajax="1"' : '');
// WooCommerce's own form is stored by Kses::protect() and restored at the output boundary.
echo wp_kses('<div ' . $zx_attrs . '>' . \Zadex\Frontend\Kses::protect((string) $zx_html) . "</div>\n", \Zadex\Frontend\Kses::allowed_html());
