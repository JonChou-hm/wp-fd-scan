<?php
/**
 * Menu cart (WooCommerce, T154): toggle (icon + count + subtotal) and WooCommerce's mini cart in an off-canvas
 * panel or a dropdown (`mode: link` = plain link to the cart page). Count / subtotal / mini cart are WooCommerce
 * cart fragments (includes/WooCommerce/MenuCart.php), refreshed by wc-cart-fragments after AJAX add to cart;
 * frontend.ts opens / closes the panel (Escape, overlay, close button) and can open it after an add to cart.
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
use Zadex\WooCommerce\MenuCart;

$zx_icons = [
    'bag'    => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
    'cart'   => '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
    'basket' => '<path d="m15 11-1 9"/><path d="m19 11-4-7"/><path d="M2 11h20"/><path d="m3.5 11 1.6 7.4a2 2 0 0 0 2 1.6h9.8a2 2 0 0 0 2-1.6l1.7-7.4"/><path d="M4.5 15.5h15"/><path d="m5 11 4-7"/><path d="m9 11 1 9"/>',
];
$zx_icon = $zx_icons[$settings['icon'] ?? 'bag'] ?? $zx_icons['bag'];
$zx_mode = in_array($settings['mode'] ?? '', ['offcanvas', 'dropdown', 'link'], true) ? $settings['mode'] : 'offcanvas';
$zx_side = ($settings['side'] ?? 'end') === 'start' ? 'start' : 'end';
$zx_on = static fn(string $key, bool $default = true): bool => array_key_exists($key, $settings) ? !empty($settings[$key]) : $default;
$zx_id = 'zx-mc-' . preg_replace('/[^a-z0-9]/i', '', (string) ($element['id'] ?? 'x'));
$zx_title = trim((string) ($settings['title'] ?? ''));
$zx_count = MenuCart::count();
$zx_cart_url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : '#';

if (function_exists('wp_enqueue_script')) {
    \Zadex\WooCommerce\WooCommerce::asset('wc-cart-fragments');
}
$zx_classes = ['zx-menu-cart--' . $zx_mode, 'zx-menu-cart--side-' . $zx_side];
if ($zx_on('hide_empty_count', false)) {
    $zx_classes[] = 'zx-menu-cart--hide-empty';
}
$zx_attrs = preg_replace('/\bclass="/', 'class="' . esc_attr(implode(' ', $zx_classes)) . ' ', $attrs, 1) ?? $attrs;
$zx_attrs .= ' data-mode="' . esc_attr($zx_mode) . '"' . ($zx_on('open_on_add') && $zx_mode === 'offcanvas' ? ' data-open-on-add="1"' : '');
$zx_inner = '<span class="zx-menu-cart__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $zx_icon . '</svg></span>'
    . ($zx_on('show_subtotal') ? MenuCart::subtotal_html() : '')
    . ($zx_on('show_count') ? MenuCart::count_html($zx_count) : '');

$zx_out = '<div ' . $zx_attrs . '>';
if ($zx_mode === 'link') {
    $zx_out .= '<a class="zx-menu-cart__toggle" href="' . esc_url($zx_cart_url) . '" aria-label="' . esc_attr__('Cart', 'zadex') . '">' . $zx_inner . "</a>\n";
} else {
    $zx_out .= '<button type="button" class="zx-menu-cart__toggle has-text-color has-background" aria-expanded="false" aria-controls="' . esc_attr($zx_id) . '" aria-label="' . esc_attr__('Cart', 'zadex') . '">' . $zx_inner . "</button>\n"
        . ($zx_mode === 'offcanvas' ? '<div class="zx-menu-cart__overlay" hidden></div>' : '')
        . '<div class="zx-menu-cart__panel" id="' . esc_attr($zx_id) . '" role="dialog" aria-label="' . esc_attr($zx_title !== '' ? $zx_title : __('Cart', 'zadex')) . "\" hidden>\n"
        . '<div class="zx-menu-cart__head">' . ($zx_title !== '' ? '<span class="zx-menu-cart__title">' . esc_html($zx_title) . '</span>' : '')
        . '<button type="button" class="zx-menu-cart__close has-text-color has-background" aria-label="' . esc_attr__('Close', 'zadex') . '"><svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button></div>' . "\n"
        . '<div class="zx-menu-cart__body woocommerce widget_shopping_cart">' . \Zadex\Frontend\Kses::protect(MenuCart::mini_cart()) . "</div>\n"
        . "</div>\n";
}
$zx_out .= '</div>';
echo wp_kses($zx_out, \Zadex\Frontend\Kses::allowed_html()) . "\n";
