<?php
defined('ABSPATH') || exit;

class LFLISTER_Capabilities {
    const VERSION = 1;
    const OPTION_KEY = 'lflister_caps_version';

    const CAPS = [
        'manage_lflister',
        'lflister_edit_listings',
        'lflister_sync_listings',
        'lflister_connect_account',
        'lflister_manage_orders',
        'lflister_manage_messages',
        'lflister_manage_settings',
    ];

    public static function init(): void {
        add_action('admin_init', [self::class, 'maybe_install_caps']);
    }

    public static function maybe_install_caps(): void {
        if (!current_user_can('manage_options')) return;
        // The stored version alone is not enough: a build carrying more
        // capabilities than the one that stamped the option would otherwise
        // never grant them, and every screen gated on a missing one answers 403.
        if ((int) get_option(self::OPTION_KEY, 0) >= self::VERSION && self::administrator_has_all()) return;
        self::install_caps();
    }

    private static function administrator_has_all(): bool {
        $role = get_role('administrator');
        if (!$role) return true;
        foreach (self::CAPS as $cap) {
            if (!$role->has_cap($cap)) return false;
        }
        return true;
    }

    /**
     * Grant the plugin capabilities to the administrator role.
     *
     * There is no current_user_can() check here on purpose. This method is
     * also an activation hook callback, and an activation from the command
     * line or a provisioning script has no current user: such a check would
     * fail, no capability would be granted, and every screen and REST endpoint
     * gated on an lflister_* capability would answer 403. The check lives in
     * maybe_install_caps(), which runs on admin_init. This method is only
     * called from there or from the activation hook, both admin contexts.
     */
    public static function install_caps(): void {
        $role = get_role('administrator');
        if (!$role) return;
        foreach (self::CAPS as $cap) {
            if (!$role->has_cap($cap)) $role->add_cap($cap);
        }
        update_option(self::OPTION_KEY, self::VERSION, false);
    }

    public static function user_can(string $cap, ?int $user_id = null): bool {
        if ($user_id === null) return current_user_can($cap);
        return user_can($user_id, $cap);
    }
}
