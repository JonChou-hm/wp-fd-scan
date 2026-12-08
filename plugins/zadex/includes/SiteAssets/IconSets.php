<?php
namespace Zadex\SiteAssets;

defined('ABSPATH') || exit;

use WP_Error;
use Zadex\Editor\EditorLoader;

/**
 * Custom icon sets (T167), "Zadex → Custom Icons".
 *
 * An imported set lives in `uploads/zadex/icons/<slug>/` (the font files as `<slug>.<ext>`, a generated
 * `style.css` and an empty `index.php`) and is registered in the option `zadex_icon_sets`:
 * `{<slug>: {slug, label, format, count, icons: string[], fonts: string[], version}}`.
 *
 * Classes: the library class is `zxi-<slug>` and an icon is `zxi-<slug>-<name>`, so widgets render it like any
 * icon-font value (`<i class="zxi-<slug> zxi-<slug>-<name>">`, IconValue {library, value}). The stylesheet
 * (handle `zadex-icons-<slug>`) is enqueued on the frontend only when a rendered element uses the set (detected
 * from its settings on `zadex/render/element`), always in the editor preview; the editor receives the sets through
 * `siteAssets.iconSets` and adds one picker tab per set.
 */
final class IconSets
{
    public const OPTION = 'zadex_icon_sets';
    public const CAPABILITY = 'edit_theme_options';
    public const PREFIX = 'zxi-';
    public const DIR = 'zadex/icons';

    /** @var array<string, true> sets used by the elements rendered on this request */
    private array $used = [];

    public function register(): void
    {
        add_filter('zadex/render/element', [$this, 'track'], 10, 3);
        add_action('wp_footer', [$this, 'enqueue_used'], 5);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_preview'], 30);
    }

    /** @return array<string, array> */
    public function all(): array
    {
        $sets = get_option(self::OPTION, []);
        return is_array($sets) ? array_filter($sets, 'is_array') : [];
    }

    public static function sanitize_slug($slug): string
    {
        $slug = strtolower(is_string($slug) ? $slug : '');
        $slug = preg_replace('/[^a-z0-9]+/', '', $slug) ?? '';
        return substr($slug, 0, 24);
    }

    /** A free slug derived from the label. */
    public function unique_slug(string $label): string
    {
        $base = self::sanitize_slug($label);
        if ($base === '') {
            $base = 'set';
        }
        $sets = $this->all();
        $slug = $base;
        for ($i = 2; isset($sets[$slug]); $i++) {
            $slug = substr($base, 0, 20) . $i;
        }
        return $slug;
    }

    /** @return array{dir: string, url: string} */
    public static function paths(string $slug): array
    {
        $up = wp_upload_dir(null, false);
        $base = rtrim((string) $up['basedir'], '/\\') . '/' . self::DIR . '/' . $slug;
        $url = rtrim((string) $up['baseurl'], '/') . '/' . self::DIR . '/' . $slug;
        return ['dir' => $base, 'url' => $url];
    }

    /**
     * Generated stylesheet of a set (font files are siblings: `<slug>.<ext>`).
     *
     * @param array<int, array{name: string, code: int}> $icons
     * @param string[] $fonts font extensions present
     */
    public static function css(string $slug, array $icons, array $fonts, string $version = ''): string
    {
        $cls = self::PREFIX . $slug;
        $src = [];
        foreach (Fonts::FORMATS as $ext => $format) {
            if (in_array($ext, $fonts, true)) {
                $src[] = 'url("' . $slug . '.' . $ext . ($version !== '' ? '?v=' . rawurlencode($version) : '') . '") format("' . $format . '")';
            }
        }
        $out = '@font-face{font-family:"' . $cls . '";src:' . implode(',', $src) . ';font-weight:normal;font-style:normal;font-display:block}' . "\n";
        $out .= '.' . $cls . '{display:inline-block;font-family:"' . $cls . '"!important;font-style:normal;font-weight:normal;font-variant:normal;line-height:1;text-transform:none;speak:never;-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale}' . "\n";
        foreach ($icons as $icon) {
            $name = IconSetParser::clean_name($icon['name'] ?? '');
            $code = (int) ($icon['code'] ?? 0);
            if ($name !== '' && $code > 0) {
                $out .= '.' . $cls . '-' . $name . '::before{content:"\\' . dechex($code) . '"}' . "\n";
            }
        }
        return $out;
    }

