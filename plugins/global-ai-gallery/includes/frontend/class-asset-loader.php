<?php
namespace GrowthAIWPGallery\Frontend;

defined('ABSPATH') || exit;

final class Asset_Loader {

    private static bool $needed = false;

    public static function mark_needed(): void {
        self::$needed = true;
    }

    public function __construct() {
        // Early path: when the queried post visibly contains one of our
        // shortcodes, enqueue in the <head> so the grid never flashes
        // unstyled (the footer path below still catches everything else,
        // e.g. Elementor widgets and theme template calls).
        add_action('wp_enqueue_scripts', [$this, 'maybe_enqueue_early']);
        add_action('wp_footer', [$this, 'maybe_enqueue'], 5);
        // Catch-up for galleries rendered DURING wp_footer after priority 5
        // (Elementor popups print at 10, late footer shortcodes/widgets):
        // runs just before wp_print_footer_scripts at 20.
        add_action('wp_footer', [$this, 'maybe_enqueue'], 19);
        add_filter('script_loader_tag', [$this, 'add_module_attr'], 10, 2);

        // Force-load plugin assets inside the Elementor editor iframe so that
        // widget previews match the live frontend at all times (even when the
        // user drags a widget in mid-session).
        add_action('elementor/preview/enqueue_styles', [$this, 'force_enqueue_now']);
        add_action('elementor/preview/enqueue_scripts', [$this, 'force_enqueue_now']);
    }

    /**
     * Direct enqueue path used in Elementor preview/editor contexts where
     * wp_footer + mark_needed() may not run before the widget render.
     */
    public function force_enqueue_now(): void {
        self::mark_needed();

        // Bypass the wp_footer queue and enqueue immediately so the iframe
        // has them on first paint.
        if (!wp_style_is('gawpg-photoswipe', 'enqueued')) {
            wp_enqueue_style(
                'gawpg-photoswipe',
                GAWPG_PLUGIN_URL . 'assets/libs/photoswipe/photoswipe.css',
                [],
                '5.4.4'
            );
        }
        if (!wp_style_is('gawpg-frontend', 'enqueued')) {
            wp_enqueue_style(
                'gawpg-frontend',
                GAWPG_PLUGIN_URL . 'assets/css/frontend.css',
                ['gawpg-photoswipe'],
                GAWPG_VERSION
            );
        }
        if (!wp_script_is('gawpg-frontend', 'enqueued')) {
            wp_enqueue_script(
                'gawpg-frontend',
                GAWPG_PLUGIN_URL . 'assets/js/src/frontend.js',
                [],
                GAWPG_VERSION,
                true
            );
        }
    }

    public function maybe_enqueue_early(): void {
        $post = is_singular() ? get_post() : null;
        if (!$post) return;
        // Cheap string scan of the Elementor layout JSON — enough to know
        // whether one of our widgets is on the page without parsing it.
        $elementor_data = (string) get_post_meta($post->ID, '_elementor_data', true);
        if (has_shortcode($post->post_content, 'global_ai_gallery') ||
            has_shortcode($post->post_content, 'global_ai_album') ||
            strpos($elementor_data, 'global-ai-gallery') !== false ||
            strpos($elementor_data, 'global-ai-album') !== false) {
            self::mark_needed();
            $this->maybe_enqueue();
        }
    }

    public function maybe_enqueue(): void {
        if (!self::$needed) return;
        if (wp_style_is('gawpg-frontend', 'enqueued') &&
            wp_script_is('gawpg-frontend', 'enqueued')) {
            return;
        }

        wp_enqueue_style(
            'gawpg-photoswipe',
            GAWPG_PLUGIN_URL . 'assets/libs/photoswipe/photoswipe.css',
            [],
            '5.4.4'
        );

        wp_enqueue_style(
            'gawpg-frontend',
            GAWPG_PLUGIN_URL . 'assets/css/frontend.css',
            ['gawpg-photoswipe'],
            GAWPG_VERSION
        );

        wp_enqueue_script(
            'gawpg-frontend',
            GAWPG_PLUGIN_URL . 'assets/js/src/frontend.js',
            [],
            GAWPG_VERSION,
            true
        );
    }

    public function add_module_attr(string $tag, string $handle): string {
        if ($handle === 'gawpg-frontend') {
            return str_replace(' src=', ' type="module" src=', $tag);
        }
        return $tag;
    }
}
