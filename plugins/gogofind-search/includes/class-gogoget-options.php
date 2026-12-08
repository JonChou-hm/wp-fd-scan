<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plugin options (wp_options wrappers).
 */
class GogoGet_Options
{
    public const OPT_API_KEY = 'gogoget_api_key';
    public const OPT_ORG_ID = 'gogoget_org_id';
    public const OPT_CONNECT_TOKEN = 'gogoget_connect_token';
    public const OPT_INSTALL_MODE = 'gogoget_install_mode';
    public const OPT_FLOATING_ENABLED = 'gogoget_floating_enabled';
    public const OPT_SITE_LINKED = 'gogoget_site_linked';
    public const OPT_FRESH_CONNECT = 'gogoget_fresh_connect';
    public const OPT_THEME_COLOR = 'gogoget_theme_color';
    public const OPT_SEARCH_LABEL = 'gogoget_search_label';
    public const OPT_AI_SEARCH_MODE = 'gogoget_ai_search_mode';
    /** 1 while the merchant has chosen in-content but has not confirmed the block is placed. */
    public const OPT_PLACEMENT_PENDING = 'gogoget_placement_pending';

    public const MODE_FLOATING = 'FLOATING_EMBED';
    public const MODE_IN_CONTENT = 'IN_CONTENT';
    public const DEFAULT_THEME_COLOR = '0984e3';

    public static function get_api_key(): string
    {
        return (string) get_option(self::OPT_API_KEY, '');
    }

    public static function set_api_key(string $key): void
    {
        update_option(self::OPT_API_KEY, sanitize_text_field($key));
    }

    public static function get_org_id(): int
    {
        return (int) get_option(self::OPT_ORG_ID, 0);
    }

    public static function set_org_id(int $org_id): void
    {
        update_option(self::OPT_ORG_ID, $org_id);
    }

    public static function get_connect_token(): string
    {
        return (string) get_option(self::OPT_CONNECT_TOKEN, '');
    }

    public static function set_connect_token(string $token): void
    {
        update_option(self::OPT_CONNECT_TOKEN, sanitize_text_field($token));
    }

    public static function is_connected(): bool
    {
        return self::get_connect_token() !== '' && self::get_org_id() > 0;
    }

    public static function get_raw_install_mode(): string
    {
        $mode = (string) get_option(self::OPT_INSTALL_MODE, self::MODE_FLOATING);
        return in_array($mode, [self::MODE_FLOATING, self::MODE_IN_CONTENT], true)
            ? $mode
            : self::MODE_FLOATING;
    }

    public static function is_raw_floating_enabled(): bool
    {
        return get_option(self::OPT_FLOATING_ENABLED, '0') === '1';
    }

    /**
     * Resolve install mode for delivery.
     * A pending in-content switch still delivers the floating button until placement is confirmed.
     * When floating is off but an API key exists, treat the site as in-content.
     */
    public static function get_install_mode(): string
    {
        if (self::is_incontent_pending()) {
            return self::MODE_FLOATING;
        }

        $mode = self::get_raw_install_mode();
        if (
            $mode === self::MODE_FLOATING
            && !self::is_raw_floating_enabled()
            && self::get_api_key() !== ''
        ) {
            return self::MODE_IN_CONTENT;
        }

        return $mode;
    }

    /** Mode the settings form should show, including an unfinished switch to in-content. */
    public static function shown_install_mode(): string
    {
        if (self::is_incontent_pending()) {
            return self::MODE_IN_CONTENT;
        }
        return self::get_install_mode();
    }

    public static function is_incontent_pending(): bool
    {
        return get_option(self::OPT_PLACEMENT_PENDING, '0') === '1';
    }

    public static function set_install_mode(string $mode): void
    {
        if (!in_array($mode, [self::MODE_FLOATING, self::MODE_IN_CONTENT], true)) {
            $mode = self::MODE_FLOATING;
        }
        update_option(self::OPT_INSTALL_MODE, $mode);
    }

    /**
     * Apply floating vs in-content delivery.
     * When $defer_in_content is true, remember the in-content choice but keep the floating
     * button on until the merchant confirms the block or shortcode is placed.
     */
    public static function apply_install_mode(string $mode, bool $defer_in_content = false): void
    {
        if ($mode === self::MODE_IN_CONTENT && $defer_in_content) {
            update_option(self::OPT_PLACEMENT_PENDING, '1');
            self::set_install_mode(self::MODE_FLOATING);
            return;
        }

        delete_option(self::OPT_PLACEMENT_PENDING);
        if ($mode === self::MODE_IN_CONTENT) {
            self::set_install_mode(self::MODE_IN_CONTENT);
            self::set_floating_enabled(false);
            return;
        }

        self::set_install_mode(self::MODE_FLOATING);
        self::set_floating_enabled(true);
    }

