<?php
namespace GrowthAIWPGallery\Frontend;

defined('ABSPATH') || exit;

/**
 * Public shortcodes for theme/page builders other than Elementor.
 */
final class Shortcodes {

    public function __construct() {
        add_shortcode('global_ai_gallery', [$this, 'gallery']);
        add_shortcode('global_ai_album', [$this, 'album']);
    }

    public function gallery($atts): string {
        $atts = shortcode_atts([
            'id'             => 0,
            'layout'         => 'grid',
            'columns'        => 4,
            'columns_tablet' => 0,
            'columns_mobile' => 0,
            'gap'            => 12,
            'aspect'         => '1:1',
            'hover'          => 'overlay-dark',
            'lightbox'       => 'yes',
        ], $atts, 'global_ai_gallery');

        $id = absint($atts['id']);
        if (!$id) return '';

        return Renderer_Gallery::render($id, [
            'layout'         => sanitize_key($atts['layout']),
            'columns'        => absint($atts['columns']),
            'columns_tablet' => absint($atts['columns_tablet']),
            'columns_mobile' => absint($atts['columns_mobile']),
            'gap'            => absint($atts['gap']),
            'aspect'         => self::sanitize_aspect($atts['aspect'], '1:1'),
            'hover'          => sanitize_key($atts['hover']),
            'lightbox'       => $atts['lightbox'] !== 'no',
        ]);
    }

    public function album($atts): string {
        $atts = shortcode_atts([
            'id'             => 0,
            'columns'        => 3,
            'columns_tablet' => 0,
            'columns_mobile' => 0,
            'gap'            => 16,
            'aspect'         => '4:3',
            'show_title'     => 'yes',
            'show_count'     => 'yes',
        ], $atts, 'global_ai_album');

        $id = absint($atts['id']);
        if (!$id) return '';

        return Renderer_Album::render($id, [
            'columns'        => absint($atts['columns']),
            'columns_tablet' => absint($atts['columns_tablet']),
            'columns_mobile' => absint($atts['columns_mobile']),
            'gap'            => absint($atts['gap']),
            'aspect'         => self::sanitize_aspect($atts['aspect'], '4:3'),
            'show_title'     => $atts['show_title'] !== 'no',
            'show_count'     => $atts['show_count'] !== 'no',
        ]);
    }

    /**
     * Whitelist sanitize for aspect ratio tokens. sanitize_key() strips
     * the colon character, which would break every ratio except 'original'.
     */
    private static function sanitize_aspect(string $value, string $default): string {
        // Same filter the Elementor widgets use — Pro extends the whitelist
        // (21:9, 9:16, …); without it shortcode users lose those ratios.
        $allowed = apply_filters('gawpg_allowed_aspect_ratios', ['1:1', '4:3', '16:9', '3:2', 'original']);
        return in_array($value, (array) $allowed, true) ? $value : $default;
    }
}
