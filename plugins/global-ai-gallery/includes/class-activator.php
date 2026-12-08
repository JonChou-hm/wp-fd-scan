<?php
namespace GrowthAIWPGallery;

defined('ABSPATH') || exit;

final class Activator {
    public static function activate(): void {
        require_once GAWPG_PLUGIN_DIR . 'includes/post-types/class-cpt-gallery.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/post-types/class-cpt-album.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/taxonomies/class-taxonomies.php';

        CPT\Gallery::register();
        CPT\Album::register();
        Taxonomies::register();

        flush_rewrite_rules();

        if (get_option('gawpg_settings') === false) {
            add_option('gawpg_settings', [
                'lightbox_enabled'    => true,
                'cookieless_video'    => false,
                'schema_org_enabled'  => true,
                'plugin_version'      => GAWPG_VERSION,
            ], '', false);
        }
    }
}
