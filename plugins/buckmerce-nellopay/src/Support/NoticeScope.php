<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Support;

/**
 * Where an admin notice of the plugin may appear: the Dashboard, the Plugins screen and the
 * WooCommerce screens — the places where a merchant deals with payments and plugins. The rest of
 * the WordPress admin stays free of them.
 */
final class NoticeScope
{
    public static function applies(): bool
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen instanceof \WP_Screen) {
            return false;
        }
        // WooCommerce pages and the order screens are recognised by their menu parent, which,
        // unlike a screen ID, does not depend on the translation of a menu title.
        return in_array($screen->id, array('dashboard', 'plugins'), true)
            || 'woocommerce' === $screen->parent_base
            || 'shop_order' === $screen->post_type;
    }
}
