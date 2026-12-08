<?php
defined('ABSPATH') || exit;

/**
 * Per-user interface preferences, stored in the lflister_prefs_v2 user meta.
 * The default shape is:
 *   quick_actions[], sidebar_items[], density='standard',
 *   show_badge_counts=true,
 *   default_currency='EUR', list_saved_views[].
 */
class LFLISTER_Prefs {
    const META_KEY = 'lflister_prefs_v2';
    const META_MIGRATED = 'lflister_prefs_migrated_v2';

    const DEFAULTS = [
        'quick_actions'     => [],
        'sidebar_items'     => [],
        'density'           => 'standard',
        'show_badge_counts' => true,
        'default_currency'  => 'EUR',
        'list_saved_views'  => [],
    ];

    public static function get(?int $user_id = null): array {
        if ($user_id === null) $user_id = get_current_user_id();
        if (!$user_id) return self::DEFAULTS;
        $stored = get_user_meta($user_id, self::META_KEY, true);
        if (!is_array($stored) || empty($stored)) return self::DEFAULTS;
        return array_replace_recursive(self::DEFAULTS, $stored);
    }

    public static function patch(array $partial, ?int $user_id = null): array {
        if (!current_user_can('manage_lflister')) return self::DEFAULTS;
        if ($user_id === null) $user_id = get_current_user_id();
        if (!$user_id) return self::DEFAULTS;
        $current = self::get($user_id);
        // Only the keys DEFAULTS declares, each with the type it declares;
        // a list is replaced whole (a recursive merge kept the tail of a
        // longer old list), and a value of the wrong type is dropped.
        $clean = [];
        foreach ($partial as $key => $value) {
            if (!is_string($key) || !array_key_exists($key, self::DEFAULTS)) continue;
            $default = self::DEFAULTS[$key];
            if (is_array($default)) {
                if (!is_array($value)) continue;
                $clean[$key] = array_values($value);
            } elseif (is_bool($default)) {
                if (!is_bool($value) && !in_array($value, [0, 1, '0', '1'], true)) continue;
                $clean[$key] = (bool) $value;
            } elseif (is_string($default)) {
                if (!is_string($value)) continue;
                $clean[$key] = sanitize_text_field($value);
            }
        }
        $merged = array_replace($current, $clean);
        update_user_meta($user_id, self::META_KEY, $merged);
        return $merged;
    }

}
