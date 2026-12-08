<?php
defined('ABSPATH') || exit;

class LFLISTER_Feature_Flags {
    const OPTION_KEY = 'lflister_feature_flags';

    const DEFAULTS = [
        'legacy_fallback' => true,
    ];

    public static function register_defaults(): void {
        // Activation hook entry. add_option only writes when the option is
        // missing, so this needs no capability check.
        add_option(self::OPTION_KEY, self::DEFAULTS, '', false);
    }

    public static function all(): array {
        $stored = get_option(self::OPTION_KEY, self::DEFAULTS);
        if (!is_array($stored)) $stored = [];
        return array_merge(self::DEFAULTS, $stored);
    }

    public static function is_enabled(string $flag): bool {
        $flags = self::all();
        return !empty($flags[$flag]);
    }

    public static function set(string $flag, bool $value): void {
        if (!current_user_can('manage_options')) return;
        $flags = self::all();
        $flags[$flag] = $value;
        update_option(self::OPTION_KEY, $flags, false);
    }
}
