<?php
namespace Zadex\Library;

defined('ABSPATH') || exit;

use Zadex\Admin\ImportExport;
use Zadex\Settings;
use Zadex\Widgets\WidgetRegistry;

/**
 * Template library module (T101): the `zadex_library` post type, its REST routes, the starter kits and the
 * site kit import/export admin page. Wired from Plugin::boot() with one line.
 */
final class Library
{
    public Store $store;
    public Kits $kits;
    public SiteKit $site_kit;
    public LibraryController $api;
    private Settings $settings;

    public function __construct(WidgetRegistry $widgets, Settings $settings)
    {
        $this->store = new Store($widgets);
        $this->kits = new Kits($widgets, $settings);
        $this->site_kit = new SiteKit($widgets, $settings, $this->store);
        $this->api = new LibraryController($widgets, $this->store, $this->kits);
        $this->settings = $settings;
    }

    public function register(): void
    {
        add_action('init', [Store::class, 'register_post_type']);
        $this->api->register();
        if (is_admin()) {
            (new ImportExport($this->site_kit, $this->settings, $this->kits))->register();
        }
    }
}
