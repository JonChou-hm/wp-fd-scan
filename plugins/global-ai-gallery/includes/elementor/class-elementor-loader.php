<?php
namespace GrowthAIWPGallery\Elementor;

defined('ABSPATH') || exit;

final class Loader {

    public static function register_widgets($widgets_manager): void {
        if (!did_action('elementor/loaded')) return;
        require_once GAWPG_PLUGIN_DIR . 'includes/elementor/widget-gallery.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/elementor/widget-album.php';
        $widgets_manager->register(new Widget_Gallery());
        $widgets_manager->register(new Widget_Album());
    }
}
