<?php
/**
 * Visual Design Presets Registry for Mobile Footer Builder.
 *
 * Provides curated, coherent aesthetic starting points (Classic, Minimal,
 * Floating, Capsule, Glass, Spotlight) while keeping users in full control
 * of individual granular customization.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Presets {

    /**
     * Retrieve all canonical design presets with their visual styling rules.
     *
     * @return array<string, array{
     *     id: string,
     *     name: string,
     *     description: string,
     *     badge: string,
     *     settings: array<string, mixed>
     * }>
     */
    public static function get_presets(): array {
        return [
            'classic' => [
                'id'          => 'classic',
                'name'        => __('Classic Native', 'dm-mobile-footer-builder'),
                'description' => __('Standard mobile bottom navigation bar with clean borders and subtle shadow.', 'dm-mobile-footer-builder'),
                'badge'       => __('Standard', 'dm-mobile-footer-builder'),
                'settings'    => [
                    'preset'            => 'classic',
                    'style'             => 'solid',
                    'background_color'  => '#ffffff',
                    'border_color'      => '#e2e8f0',
                    'shadow'            => 'subtle',
                    'icon_color'        => '#64748b',
                    'active_icon_color' => '#2563eb',
                    'text_color'        => '#64748b',
                    'active_text_color' => '#2563eb',
                    'active_color'      => '#2563eb',
                    'border_radius'     => 0,
                    'footer_height'     => 60,
                    'icon_size'         => 22,
                    'text_size'         => 11,
                    'width_mode'        => 'full',
                    'max_width'         => 0,
                    'glass_opacity'     => 100,
                    'glass_blur'        => 0,
                    'font_family'       => 'system-ui',
                    'font_weight'       => '500',
                ],
            ],

            'minimal' => [
                'id'          => 'minimal',
                'name'        => __('Minimal Clean', 'dm-mobile-footer-builder'),
                'description' => __('Ultra-clean borderless layout with high-contrast typography.', 'dm-mobile-footer-builder'),
                'badge'       => __('Modern', 'dm-mobile-footer-builder'),
                'settings'    => [
                    'preset'            => 'minimal',
                    'style'             => 'solid',
                    'background_color'  => '#ffffff',
                    'border_color'      => '#f8fafc',
                    'shadow'            => 'none',
                    'icon_color'        => '#94a3b8',
                    'active_icon_color' => '#0f172a',
                    'text_color'        => '#94a3b8',
                    'active_text_color' => '#0f172a',
                    'active_color'      => '#0f172a',
                    'border_radius'     => 0,
                    'footer_height'     => 56,
                    'icon_size'         => 22,
                    'text_size'         => 10,
                    'width_mode'        => 'full',
                    'max_width'         => 0,
                    'glass_opacity'     => 100,
                    'glass_blur'        => 0,
                    'font_family'       => 'system-ui',
                    'font_weight'       => '600',
                ],
            ],

            'floating' => [
                'id'          => 'floating',
                'name'        => __('Floating Island', 'dm-mobile-footer-builder'),
                'description' => __('Elevated card floating softly above mobile content with generous padding.', 'dm-mobile-footer-builder'),
                'badge'       => __('Popular', 'dm-mobile-footer-builder'),
                'settings'    => [
                    'preset'            => 'floating',
                    'style'             => 'floating',
                    'background_color'  => '#ffffff',
                    'border_color'      => '#f1f5f9',
                    'shadow'            => 'strong',
                    'icon_color'        => '#64748b',
                    'active_icon_color' => '#3b82f6',
                    'text_color'        => '#64748b',
                    'active_text_color' => '#3b82f6',
                    'active_color'      => '#3b82f6',
                    'border_radius'     => 18,
                    'footer_height'     => 62,
                    'icon_size'         => 22,
                    'text_size'         => 11,
                    'width_mode'        => 'contained',
                    'max_width'         => 460,
                    'glass_opacity'     => 100,
                    'glass_blur'        => 0,
                    'font_family'       => 'system-ui',
                    'font_weight'       => '500',
                ],
            ],

            'capsule' => [
                'id'          => 'capsule',
                'name'        => __('Capsule Dark', 'dm-mobile-footer-builder'),
                'description' => __('High-contrast pill-shaped dark capsule with electric sky blue accents.', 'dm-mobile-footer-builder'),
                'badge'       => __('Trendy', 'dm-mobile-footer-builder'),
                'settings'    => [
                    'preset'            => 'capsule',
                    'style'             => 'pill',
                    'background_color'  => '#0f172a',
                    'border_color'      => '#1e293b',
                    'shadow'            => 'strong',
                    'icon_color'        => '#94a3b8',
                    'active_icon_color' => '#38bdf8',
                    'text_color'        => '#94a3b8',
                    'active_text_color' => '#38bdf8',
                    'active_color'      => '#38bdf8',
                    'border_radius'     => 32,
                    'footer_height'     => 62,
                    'icon_size'         => 22,
                    'text_size'         => 11,
                    'width_mode'        => 'contained',
                    'max_width'         => 420,
                    'glass_opacity'     => 100,
                    'glass_blur'        => 0,
                    'font_family'       => 'system-ui',
                    'font_weight'       => '600',
                ],
            ],

            'glass' => [
                'id'          => 'glass',
                'name'        => __('Glassmorphism', 'dm-mobile-footer-builder'),
                'description' => __('Translucent frosted glass with background blur filter and subtle highlight border.', 'dm-mobile-footer-builder'),
                'badge'       => __('Glass', 'dm-mobile-footer-builder'),
                'settings'    => [
                    'preset'            => 'glass',
                    'style'             => 'glass',
                    'background_color'  => '#ffffff',
                    'border_color'      => '#e2e8f0',
                    'shadow'            => 'medium',
                    'icon_color'        => '#334155',
                    'active_icon_color' => '#0284c7',
                    'text_color'        => '#334155',
                    'active_text_color' => '#0284c7',
                    'active_color'      => '#0284c7',
                    'border_radius'     => 22,
                    'footer_height'     => 62,
                    'icon_size'         => 22,
                    'text_size'         => 11,
                    'width_mode'        => 'contained',
                    'max_width'         => 450,
                    'glass_opacity'     => 80,
                    'glass_blur'        => 14,
                    'font_family'       => 'system-ui',
                    'font_weight'       => '500',
                ],
            ],

            'spotlight' => [
                'id'          => 'spotlight',
                'name'        => __('Spotlight Amber', 'dm-mobile-footer-builder'),
                'description' => __('Deep slate palette with warm amber highlights for vibrant e-commerce engagement.', 'dm-mobile-footer-builder'),
                'badge'       => __('Accent', 'dm-mobile-footer-builder'),
                'settings'    => [
                    'preset'            => 'spotlight',
                    'style'             => 'rounded',
                    'background_color'  => '#111827',
                    'border_color'      => '#1f2937',
                    'shadow'            => 'strong',
                    'icon_color'        => '#9ca3af',
                    'active_icon_color' => '#f59e0b',
                    'text_color'        => '#9ca3af',
                    'active_text_color' => '#f59e0b',
                    'active_color'      => '#f59e0b',
                    'border_radius'     => 14,
                    'footer_height'     => 62,
                    'icon_size'         => 22,
                    'text_size'         => 11,
                    'width_mode'        => 'full',
                    'max_width'         => 0,
                    'glass_opacity'     => 100,
                    'glass_blur'        => 0,
                    'font_family'       => 'system-ui',
                    'font_weight'       => '600',
                ],
            ],
        ];
    }

    /**
     * Check if a preset key is valid.
     *
     * @param string $id
     * @return bool
     */
    public static function is_valid_preset(string $id): bool {
        return array_key_exists($id, self::get_presets());
    }

    /**
     * Retrieve a specific preset definition.
     *
     * @param string $id
     * @return array<string, mixed>|null
     */
    public static function get_preset(string $id): ?array {
        $presets = self::get_presets();
        return $presets[$id] ?? null;
    }

    /**
     * Apply a preset onto an existing appearance configuration non-destructively.
     *
     * @param string               $preset_id
     * @param array<string, mixed> $current_appearance
     * @return array<string, mixed>
     */
    public static function apply_preset(string $preset_id, array $current_appearance = []): array {
        $preset = self::get_preset($preset_id);
        if (! $preset) {
            return $current_appearance;
        }

        return array_merge($current_appearance, $preset['settings']);
    }
}
