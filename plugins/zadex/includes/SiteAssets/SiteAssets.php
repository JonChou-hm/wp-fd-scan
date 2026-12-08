<?php
namespace Zadex\SiteAssets;

defined('ABSPATH') || exit;

use Zadex\Admin\CustomFontsPage;
use Zadex\Admin\CustomIconsPage;
use Zadex\Settings;

/**
 * Site assets (T166 custom fonts, T167 custom icon sets): wires the services, the admin pages
 * ("Zadex → Custom Fonts / Custom Icons") and the editor config
 * (`siteAssets = {fonts: {families, css, stylesheets}, iconSets: [...]}`).
 *
 * Arbitrary code (custom CSS / JS snippets) is intentionally not supported (WordPress.org guideline): old
 * `zadex_snippet` posts and `zadex_global.customCss` values are ignored and never output.
 */
final class SiteAssets
{
    public Fonts $fonts;
    public IconSets $icons;

    public function __construct(Settings $settings)
    {
        $this->fonts = new Fonts($settings);
        $this->icons = new IconSets();
    }

    public function register(): void
    {
        $this->fonts->register();
        $this->icons->register();
        add_filter('zadex/editor/config', [$this, 'editor_config']);
        if (is_admin()) {
            (new CustomFontsPage($this->fonts))->register();
            (new CustomIconsPage($this->icons))->register();
        }
    }

    public function editor_config(array $config): array
    {
        $config['siteAssets'] = [
            'fonts'    => $this->fonts->editor_config(),
            'iconSets' => $this->icons->editor_config(),
        ];
        return $config;
    }
}