    /**
     * Imports a zip into a new set. @return array|WP_Error the registered set
     */
    public function import(string $zip_file, string $label = '')
    {
        if (!current_user_can(self::CAPABILITY)) {
            return new WP_Error('zadex_forbidden', __('You are not allowed to manage icon sets.', 'zadex'));
        }
        $parsed = IconSetParser::parse_zip($zip_file);
        if (is_wp_error($parsed)) {
            return $parsed;
        }
        $label = trim(sanitize_text_field($label));
        if ($label === '') {
            $label = (string) $parsed['name'];
        }
        $slug = $this->unique_slug($label);
        $paths = self::paths($slug);
        if (!wp_mkdir_p($paths['dir'])) {
            return new WP_Error('zadex_icons_write', __('The uploads folder is not writable.', 'zadex'));
        }
        $version = (string) time();
        $written = [];
        foreach ($parsed['fonts'] as $ext => $bytes) {
            if (\Zadex\Filesystem::put($paths['dir'] . '/' . $slug . '.' . $ext, (string) $bytes)) {
                $written[] = $ext;
            }
        }
        $css = self::css($slug, $parsed['icons'], $written, $version);
        if (!$written || !\Zadex\Filesystem::put($paths['dir'] . '/style.css', $css)) {
            self::remove_dir($paths['dir']);
            return new WP_Error('zadex_icons_write', __('The uploads folder is not writable.', 'zadex'));
        }
        \Zadex\Filesystem::put($paths['dir'] . '/index.php', "<?php\n// Silence is golden.\n");
        $set = [
            'slug'    => $slug,
            'label'   => substr($label, 0, 80),
            'format'  => (string) $parsed['format'],
            'count'   => count($parsed['icons']),
            'icons'   => array_column($parsed['icons'], 'name'),
            'fonts'   => $written,
            'version' => $version,
        ];
        $sets = $this->all();
        $sets[$slug] = $set;
        update_option(self::OPTION, $sets);
        return $set;
    }

    public function delete(string $slug): bool
    {
        $slug = self::sanitize_slug($slug);
        $sets = $this->all();
        if (!current_user_can(self::CAPABILITY) || $slug === '' || !isset($sets[$slug])) {
            return false;
        }
        self::remove_dir(self::paths($slug)['dir']);
        unset($sets[$slug]);
        update_option(self::OPTION, $sets);
        return true;
    }

    /** Removes the files a set wrote (only the known names, never a recursive delete of an arbitrary path). */
    private static function remove_dir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file) && preg_match('/\.(woff2|woff|ttf|css|php)$/', $file)) {
                wp_delete_file($file);
            }
        }
        $fs = self::filesystem();
        if ($fs !== null) {
            $fs->rmdir($dir);
        }
    }

    /** The WP_Filesystem instance (set up on demand), or null when it is not available. */
    private static function filesystem(): ?object
    {
        return \Zadex\Filesystem::get();
    }

    public function style_url(array $set): string
    {
        return self::paths((string) $set['slug'])['url'] . '/style.css';
    }

    public static function handle(string $slug): string
    {
        return 'zadex-icons-' . $slug;
    }

    /** `siteAssets.iconSets` for the editor config. */
    public function editor_config(): array
    {
        $out = [];
        foreach ($this->all() as $set) {
            $slug = self::sanitize_slug($set['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $out[] = [
                'slug'   => $slug,
                'label'  => (string) ($set['label'] ?? $slug),
                'prefix' => self::PREFIX . $slug,
                'css'    => add_query_arg(['ver' => (string) ($set['version'] ?? '')], $this->style_url($set)),
                'cssId'  => self::handle($slug) . '-css',
                'icons'  => array_values(array_filter(array_map('strval', (array) ($set['icons'] ?? [])))),
            ];
        }
        return $out;
    }

    /** Slugs of registered sets referenced in a settings array (library value `zxi-<slug>`). */
    public function sets_in(array $settings): array
    {
        $json = (string) wp_json_encode($settings);
        if (strpos($json, '"' . self::PREFIX) === false || !preg_match_all('/"' . preg_quote(self::PREFIX, '/') . '([a-z0-9]+)"/', $json, $m)) {
            return [];
        }
        return array_values(array_intersect(array_unique($m[1]), array_keys($this->all())));
    }

    /** `zadex/render/element`: remembers the sets used by the rendered elements. */
    public function track($html, $element = [], $settings = [])
    {
        if (is_array($element) && is_array($element['settings'] ?? null)) {
            foreach ($this->sets_in($element['settings']) as $slug) {
                $this->used[$slug] = true;
            }
        }
        return $html;
    }

    /** @return string[] */
    public function used(): array
    {
        return array_keys($this->used);
    }

    private function enqueue(string $slug): void
    {
        $sets = $this->all();
        if (isset($sets[$slug])) {
            wp_enqueue_style(self::handle($slug), $this->style_url($sets[$slug]), [], (string) ($sets[$slug]['version'] ?? ZADEX_VERSION));
        }
    }

    /** `wp_footer` 5: the stylesheets of the sets used on this page (printed with the late styles). */
    public function enqueue_used(): void
    {
        foreach ($this->used() as $slug) {
            $this->enqueue($slug);
        }
    }

    /** Editor preview: every set, so the canvas shows any icon. */
    public function enqueue_preview(): void
    {
        if (EditorLoader::is_preview()) {
            foreach (array_keys($this->all()) as $slug) {
                $this->enqueue((string) $slug);
            }
        }
    }
}
