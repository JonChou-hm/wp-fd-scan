<?php
namespace GrowthAIWPGallery;

defined('ABSPATH') || exit;

final class Plugin {
    private static ?Plugin $instance = null;
    private bool $booted = false;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    private function __construct() {}

    public function boot(): void {
        if ($this->booted) return;
        $this->booted = true;

        $this->load_dependencies();
        $this->register_hooks();
    }

    private function load_dependencies(): void {
        require_once GAWPG_PLUGIN_DIR . 'includes/class-activator.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/class-deactivator.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/class-extensions.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/post-types/class-cpt-gallery.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/post-types/class-cpt-album.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/taxonomies/class-taxonomies.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/api/class-video-resolver.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/api/class-image-helper.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/frontend/class-asset-loader.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/frontend/class-renderer-gallery.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/frontend/class-renderer-album.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/frontend/class-shortcodes.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/frontend/class-rest-endpoint.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/frontend/class-frontend.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/admin/class-admin.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/admin/class-gallery-meta-box.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/admin/class-album-meta-box.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/admin/class-settings-page.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/elementor/class-elementor-loader.php';
        require_once GAWPG_PLUGIN_DIR . 'includes/utils/helpers.php';
    }

    private function register_hooks(): void {
        add_action('init', [CPT\Gallery::class, 'register']);
        add_action('init', [CPT\Album::class, 'register']);
        add_action('init', [Taxonomies::class, 'register']);

        if (is_admin()) {
            new Admin\Admin();
        } else {
            new Frontend\Frontend();
        }

        add_action('elementor/widgets/register', [Elementor\Loader::class, 'register_widgets']);

        add_action('elementor/elements/categories_registered', static function ($manager) {
            $manager->add_category('global-ai', [
                'title' => __('Global AI', 'global-ai-gallery'),
                'icon'  => 'fa fa-plug',
            ]);
        });
    }

}
