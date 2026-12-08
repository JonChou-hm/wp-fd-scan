<?php
/**
 * My account (WooCommerce, T153): WooCommerce's account shortcode output (`WC_Shortcodes::my_account()`): login /
 * register forms for visitors, the navigation + endpoints (orders, downloads, addresses, account details) for
 * customers. A page holding this widget counts as the account page (`woocommerce_is_account_page`).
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
use Zadex\WooCommerce\Product;

if (!class_exists('WC_Shortcodes')) {
    return;
}
MenuCart::cart();
$zx_html = (string) WC_Shortcodes::my_account([]);
$zx_nav = ($settings['nav_position'] ?? 'start') === 'top' ? 'top' : 'start';
$zx_attrs = preg_replace('/\bclass="/', 'class="zx-woo-page zx-my-account--nav-' . esc_attr($zx_nav) . ' ', Product::woo_attrs($attrs), 1) ?? $attrs;

$zx_out = '<div ' . $zx_attrs . '>' . \Zadex\Frontend\Kses::protect($zx_html) . '</div>';
echo wp_kses($zx_out, \Zadex\Frontend\Kses::allowed_html()) . "\n";