    /**
     * Fix stored options when mode and floating flag disagree (legacy or partial saves).
     * Leave an unfinished in-content switch alone.
     */
    public static function reconcile_install_mode(): void
    {
        if (self::is_incontent_pending()) {
            return;
        }

        $stored = self::get_raw_install_mode();
        $floating = self::is_raw_floating_enabled();
        $has_key = self::get_api_key() !== '';

        if (!$has_key) {
            return;
        }

        if ($stored === self::MODE_FLOATING && !$floating) {
            self::set_install_mode(self::MODE_IN_CONTENT);
            return;
        }

        if ($stored === self::MODE_IN_CONTENT && $floating) {
            self::set_floating_enabled(false);
        }
    }

    public static function is_floating_enabled(): bool
    {
        return self::get_install_mode() === self::MODE_FLOATING
            && self::is_raw_floating_enabled()
            && self::get_api_key() !== '';
    }

    public static function is_in_content_active(): bool
    {
        return self::get_install_mode() === self::MODE_IN_CONTENT
            && self::get_api_key() !== '';
    }

    public static function set_floating_enabled(bool $enabled): void
    {
        update_option(self::OPT_FLOATING_ENABLED, $enabled ? '1' : '0');
    }

    /** Accent color as 6-digit hex without #. */
    public static function get_theme_color(): string
    {
        $raw = strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string) get_option(self::OPT_THEME_COLOR, self::DEFAULT_THEME_COLOR)) ?? '');
        if (strlen($raw) === 3) {
            $raw = $raw[0] . $raw[0] . $raw[1] . $raw[1] . $raw[2] . $raw[2];
        }
        return strlen($raw) === 6 ? $raw : self::DEFAULT_THEME_COLOR;
    }

    public static function set_theme_color(string $hex): void
    {
        update_option(self::OPT_THEME_COLOR, self::normalize_theme_color($hex));
    }

    public static function normalize_theme_color(string $hex): string
    {
        $raw = strtolower(preg_replace('/[^a-fA-F0-9]/', '', $hex) ?? '');
        if (strlen($raw) === 3) {
            $raw = $raw[0] . $raw[0] . $raw[1] . $raw[1] . $raw[2] . $raw[2];
        }
        return strlen($raw) === 6 ? $raw : self::DEFAULT_THEME_COLOR;
    }

    public static function get_search_label(): string
    {
        $label = trim((string) get_option(self::OPT_SEARCH_LABEL, 'Search'));
        return $label !== '' ? $label : 'Search';
    }

    public static function set_search_label(string $label): void
    {
        $label = sanitize_text_field($label);
        update_option(self::OPT_SEARCH_LABEL, $label !== '' ? $label : 'Search');
    }

    /**
     * keyword | ai | auto. Legacy true/false from older embeds map to ai/keyword.
     */
    public static function normalize_ai_search_mode($raw): string
    {
        $value = strtolower(trim((string) $raw));
        if (in_array($value, ['ai', 'true', '1', 'yes', 'on'], true)) {
            return 'ai';
        }
        if ($value === 'auto') {
            return 'auto';
        }
        return 'keyword';
    }

    public static function get_ai_search_mode(): string
    {
        return self::normalize_ai_search_mode(get_option(self::OPT_AI_SEARCH_MODE, 'keyword'));
    }

    public static function set_ai_search_mode(string $mode): void
    {
        update_option(self::OPT_AI_SEARCH_MODE, self::normalize_ai_search_mode($mode));
    }

    public static function disconnect(): void
    {
        if (class_exists('GogoGet_Api')) {
            GogoGet_Api::forget_read_cache();
        }
        delete_option(self::OPT_CONNECT_TOKEN);
        delete_option(self::OPT_ORG_ID);
        delete_option(self::OPT_SITE_LINKED);
        delete_option(self::OPT_FRESH_CONNECT);
        delete_option(self::OPT_PLACEMENT_PENDING);
        self::set_api_key('');
        self::set_floating_enabled(false);
    }
}
