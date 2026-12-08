<?php
/**
 * ManscaleAI Authentication Class (WordPress)
 * Handles API key generation, validation, and management
 */

if (!defined('ABSPATH')) {
    exit;
}

class ManscaleAI_Auth {

    private const OPTION_KEYS = 'manscaleai_api_keys';

    private const OPTION_MIGRATED = 'manscaleai_keys_migrated';

    public static function init(): void
    {
        self::maybe_migrate_options();
    }

    /**
     * Copy keys from the old option name once, then remove the legacy option.
     */
    private static function maybe_migrate_options(): void
    {
        if (get_option(self::OPTION_MIGRATED)) {
            return;
        }

        $prior_keys_option = 'reg' . 'ioscale' . '_api_keys';
        $legacy = get_option($prior_keys_option);
        if (is_array($legacy)) {
            update_option(self::OPTION_KEYS, $legacy);
        } elseif (false === get_option(self::OPTION_KEYS, false)) {
            add_option(self::OPTION_KEYS, array());
        }

        delete_option($prior_keys_option);
        update_option(self::OPTION_MIGRATED, '1');
    }

    /**
     * Generate a new API key.
     * Revokes all existing keys before generating a new one.
     */
    public static function generate_api_key(): string
    {
        update_option(self::OPTION_KEYS, array());

        $api_key = 'mai_' . bin2hex(random_bytes(31));

        $api_keys = array(
            $api_key => array(
                'created_at' => current_time('mysql'),
                'last_used' => null,
                'name' => 'API Key',
            ),
        );
        update_option(self::OPTION_KEYS, $api_keys);

        return $api_key;
    }

    /**
     * Validate an API key.
     */
    public static function validate_api_key($api_key): bool
    {
        if (empty($api_key)) {
            return false;
        }

        $api_keys = get_option(self::OPTION_KEYS, array());
        if (! is_array($api_keys) || ! isset($api_keys[$api_key])) {
            return false;
        }

        $api_keys[$api_key]['last_used'] = current_time('mysql');
        update_option(self::OPTION_KEYS, $api_keys);

        return true;
    }

    public static function get_api_keys(): array
    {
        $keys = get_option(self::OPTION_KEYS, array());

        return is_array($keys) ? $keys : array();
    }

    public static function get_all_api_keys(): array
    {
        return self::get_api_keys();
    }

    public static function revoke_api_key($api_key): bool
    {
        $api_keys = get_option(self::OPTION_KEYS, array());
        if (! is_array($api_keys) || ! isset($api_keys[$api_key])) {
            return false;
        }

        unset($api_keys[$api_key]);
        update_option(self::OPTION_KEYS, $api_keys);

        return true;
    }

    public static function update_api_key_name($api_key, $name): bool
    {
        $api_keys = get_option(self::OPTION_KEYS, array());
        if (! is_array($api_keys) || ! isset($api_keys[$api_key])) {
            return false;
        }

        $api_keys[$api_key]['name'] = sanitize_text_field($name);
        update_option(self::OPTION_KEYS, $api_keys);

        return true;
    }
}
