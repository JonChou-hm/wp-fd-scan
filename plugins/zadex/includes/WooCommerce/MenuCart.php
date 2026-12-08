<?php
namespace Zadex\WooCommerce;

defined('ABSPATH') || exit;

/**
 * Menu cart (T154): count / subtotal markup shared by widgets/menu-cart/render.php and the WooCommerce cart
 * fragments (`woocommerce_add_to_cart_fragments`), so the header updates after an AJAX add to cart without a reload.
 *
 * Fragments: `span.zx-menu-cart__count`, `span.zx-menu-cart__subtotal` (the mini cart itself is WooCommerce's own
 * `div.widget_shopping_cart_content` fragment).
 */
final class MenuCart
{
    public static function count(): int
    {
        $cart = self::cart();
        return $cart ? (int) $cart->get_cart_contents_count() : 0;
    }

    public static function subtotal(): string
    {
        $cart = self::cart();
        return $cart ? (string) $cart->get_cart_subtotal() : (function_exists('wc_price') ? (string) wc_price(0) : '0');
    }

    public static function count_html(?int $count = null): string
    {
        $count = $count ?? self::count();
        /* translators: %d: number of items in the cart */
        $label = sprintf(_n('%d item', '%d items', $count, 'zadex'), $count);
        return '<span class="zx-menu-cart__count" data-count="' . $count . '" aria-label="' . esc_attr($label) . '">' . $count . '</span>';
    }

    public static function subtotal_html(?string $subtotal = null): string
    {
        return '<span class="zx-menu-cart__subtotal">' . wp_kses_post($subtotal ?? self::subtotal()) . '</span>';
    }

    /** @param array<string, string> $fragments */
    public static function fragments($fragments): array
    {
        $fragments = is_array($fragments) ? $fragments : [];
        $fragments['span.zx-menu-cart__count'] = self::count_html();
        $fragments['span.zx-menu-cart__subtotal'] = self::subtotal_html();
        return $fragments;
    }

    /** WooCommerce mini cart (the `div.widget_shopping_cart_content` fragment target). */
    public static function mini_cart(): string
    {
        if (!function_exists('woocommerce_mini_cart') || !self::cart()) {
            return '<div class="widget_shopping_cart_content"></div>';
        }
        ob_start();
        woocommerce_mini_cart();
        return '<div class="widget_shopping_cart_content">' . ob_get_clean() . '</div>';
    }

    /** @return \WC_Cart|null */
    public static function cart(): ?object
    {
        if (!function_exists('WC')) {
            return null;
        }
        $wc = WC();
        if (is_object($wc) && !isset($wc->cart) && Product::previewing() && function_exists('wc_load_cart')) {
            wc_load_cart(); // REST previews: WooCommerce only loads the cart for frontend requests
        }
        return is_object($wc) && isset($wc->cart) && is_object($wc->cart) ? $wc->cart : null;
    }
}
