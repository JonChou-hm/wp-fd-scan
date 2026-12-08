<?php

if (!defined('ABSPATH')) {
    exit;
}

class Odpovidej_Options
{
    public const OPTION_NAME = 'odpovidej_options';
    public const NOTICE_TRANSIENT = 'odpovidej_admin_notice';

    public static function init(): void
    {
        if (get_option(self::OPTION_NAME) === false) {
            add_option(self::OPTION_NAME, self::defaults());
        }
    }

    public static function defaults(): array
    {
        return [
            'auth_token' => '',
            'api_key' => '',
            'display_mode' => 'global',
            'include_rules' => [],
            'exclude_rules' => [],
            'setup_completed' => false,
            'settings_basic_completed' => false,
            'settings_appearance_completed' => false,
            'settings_instructions_completed' => false,
            'resources_count' => 0,
            'last_inbox_view' => '',
            'unread_conversations_count' => 0,
            'cached_plan_id' => 0,
            'cached_plan_name' => '',
            // -1 means "no limit" (a null chatLimitPerMonth from the API) -
            // kept distinct from 0/unset since 0 would misleadingly render
            // as "0 z 0".
            'cached_chat_limit' => -1,
            'cached_chat_used' => 0,
            'last_synced_at' => '',
            'user_email' => '',
            'user_name' => '',
            'company_name' => '',
            'domain' => '',
            // Off by default - Microsoft Clarity (session recording) must
            // only load in wp-admin once the site admin has explicitly
            // opted in, per the WordPress.org plugin directory's guideline
            // against contacting external servers without consent.
            'analytics_opt_in' => false,
        ];
    }

    public static function get_all(): array
    {
        return wp_parse_args(get_option(self::OPTION_NAME, []), self::defaults());
    }

    public static function get(string $key, $default = null)
    {
        $options = self::get_all();
        return $options[$key] ?? $default;
    }

    public static function update(array $data): void
    {
        $options = array_merge(self::get_all(), $data);
        update_option(self::OPTION_NAME, self::sanitize($options));
    }

    public static function reset(): void
    {
        update_option(self::OPTION_NAME, self::defaults());
    }

    public static function sanitize(array $options): array
    {
        $defaults = self::defaults();

        $sanitized = wp_parse_args($options, $defaults);
        $sanitized['auth_token'] = sanitize_text_field((string) $sanitized['auth_token']);
        $sanitized['api_key'] = sanitize_text_field((string) $sanitized['api_key']);
        $sanitized['display_mode'] = in_array($sanitized['display_mode'], ['global', 'global_admin', 'admin_only', 'custom'], true) ? $sanitized['display_mode'] : 'global';
        $sanitized['setup_completed'] = (bool) $sanitized['setup_completed'];
        $sanitized['settings_basic_completed'] = (bool) $sanitized['settings_basic_completed'];
        $sanitized['settings_appearance_completed'] = (bool) $sanitized['settings_appearance_completed'];
        $sanitized['settings_instructions_completed'] = (bool) $sanitized['settings_instructions_completed'];
        $sanitized['resources_count'] = (int) $sanitized['resources_count'];
        $sanitized['last_inbox_view'] = sanitize_text_field((string) $sanitized['last_inbox_view']);
        $sanitized['unread_conversations_count'] = max(0, (int) $sanitized['unread_conversations_count']);
        $sanitized['cached_plan_id'] = (int) $sanitized['cached_plan_id'];
        $sanitized['cached_plan_name'] = sanitize_text_field((string) $sanitized['cached_plan_name']);
        $sanitized['cached_chat_limit'] = (int) $sanitized['cached_chat_limit'];
        $sanitized['cached_chat_used'] = max(0, (int) $sanitized['cached_chat_used']);
        $sanitized['last_synced_at'] = sanitize_text_field((string) $sanitized['last_synced_at']);
        $sanitized['user_email'] = sanitize_email((string) $sanitized['user_email']);
        $sanitized['user_name'] = sanitize_text_field((string) $sanitized['user_name']);
        $sanitized['company_name'] = sanitize_text_field((string) $sanitized['company_name']);
        $sanitized['domain'] = sanitize_text_field((string) $sanitized['domain']);
        $sanitized['analytics_opt_in'] = (bool) $sanitized['analytics_opt_in'];

        foreach (['include_rules', 'exclude_rules'] as $rules_key) {
            $rules = is_array($sanitized[$rules_key]) ? $sanitized[$rules_key] : [];
            $sanitized[$rules_key] = array_values(array_filter(array_map('sanitize_text_field', $rules)));
        }

        return $sanitized;
    }

    public static function set_notice(string $type, string $message): void
    {
        set_transient(self::NOTICE_TRANSIENT, [
            'type' => $type,
            'message' => $message,
        ], MINUTE_IN_SECONDS * 5);
    }

    public static function pull_notice(): ?array
    {
        $notice = get_transient(self::NOTICE_TRANSIENT);
        if (!$notice) {
            return null;
        }

        delete_transient(self::NOTICE_TRANSIENT);
        return $notice;
    }
}
