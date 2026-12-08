<?php

declare(strict_types=1);

namespace CookieDesk\WordPress;

use WP_Upgrader;

final class Lifecycle
{
    public static function activate(bool $networkWide = false): void
    {
        /** Never replace existing settings or enable a new site during activation/update. */
        add_option(Configuration::OPTION_NAME, Settings::defaults(), '', false);
        do_action('cookiedesk_cmp_lifecycle_changed', 'activated', get_current_blog_id(), $networkWide);
    }

    public static function deactivate(bool $networkWide = false): void
    {
        do_action('cookiedesk_cmp_lifecycle_changed', 'deactivated', get_current_blog_id(), $networkWide);
    }

    /** @param array{action?: string, type?: string, plugin?: string, plugins?: list<string>} $context */
    public static function updated(WP_Upgrader $upgrader, array $context): void
    {
        if (($context['action'] ?? null) !== 'update' || ($context['type'] ?? null) !== 'plugin') {
            return;
        }
        $plugins = is_array($context['plugins'] ?? null) ? $context['plugins'] : [$context['plugin'] ?? null];
        if (in_array('cookiedesk-cmp/cookiedesk-cmp.php', $plugins, true)) {
            do_action('cookiedesk_cmp_lifecycle_changed', 'updated', get_current_blog_id(),
                function_exists('is_plugin_active_for_network') && is_plugin_active_for_network('cookiedesk-cmp/cookiedesk-cmp.php'));
        }
    }
}
