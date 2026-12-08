<?php
/**
 * Settings registry, canonical schema, and backward-compatible data manager.
 *
 * Provides a reliable data contract for storing and reading Mobile Footer Builder
 * configuration with built-in schema migration and fallbacks.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Settings {

    /**
     * Primary option key in wp_options.
     */
    public const OPTION_KEY = 'designmatra_mobile_footer_builder_settings';
    public const LEGACY_OPTION_KEY = 'dmfb_settings';
    public const OLDER_OPTION_KEY = 'mfb_settings';

    /**
     * Primary DB version key in wp_options.
     */
    public const DB_VERSION_KEY = 'designmatra_mobile_footer_builder_db_version';
    public const LEGACY_DB_VERSION_KEY = 'dmfb_db_version';
    public const OLDER_DB_VERSION_KEY = 'mfb_db_version';

    /**
     * Current schema version.
     */
    public const SCHEMA_VERSION = '1.4.0';

    /**
     * Retrieve the canonical defaults for the entire data model.
     *
     * @return array<string, mixed>
     */
    public static function get_defaults(): array {
        return [
            'schema_version' => self::SCHEMA_VERSION,

            // General Settings
            'general' => [
                'enabled'           => true,
                'mobile_breakpoint' => 768,
                'position'          => 'bottom',
                'z_index'           => 99999,
                'drawer_menu_id'    => 0, // 0 = automatic / primary navigation
                'drawer_position'   => 'left', // 'left' or 'right'
            ],

            // Appearance Settings
            'appearance' => [
                'preset'             => 'classic',
                'style'              => 'solid', // 'solid', 'floating', 'rounded', 'pill', 'glass'
                'background_color'   => '#ffffff',
                'icon_color'         => '#64748b',
                'active_icon_color'  => '#2563eb',
                'text_color'         => '#64748b',
                'active_text_color'  => '#2563eb',
                'active_color'       => '#2563eb',
                'border_color'       => '#e2e8f0',
                'shadow'             => 'subtle', // 'none', 'subtle', 'medium', 'strong'
                'footer_height'      => 60,
                'icon_size'          => 22,
                'text_size'          => 11,
                'border_radius'      => 0,
                'width_mode'         => 'full', // 'full', 'contained'
                'max_width'          => 0,
                'item_spacing'       => 0,
                'vertical_padding'   => 6,
                'glass_opacity'      => 85,
                'glass_blur'         => 12,
                'font_family'        => 'system-ui', // 'system-ui', 'sans-serif', 'serif', 'monospace'
                'font_weight'        => '500', // '400', '500', '600', '700'
            ],

            // Navigation Settings (Up to 5 items)
            'navigation' => [
                [
                    'id'                 => 'designmatra_mobile_footer_builder_item_home',
                    'enabled'            => true,
                    'icon'               => 'home',
                    'label'              => __('Home', 'dm-mobile-footer-builder'),
                    'link_type'          => 'home',
                    'url'                => '/',
                    'target'             => '_self',
                    'badge_enabled'      => false,
                    'badge_type'         => 'none',
                    'custom_badge_value' => '',
                ],
                [
                    'id'                 => 'designmatra_mobile_footer_builder_item_search',
                    'enabled'            => true,
                    'icon'               => 'search',
                    'label'              => __('Search', 'dm-mobile-footer-builder'),
                    'link_type'          => 'search',
                    'url'                => '/?s=',
                    'target'             => '_self',
                    'badge_enabled'      => false,
                    'badge_type'         => 'none',
                    'custom_badge_value' => '',
                ],
                [
                    'id'                 => 'designmatra_mobile_footer_builder_item_menu',
                    'enabled'            => true,
                    'icon'               => 'menu',
                    'label'              => __('Menu', 'dm-mobile-footer-builder'),
                    'link_type'          => 'menu',
                    'url'                => '#mfb-menu-panel',
                    'target'             => '_self',
                    'badge_enabled'      => false,
                    'badge_type'         => 'none',
                    'custom_badge_value' => '',
                ],
                [
                    'id'                 => 'designmatra_mobile_footer_builder_item_account',
                    'enabled'            => true,
                    'icon'               => 'user',
                    'label'              => __('Account', 'dm-mobile-footer-builder'),
                    'link_type'          => 'account',
                    'url'                => '/',
                    'target'             => '_self',
                    'badge_enabled'      => false,
                    'badge_type'         => 'none',
                    'custom_badge_value' => '',
                ],
            ],

            // WooCommerce Integration Settings
            'woocommerce' => [
                'cart_badge_enabled'   => true,
                'cart_zero_behavior'   => 'hide', // 'hide' (hide when 0) or 'show' (display 0)
                'hide_on_checkout'     => true,
                'hide_on_cart'         => false,
                'sync_cart_fragments'  => true,
            ],
        ];
    }

    /**
     * Retrieve all settings, automatically merging saved data with defaults
     * for full backward-compatibility and zero undefined index notices.
     *
     * @return array<string, mixed>
     */
    public static function get_all(): array {
        $saved = get_option(self::OPTION_KEY, null);
        if (null === $saved || false === $saved || (is_array($saved) && empty($saved))) {
            // Check legacy option key for upgraded sites prior to migration or during fallback
            $legacy_saved = get_option(self::LEGACY_OPTION_KEY, null);
            if (! is_array($legacy_saved) || empty($legacy_saved)) {
                $legacy_saved = get_option(self::OLDER_OPTION_KEY, null);
            }
            if (is_array($legacy_saved) && ! empty($legacy_saved)) {
                $saved = $legacy_saved;
            } else {
                $saved = [];
            }
        }
        $defaults = self::get_defaults();

        if (! is_array($saved) || empty($saved)) {
            return $defaults;
        }

        // Backward compatibility migration for early Phase 1 schema changes if any
        $migrated = self::migrate_legacy_schema($saved);

        // Recursive merge with defaults
        $merged = $defaults;

        // General
        if (isset($migrated['general']) && is_array($migrated['general'])) {
            $merged['general'] = array_merge($defaults['general'], $migrated['general']);
        }

        // Appearance
        if (isset($migrated['appearance']) && is_array($migrated['appearance'])) {
            $merged['appearance'] = array_merge($defaults['appearance'], $migrated['appearance']);
        }

        // Navigation (if populated, use saved items up to 5; otherwise fallback)
        if (isset($migrated['navigation']) && is_array($migrated['navigation']) && ! empty($migrated['navigation'])) {
            $cleaned_items = [];
            $item_template = $defaults['navigation'][0];
            $count = 0;

            foreach ($migrated['navigation'] as $nav_item) {
                if ($count >= DesignMatra_Mobile_Footer_Builder_Sanitizer::MAX_ITEMS) {
                    break;
                }
                if (is_array($nav_item)) {
                    // Ensure every item has all expected keys
                    $cleaned_items[] = array_merge($item_template, $nav_item);
                    $count++;
                }
            }

            if (! empty($cleaned_items)) {
                $merged['navigation'] = $cleaned_items;
            }
        }

        // Forward compatibility partition
        if (isset($migrated['woocommerce']) && is_array($migrated['woocommerce'])) {
            $merged['woocommerce'] = array_merge($defaults['woocommerce'], $migrated['woocommerce']);
        }

        return $merged;
    }

    /**
     * Backward-compatibility adapter for previous schema structures.
     *
     * @param array<string, mixed> $saved
     * @return array<string, mixed>
     */
    private static function migrate_legacy_schema(array $saved): array {
        // Map Phase 1 'style' partition to 'appearance' if present
        if (isset($saved['style']) && ! isset($saved['appearance'])) {
            $saved['appearance'] = [
                'background_color' => $saved['style']['bg_color'] ?? '#ffffff',
                'icon_color'       => $saved['style']['text_color'] ?? '#64748b',
                'text_color'       => $saved['style']['text_color'] ?? '#64748b',
                'active_color'     => $saved['style']['active_color'] ?? '#2563eb',
                'border_color'     => $saved['style']['border_color'] ?? '#e2e8f0',
                'shadow'           => 'subtle',
                'footer_height'    => $saved['style']['bar_height'] ?? 60,
                'icon_size'        => $saved['style']['icon_size'] ?? 22,
                'text_size'        => $saved['style']['font_size'] ?? 11,
            ];
            unset($saved['style']);
        }

        // Map Phase 1 'breakpoint' to 'mobile_breakpoint' if present
        if (isset($saved['general']['breakpoint']) && ! isset($saved['general']['mobile_breakpoint'])) {
            $saved['general']['mobile_breakpoint'] = $saved['general']['breakpoint'];
            unset($saved['general']['breakpoint']);
        }

        // Map Phase 1 'items' to 'navigation' if present
        if (isset($saved['items']) && ! isset($saved['navigation'])) {
            $saved['navigation'] = [];
            foreach ($saved['items'] as $old_item) {
                $saved['navigation'][] = [
                    'id'                 => $old_item['id'] ?? ('designmatra_mobile_footer_builder_item_' . uniqid()),
                    'enabled'            => true,
                    'icon'               => $old_item['icon'] ?? 'home',
                    'label'              => $old_item['label'] ?? '',
                    'link_type'          => 'custom_url',
                    'url'                => $old_item['url'] ?? '/',
                    'target'             => $old_item['target'] ?? '_self',
                    'badge_enabled'      => ($old_item['badge_type'] ?? 'none') !== 'none',
                    'badge_type'         => $old_item['badge_type'] ?? 'none',
                    'custom_badge_value' => $old_item['badge_text'] ?? '',
                ];
            }
            unset($saved['items']);
        }

        return $saved;
    }

    /**
     * Retrieve a specific section from settings.
     *
     * @param string $section Section key ('general', 'appearance', 'navigation').
     * @param mixed  $fallback Optional fallback value.
     * @return mixed
     */
    public static function get(string $section, mixed $fallback = null): mixed {
        $settings = self::get_all();
        return $settings[$section] ?? $fallback;
    }

    /**
     * Helper: Retrieve General settings partition.
     *
     * @return array<string, mixed>
     */
    public static function get_general(): array {
        return self::get('general', self::get_defaults()['general']);
    }

    /**
     * Helper: Retrieve Appearance settings partition.
     *
     * @return array<string, mixed>
     */
    public static function get_appearance(): array {
        return self::get('appearance', self::get_defaults()['appearance']);
    }

    /**
     * Helper: Retrieve WooCommerce settings partition.
     *
     * @return array<string, mixed>
     */
    public static function get_woocommerce(): array {
        return self::get('woocommerce', self::get_defaults()['woocommerce']);
    }

    /**
     * Helper: Retrieve Navigation items.
     *
     * @param bool $only_enabled Whether to return only enabled items. Default false.
     * @return array<int, array<string, mixed>>
     */
    public static function get_navigation_items(bool $only_enabled = false): array {
        $items = self::get('navigation', self::get_defaults()['navigation']);
        if (! is_array($items)) {
            return [];
        }

        if ($only_enabled) {
            $items = array_values(array_filter($items, function($item) {
                return ! empty($item['enabled']);
            }));
        }

        return $items;
    }

    /**
     * Helper: Check if mobile footer is globally enabled.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        $general = self::get_general();
        return ! empty($general['enabled']);
    }

    /**
     * Helper: Get configured mobile breakpoint in pixels.
     *
     * @return int
     */
    public static function get_breakpoint(): int {
        $general = self::get_general();
        return (int) ($general['mobile_breakpoint'] ?? 768);
    }

    /**
     * Helper: Get configured footer height in pixels.
     *
     * @return int
     */
    public static function get_footer_height(): int {
        $appearance = self::get_appearance();
        return (int) ($appearance['footer_height'] ?? 60);
    }

    /**
     * Persist updated settings to wp_options with strict sanitization.
     *
     * @param array<string, mixed> $new_settings
     * @return bool
     */
    public static function update_all(array $new_settings): bool {
        $sanitized = DesignMatra_Mobile_Footer_Builder_Sanitizer::sanitize_settings($new_settings);
        return update_option(self::OPTION_KEY, $sanitized);
    }

    /**
     * Reset settings back to default configuration.
     *
     * @return bool
     */
    public static function reset_to_defaults(): bool {
        return update_option(self::OPTION_KEY, self::get_defaults());
    }
}
