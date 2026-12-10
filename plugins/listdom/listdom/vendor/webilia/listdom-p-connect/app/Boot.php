<?php
namespace LSDPACCON;

use LSDPACCON\PTypes\Inquiry;

class Boot extends Base
{
    protected $addon;
    protected $taxonomy;
    protected $listdom;
    protected $author;
    protected $calculate;
    private static $ran = false;

    public function __construct()
    {
        // Addon
        $this->addon = new Addon();

        // Listdom
        $this->listdom = new \LSD_Main();
    }

    public function init()
    {
        // Run Only Once
        if (self::$ran) return;
        self::$ran = true;

        // Older standalone loaders keep their own plugin lifecycle.
        if (class_exists(\LSD_Connect::class))
        {
            (new Compatibility())->init();
            (new I18n())->init();
        }

        // Register Actions
        $this->actions();

        // Register Filters
        $this->filters();

        // Inquiry Post Type
        (new Inquiry())->init();

        // Menus
        (new Menus())->init();

        // Shortcodes
        (new Shortcodes())->init();

        // Dashboard
        (new Dashboard())->init();
    }

    public function actions()
    {
        // General Options
        add_action('lsd_addon_form', [$this->addon, 'form']);
    }

    public function filters()
    {
        // Keep the legacy settings tab accessible, including on Free-only sites.
        add_filter('lsd_is_addon_installed', '__return_true');
        add_filter('lsd_block_editor_blocks', [Block::class, 'register']);
        add_filter('lsd_controls_definition_directories', [$this, 'controls']);

        // Register Addon
        add_filter('lsd_addons', [$this, 'addon']);

        // Backend Header
        add_filter('lsd_backend_header_post_types', [$this, 'backend_header_post_types']);
    }

    public function backend_header_post_types($post_types)
    {
        $post_types[] = Base::PTYPE_INQUIRY;
        return $post_types;
    }

    public function controls(array $directories): array
    {
        // Installed Free ZIPs have no monorepo packages directory to discover.
        $path = realpath(__DIR__ . '/includes/controls');
        foreach ($directories as $directory)
        {
            if (realpath($directory) === $path) return $directories;
        }

        $directories[] = $path;
        return $directories;
    }

    public function addon($addons)
    {
        $key = 'connect';
        $addons[$key] = [
            'key' => $key,
            'name' => esc_html__('Inquiries', 'listdom-connect'),
            'options' => \LSD_Options::addons($key),
        ];

        return $addons;
    }
}
