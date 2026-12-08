<?php
/**
 * Strict data sanitization and validation engine for Mobile Footer Builder.
 *
 * Ensures all settings conform to type specifications, valid ranges,
 * and allowed white-lists before being written to wp_options.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes/admin
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Sanitizer {

    /**
     * Maximum allowed navigation items in the footer.
     */
    public const MAX_ITEMS = 5;

    /**
     * Allowed position choices.
     */
    public const ALLOWED_POSITIONS = ['bottom', 'top'];

    /**
     * Allowed box-shadow choices.
     */
    public const ALLOWED_SHADOWS = ['none', 'subtle', 'medium', 'strong'];

    /**
     * Allowed visual style modes.
     */
    public const ALLOWED_STYLES = ['solid', 'floating', 'rounded', 'pill', 'glass'];

    /**
     * Allowed width modes.
     */
    public const ALLOWED_WIDTH_MODES = ['full', 'contained'];

    /**
     * Allowed typography font stacks.
     */
    public const ALLOWED_FONTS = ['system-ui', 'sans-serif', 'serif', 'monospace'];

    /**
     * Allowed font weights.
     */
    public const ALLOWED_FONT_WEIGHTS = ['400', '500', '600', '700'];

    /**
     * Allowed link target values.
     */
    public const ALLOWED_TARGETS = ['_self', '_blank'];

    /**
     * Retrieve allowed link types (extensible via filter).
     *
     * @return array<string>
     */
    public static function get_allowed_link_types(): array {
        $action_types = class_exists('DesignMatra_Mobile_Footer_Builder_Actions')
            ? DesignMatra_Mobile_Footer_Builder_Actions::get_allowed_action_types()
            : ['custom_url', 'home', 'shop', 'cart', 'checkout', 'account', 'search', 'menu', 'categories', 'scroll_top'];
        return (array) apply_filters('designmatra_mobile_footer_builder_allowed_link_types', $action_types);
    }

    /**
     * Retrieve allowed badge types (extensible via filter).
     *
     * @return array<string>
     */
    public static function get_allowed_badge_types(): array {
        $default_types = ['none', 'custom'];
        return (array) apply_filters('designmatra_mobile_footer_builder_allowed_badge_types', $default_types);
    }

    /**
     * Sanitize the complete settings payload.
     *
     * @param mixed $input Raw input from form submission or API.
     * @return array<string, mixed> Strictly sanitized and validated settings.
     */
    public static function sanitize_settings(mixed $input): array {
        if (! is_array($input)) {
            return DesignMatra_Mobile_Footer_Builder_Settings::get_defaults();
        }

        $defaults = DesignMatra_Mobile_Footer_Builder_Settings::get_defaults();
        $output   = [];

        // Schema version tracking
        $output['schema_version'] = DesignMatra_Mobile_Footer_Builder_Settings::SCHEMA_VERSION;

        // 1. Sanitize General Settings
        $general_input = isset($input['general']) && is_array($input['general']) ? $input['general'] : [];
        $output['general'] = self::sanitize_general($general_input, $defaults['general']);

        // 2. Sanitize Appearance Settings
        $appearance_input = isset($input['appearance']) && is_array($input['appearance']) ? $input['appearance'] : [];
        $output['appearance'] = self::sanitize_appearance($appearance_input, $defaults['appearance']);

        // 3. Sanitize Navigation Items (Max 5 items)
        $navigation_input = isset($input['navigation']) && is_array($input['navigation']) ? $input['navigation'] : [];
        $output['navigation'] = self::sanitize_navigation($navigation_input, $defaults['navigation']);

        // 4. Sanitize WooCommerce settings partition
        $wc_input = isset($input['woocommerce']) && is_array($input['woocommerce']) ? $input['woocommerce'] : [];
        $output['woocommerce'] = self::sanitize_woocommerce($wc_input);

        return apply_filters('designmatra_mobile_footer_builder_sanitized_settings', $output, $input);
    }

    /**
     * Sanitize the general settings partition.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $defaults
     * @return array<string, mixed>
     */
    public static function sanitize_general(array $input, array $defaults): array {
        $output = [];

        // enabled: boolean
        $output['enabled'] = ! empty($input['enabled']);

        // mobile_breakpoint: integer clamped between 320px and 1440px
        $raw_breakpoint = isset($input['mobile_breakpoint']) ? absint($input['mobile_breakpoint']) : $defaults['mobile_breakpoint'];
        $output['mobile_breakpoint'] = self::clamp_int($raw_breakpoint, 320, 1440, $defaults['mobile_breakpoint']);

        // position: allowed white-list ('bottom', 'top')
        $raw_position = isset($input['position']) ? sanitize_key($input['position']) : $defaults['position'];
        $output['position'] = in_array($raw_position, self::ALLOWED_POSITIONS, true) ? $raw_position : $defaults['position'];

        // z_index: integer clamped between 0 and 2147483647
        $raw_z = isset($input['z_index']) ? absint($input['z_index']) : $defaults['z_index'];
        $output['z_index'] = self::clamp_int($raw_z, 0, 2147483647, $defaults['z_index']);

        // drawer_menu_id: integer WordPress menu term ID
        $raw_menu_id = isset($input['drawer_menu_id']) ? absint($input['drawer_menu_id']) : ($defaults['drawer_menu_id'] ?? 0);
        $output['drawer_menu_id'] = $raw_menu_id;

        // drawer_position: 'left' or 'right'
        $raw_drawer_pos = isset($input['drawer_position']) ? sanitize_key($input['drawer_position']) : ($defaults['drawer_position'] ?? 'left');
        $output['drawer_position'] = in_array($raw_drawer_pos, ['left', 'right'], true) ? $raw_drawer_pos : 'left';

        return $output;
    }

    /**
     * Sanitize the appearance settings partition.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $defaults
     * @return array<string, mixed>
     */
    public static function sanitize_appearance(array $input, array $defaults): array {
        $output = [];

        // 1. Preset
        $raw_preset = isset($input['preset']) ? sanitize_key($input['preset']) : $defaults['preset'];
        $output['preset'] = class_exists('DesignMatra_Mobile_Footer_Builder_Presets') && DesignMatra_Mobile_Footer_Builder_Presets::is_valid_preset($raw_preset) ? $raw_preset : $defaults['preset'];

        // 2. Style mode
        $raw_style = isset($input['style']) ? sanitize_key($input['style']) : $defaults['style'];
        $output['style'] = in_array($raw_style, self::ALLOWED_STYLES, true) ? $raw_style : $defaults['style'];

        // 3. Colors
        $output['background_color'] = self::sanitize_color_value(
            $input['background_color'] ?? '',
            $defaults['background_color']
        );

        $output['icon_color'] = self::sanitize_hex(
            $input['icon_color'] ?? '',
            $defaults['icon_color']
        );

        $output['text_color'] = self::sanitize_hex(
            $input['text_color'] ?? '',
            $defaults['text_color']
        );

        // Sanitize active_color before using it as a fallback.
        $active_color = self::sanitize_hex(
            $input['active_color'] ?? '',
            $defaults['active_color']
        );

        $output['active_color'] = $active_color;

        $output['active_icon_color'] = self::sanitize_hex(
            $input['active_icon_color'] ?? '',
            $active_color
        );

        $output['active_text_color'] = self::sanitize_hex(
            $input['active_text_color'] ?? '',
            $active_color
        );

        $output['border_color'] = self::sanitize_color_value(
            $input['border_color'] ?? '',
            $defaults['border_color']
        );

        // 4. Shadow
        $raw_shadow = isset($input['shadow']) ? sanitize_key($input['shadow']) : $defaults['shadow'];
        $output['shadow'] = in_array($raw_shadow, self::ALLOWED_SHADOWS, true) ? $raw_shadow : $defaults['shadow'];

        // 5. Dimensions & Spacing
        $raw_height = isset($input['footer_height']) ? absint($input['footer_height']) : $defaults['footer_height'];
        $output['footer_height'] = self::clamp_int($raw_height, 44, 120, $defaults['footer_height']);

        $raw_icon_size = isset($input['icon_size']) ? absint($input['icon_size']) : $defaults['icon_size'];
        $output['icon_size'] = self::clamp_int($raw_icon_size, 14, 40, $defaults['icon_size']);

        $raw_text_size = isset($input['text_size']) ? absint($input['text_size']) : $defaults['text_size'];
        $output['text_size'] = self::clamp_int($raw_text_size, 9, 20, $defaults['text_size']);

        $raw_radius = isset($input['border_radius']) ? absint($input['border_radius']) : $defaults['border_radius'];
        $output['border_radius'] = self::clamp_int($raw_radius, 0, 50, $defaults['border_radius']);

        $raw_spacing = isset($input['item_spacing']) ? absint($input['item_spacing']) : $defaults['item_spacing'];
        $output['item_spacing'] = self::clamp_int($raw_spacing, 0, 32, $defaults['item_spacing']);

        $raw_v_padding = isset($input['vertical_padding']) ? absint($input['vertical_padding']) : $defaults['vertical_padding'];
        $output['vertical_padding'] = self::clamp_int($raw_v_padding, 0, 24, $defaults['vertical_padding']);

        // 6. Layout & Width
        $raw_width_mode = isset($input['width_mode']) ? sanitize_key($input['width_mode']) : $defaults['width_mode'];
        $output['width_mode'] = in_array($raw_width_mode, self::ALLOWED_WIDTH_MODES, true) ? $raw_width_mode : $defaults['width_mode'];

        $raw_max_width = isset($input['max_width']) ? absint($input['max_width']) : $defaults['max_width'];
        $output['max_width'] = self::clamp_int($raw_max_width, 0, 1200, $defaults['max_width']);

        // 7. Glass Effect Controls
        $raw_opacity = isset($input['glass_opacity']) ? absint($input['glass_opacity']) : $defaults['glass_opacity'];
        $output['glass_opacity'] = self::clamp_int($raw_opacity, 10, 100, $defaults['glass_opacity']);

        $raw_blur = isset($input['glass_blur']) ? absint($input['glass_blur']) : $defaults['glass_blur'];
        $output['glass_blur'] = self::clamp_int($raw_blur, 0, 40, $defaults['glass_blur']);

        // 8. Typography
        $raw_font = isset($input['font_family']) ? sanitize_key($input['font_family']) : $defaults['font_family'];
        $output['font_family'] = in_array($raw_font, self::ALLOWED_FONTS, true) ? $raw_font : $defaults['font_family'];

        $raw_weight = isset($input['font_weight']) ? sanitize_key($input['font_weight']) : $defaults['font_weight'];
        $output['font_weight'] = in_array($raw_weight, self::ALLOWED_FONT_WEIGHTS, true) ? $raw_weight : $defaults['font_weight'];

        return $output;
    }

    /**
     * Validate and sanitize color string (Hex, RGBA, or transparent).
     *
     * @param mixed  $color
     * @param string $default
     * @return string
     */
    public static function sanitize_color_value(mixed $color, string $default): string {
        if (! is_string($color)) {
            return $default;
        }

        $trimmed = trim($color);

        if ($trimmed === 'transparent') {
            return 'transparent';
        }

        $hex = sanitize_hex_color($trimmed);
        if ($hex) {
            return $hex;
        }

        // Validate rgba(r,g,b,a)
        if (preg_match('/^rgba\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(0|1|0?\.\d+)\s*\)$/i', $trimmed, $matches)) {
            $r = (int) $matches[1];
            $g = (int) $matches[2];
            $b = (int) $matches[3];
            $a = (float) $matches[4];
            if ($r <= 255 && $g <= 255 && $b <= 255 && $a >= 0 && $a <= 1) {
                return sprintf('rgba(%d, %d, %d, %s)', $r, $g, $b, rtrim(rtrim(sprintf('%.2f', $a), '0'), '.'));
            }
        }

        return $default;
    }

    /**
     * Sanitize navigation items collection. Enforces maximum of 5 items.
     *
     * @param array<mixed> $input_items
     * @param array<mixed> $default_items
     * @return array<int, array<string, mixed>>
     */
    public static function sanitize_navigation(array $input_items, array $default_items): array {
        if (empty($input_items)) {
            return $default_items;
        }

        $sanitized_items = [];
        $allowed_link_types  = self::get_allowed_link_types();
        $allowed_badge_types = self::get_allowed_badge_types();
        $count = 0;

        foreach ($input_items as $raw_item) {
            if ($count >= self::MAX_ITEMS) {
                break;
            }

            if (! is_array($raw_item)) {
                continue;
            }

            $item = [];

            // Unique identifier for DOM and state referencing
            $item['id'] = ! empty($raw_item['id']) ? sanitize_key($raw_item['id']) : 'designmatra_mobile_footer_builder_item_' . wp_generate_uuid4();

            // enabled: boolean
            $item['enabled'] = ! empty($raw_item['enabled']);

            // icon: strictly validate against approved built-in icon registry
            $raw_icon = ! empty($raw_item['icon']) ? sanitize_key($raw_item['icon']) : DesignMatra_Mobile_Footer_Builder_Icons::DEFAULT_ICON;
            $item['icon'] = DesignMatra_Mobile_Footer_Builder_Icons::is_valid_icon($raw_icon) ? $raw_icon : DesignMatra_Mobile_Footer_Builder_Icons::DEFAULT_ICON;

            // label: plain text string (max 30 characters)
            $label = isset($raw_item['label']) ? sanitize_text_field($raw_item['label']) : '';
            $item['label'] = self::truncate_text($label, 30);

            // link_type: must be in allowed list
            $link_type = isset($raw_item['link_type']) ? sanitize_key($raw_item['link_type']) : 'custom_url';
            $item['link_type'] = in_array($link_type, $allowed_link_types, true) ? $link_type : 'custom_url';

            // url: dynamically computed for registered actions, or sanitized for custom URLs
            $raw_url = isset($raw_item['url']) ? trim((string) $raw_item['url']) : '';
            if ($item['link_type'] === 'custom_url') {
                $item['url'] = self::sanitize_url($raw_url);
            } else {
                // Dynamic action types generate their URLs on the fly via DesignMatra_Mobile_Footer_Builder_Actions::resolve_url()
                $item['url'] = class_exists('DesignMatra_Mobile_Footer_Builder_Actions') ? DesignMatra_Mobile_Footer_Builder_Actions::resolve_url($item['link_type'], $raw_url) : '';
            }

            // target: '_self' or '_blank'
            $raw_target = isset($raw_item['target']) ? sanitize_key($raw_item['target']) : '_self';
            $item['target'] = in_array($raw_target, self::ALLOWED_TARGETS, true) ? $raw_target : '_self';

            // badge_enabled: boolean
            $item['badge_enabled'] = ! empty($raw_item['badge_enabled']);

            // badge_type: must be in allowed list
            $badge_type = isset($raw_item['badge_type']) ? sanitize_key($raw_item['badge_type']) : 'none';
            $item['badge_type'] = in_array($badge_type, $allowed_badge_types, true) ? $badge_type : 'none';

            // custom_badge_value: max 10 characters plain text
            $raw_badge = isset($raw_item['custom_badge_value']) ? sanitize_text_field($raw_item['custom_badge_value']) : '';
            $item['custom_badge_value'] = self::truncate_text($raw_badge, 10);

            $sanitized_items[] = $item;
            $count++;
        }

        // If all items were somehow stripped, fall back to defaults
        return ! empty($sanitized_items) ? $sanitized_items : $default_items;
    }

    /**
     * Truncate UTF-8 text by characters without requiring the optional mbstring extension.
     *
     * @param string $text Text to truncate.
     * @param int    $limit Maximum number of Unicode characters.
     * @return string
     */
    public static function truncate_text(string $text, int $limit): string {
        if ($limit <= 0 || $text === '') {
            return '';
        }

        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $limit, 'UTF-8');
        }

        $text = wp_check_invalid_utf8($text, true);
        if (preg_match_all('/./us', $text, $matches) !== false) {
            return implode('', array_slice($matches[0], 0, $limit));
        }

        // Last-resort fallback for malformed UTF-8, preserving byte safety.
        return substr($text, 0, $limit);
    }

    /**
     * Sanitize a URL with safety checks against malicious protocols.
     *
     * @param string $url
     * @return string
     */
    public static function sanitize_url(string $url): string {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return '';
        }

        // Handle in-page anchors (e.g. #top, #menu)
        if (str_starts_with($trimmed, '#')) {
            $clean_anchor = preg_replace('/[^a-zA-Z0-9_\-]/', '', substr($trimmed, 1));
            return '#' . $clean_anchor;
        }

        // Protocol-relative URLs (e.g. //domain.com) should be rejected or explicitly sanitized
        if (str_starts_with($trimmed, '//')) {
            return esc_url_raw('https:' . $trimmed, ['https']);
        }

        // Handle internal relative paths (e.g. /shop, /contact)
        if (str_starts_with($trimmed, '/')) {
            return wp_sanitize_redirect($trimmed);
        }

        // Validate absolute URLs with permitted safe protocols
        $sanitized = esc_url_raw($trimmed, ['http', 'https', 'tel', 'mailto', 'sms']);
        return $sanitized ?: '';
    }

    /**
     * Validate and sanitize hex color. Falls back to default on invalid input.
     *
     * @param mixed  $color
     * @param string $default
     * @return string
     */
    public static function sanitize_hex(mixed $color, string $default): string {
        if (! is_string($color)) {
            return $default;
        }

        $sanitized = sanitize_hex_color($color);
        return $sanitized ?: $default;
    }

    /**
     * Utility to clamp an integer between min and max.
     *
     * @param int $val
     * @param int $min
     * @param int $max
     * @param int $fallback
     * @return int
     */
    public static function clamp_int(int $val, int $min, int $max, int $fallback): int {
        if ($val < $min || $val > $max) {
            return $fallback;
        }
        return $val;
    }

    /**
     * Sanitize WooCommerce integration settings.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function sanitize_woocommerce(array $input): array {
        $zero_behavior = isset($input['cart_zero_behavior']) && $input['cart_zero_behavior'] === 'show' ? 'show' : 'hide';

        return [
            'cart_badge_enabled'   => ! empty($input['cart_badge_enabled']),
            'cart_zero_behavior'   => $zero_behavior,
            'hide_on_checkout'     => ! empty($input['hide_on_checkout']),
            'hide_on_cart'         => ! empty($input['hide_on_cart']),
            'sync_cart_fragments'  => ! empty($input['sync_cart_fragments']),
        ];
    }
}