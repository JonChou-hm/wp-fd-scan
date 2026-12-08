<?php
namespace GrowthAIWPGallery;

defined('ABSPATH') || exit;

final class Extensions {

    public static function pro_is_loaded(): bool {
        return (bool) apply_filters('gawpg_pro_is_loaded', false);
    }

    public static function feature_enabled(string $key): bool {
        $free_builtins = ['layout_grid', 'video_youtube', 'lightbox_basic', 'hover_overlay'];
        $default = in_array($key, $free_builtins, true);
        return (bool) apply_filters('gawpg_feature_enabled', $default, $key);
    }

    public static function available_layouts(): array {
        return (array) apply_filters('gawpg_available_layouts', ['grid']);
    }

    public static function available_hover_effects(): array {
        return (array) apply_filters('gawpg_available_hover_effects', ['overlay-dark']);
    }

    public static function available_video_providers(): array {
        return (array) apply_filters('gawpg_available_video_providers', ['media', 'youtube']);
    }

    public static function lightbox_features(): array {
        return (array) apply_filters(
            'gawpg_lightbox_features',
            ['nav-arrows', 'nav-keyboard', 'nav-swipe', 'escape-close']
        );
    }
}
