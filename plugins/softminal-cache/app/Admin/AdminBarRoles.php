<?php

namespace SoftminalCache\App\Admin;

use SoftminalCache\App\Cache\Config;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Who sees the Purge menu in the admin bar. Administrators (anyone who can manage_options) always do;
 * the setting `admin_bar_roles` adds other roles, for example editors who publish and want to check a page.
 * Those users can purge from the admin bar only: the plugin's screen and REST API stay admin-only.
 */
final class AdminBarRoles
{
    /** Most roles kept; a site never has this many that matter. */
    const MAX = 30;

    /**
     * Role names as WordPress stores them (lower case letters, digits, `_` and `-`). Administrators are
     * always allowed, so `administrator` is not kept.
     *
     * @param array<int|string, mixed> $roles
     * @return list<string>
     */
    public static function sanitize(array $roles): array
    {
        $clean = [];
        foreach ($roles as $role) {
            $role = strtolower(trim(is_scalar($role) ? (string) $role : ''));
            if ($role === '' || $role === 'administrator' || strlen($role) > 60 || !preg_match('/^[a-z0-9_-]+$/', $role)) {
                continue;
            }
            $clean[] = $role;
        }

        return array_slice(array_values(array_unique($clean)), 0, self::MAX);
    }

    /** Whether the current user may use the admin-bar Purge menu. */
    public static function canPurge(): bool
    {
        if (current_user_can('manage_options')) {
            return true;
        }
        if (!is_user_logged_in()) {
            return false;
        }
        $allowed = Config::get()['admin_bar_roles'];
        if ($allowed === []) {
            return false;
        }
        $user = wp_get_current_user();

        return array_intersect(array_map('strval', (array) $user->roles), $allowed) !== [];
    }

    /**
     * Roles the screen can offer: every role on the site except administrator.
     *
     * @return list<array{slug: string, name: string}>
     */
    public static function choices(): array
    {
        $choices = [];
        foreach (wp_roles()->get_names() as $slug => $name) {
            if ($slug === 'administrator') {
                continue;
            }
            $choices[] = ['slug' => (string) $slug, 'name' => translate_user_role((string) $name)];
        }

        return $choices;
    }
}
