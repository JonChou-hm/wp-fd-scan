<?php
/**
 * Purchase summary (WooCommerce, T154): the order of the checkout `order-received` endpoint (the thank-you page):
 * message, WooCommerce's order overview list, order details table (`woocommerce_order_details_table`: items,
 * totals, customer addresses). The order is only shown with its order key (`?key=`), like WooCommerce does; editors
 * with manage_woocommerce preview the latest order in the editor. Nothing is printed on other pages.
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
use Zadex\WooCommerce\Orders;
use Zadex\WooCommerce\Product;

if (!function_exists('wc_get_order')) {
    return;
}
$zx_order = Orders::received();
if (!$zx_order && Product::previewing()) {
    $zx_order = Orders::preview();
}
if (!$zx_order) {
    if (Product::previewing()) {
        echo wp_kses('<div ' . $attrs . '><p class="zx-woo-placeholder">' . esc_html__('The order summary appears on the order received page. Place an order to preview it here.', 'zadex') . '</p></div>', \Zadex\Frontend\Kses::allowed_html());
    }
    return;
}
$zx_on = static fn(string $key): bool => !array_key_exists($key, $settings) || !empty($settings[$key]);
$zx_classes = $zx_on('show_customer') ? [] : ['zx-purchase-summary--no-customer'];
$zx_attrs = Product::woo_attrs($attrs);
if ($zx_classes) {
    $zx_attrs = preg_replace('/\bclass="/', 'class="' . esc_attr(implode(' ', $zx_classes)) . ' ', $zx_attrs, 1) ?? $zx_attrs;
}
$zx_message = trim((string) ($settings['message'] ?? ''));
$zx_html = '<div ' . $zx_attrs . ' data-order="' . esc_attr((string) (int) $zx_order->get_id()) . '"><div class="woocommerce-order">';
if ($zx_message !== '') {
    $zx_html .= '<p class="zx-purchase-summary__message woocommerce-notice woocommerce-notice--success woocommerce-thankyou-order-received">' . wp_kses_post($zx_message) . '</p>';
}
if ($zx_on('show_overview')) {
    $zx_html .= Orders::overview($zx_order);
}
if ($zx_on('show_details') && function_exists('woocommerce_order_details_table')) {
    // WooCommerce template output: stored by protect() and restored at the output boundary.
    ob_start();
    woocommerce_order_details_table($zx_order->get_id());
    $zx_html .= \Zadex\Frontend\Kses::protect((string) ob_get_clean());
}
$zx_html .= '</div></div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
