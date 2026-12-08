<?php
namespace Zadex\SiteAssets;

defined('ABSPATH') || exit;

use WP_Error;
use Zadex\Settings;

/**
 * Custom fonts (T166): private CPT `zadex_font` ("Zadex → Custom Fonts") + Adobe Fonts (Typekit) project.
 *
 * A font post: title = family name, meta `_zadex_font_variations` (JSON list of {weight, style, files:
 * {woff2|woff|ttf: {id, url}}}), `_zadex_font_display` (auto|block|swap|fallback|optional). Font files are media
 * library attachments; their mime types are only allowed while one of our upload handlers runs for a user with
 * the capability (allow_uploads()).
 *
 * Every saved font is cached in the option `zadex_custom_fonts` (list of the same shape + family + display) so
 * font_face_css() never queries the CPT. The `@font-face` block is queued on `wp_enqueue_scripts` (handle `zadex-custom-fonts`,
 * so also inside the editor preview) and the editor receives the families (picker group "Custom fonts") and the
 * CSS through the `zadex/editor/config` filter (`siteAssets.fonts`).
 *
 * Adobe Fonts: `zadex_settings.adobe_fonts = {project, families: [{family, label}], manual: bool, fetched}`; the
 * kit stylesheet https://use.typekit.net/<project>.css is enqueued (handle `zadex-adobe-fonts`) and the families
 * are fetched once from the Typekit JSON API when the project id is saved (or typed manually).
 */
final class Fonts
{
    public const POST_TYPE = 'zadex_font';
    public const CAPABILITY = 'edit_theme_options';
    public const META_VARIATIONS = '_zadex_font_variations';
    public const META_DISPLAY = '_zadex_font_display';
    public const CACHE_OPTION = 'zadex_custom_fonts';
    public const ADOBE_KEY = 'adobe_fonts';
    public const ADOBE_HANDLE = 'zadex-adobe-fonts';

    /** File extension => CSS `format()`. Order = `src` order (best first). */
    public const FORMATS = ['woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype'];
    public const MIMES = ['woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf'];
    public const DISPLAYS = ['auto', 'block', 'swap', 'fallback', 'optional'];
    public const WEIGHTS = ['100', '200', '300', '400', '500', '600', '700', '800', '900'];
    public const STYLES = ['normal', 'italic'];

    private Settings $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    public function register(): void
    {
        add_action('init', [self::class, 'register_post_type']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_font_faces'], 5);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_adobe']);
    }

    public static function register_post_type(): void
    {
        $caps = [];
        foreach (['edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts', 'create_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts'] as $cap) {
            $caps[$cap] = self::CAPABILITY;
        }
        register_post_type(self::POST_TYPE, [
            'labels'              => ['name' => __('Custom fonts', 'zadex'), 'singular_name' => __('Custom font', 'zadex')],
            'public'              => false,
            'publicly_queryable'  => false,
            'exclude_from_search' => true,
            'show_ui'             => false,
            'show_in_nav_menus'   => false,
            'show_in_rest'        => false,
            'rewrite'             => false,
            'query_var'           => false,
            'supports'            => ['title'],
            'capabilities'        => $caps,
            'map_meta_cap'        => false,
        ]);
    }

    /* ------------------------------------------------------------------ sanitizing */

    /** A CSS-safe family name: letters, digits, spaces, `-`, `_`, `.` (no quotes, braces, semicolons). */
    public static function sanitize_family($family): string
    {
        $family = is_string($family) ? $family : '';
        $family = preg_replace('/\s+/u', ' ', $family) ?? '';
        $family = preg_replace('/[^\p{L}\p{N} _\-.]/u', '', $family) ?? '';
        return substr(trim(preg_replace('/ {2,}/', ' ', $family) ?? ''), 0, 80);
    }

    public static function sanitize_display($display): string
    {
        return in_array($display, self::DISPLAYS, true) ? (string) $display : 'swap';
    }

    /** @param mixed $raw @return array<int, array{weight: string, style: string, files: array<string, array{id: int, url: string}>}> */
    public static function sanitize_variations($raw): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $v) {
            if (!is_array($v)) {
                continue;
            }
            $files = [];
            foreach (array_keys(self::FORMATS) as $ext) {
                $f = $v['files'][$ext] ?? null;
                if (!is_array($f)) {
                    continue;
                }
                $url = is_string($f['url'] ?? null) ? esc_url_raw($f['url']) : '';
                if ($url === '' || !preg_match('#^(https?:)?//|^/#i', $url)) {
                    continue;
                }
                $files[$ext] = ['id' => max(0, (int) ($f['id'] ?? 0)), 'url' => $url];
            }
            $weight = in_array((string) ($v['weight'] ?? ''), self::WEIGHTS, true) ? (string) $v['weight'] : '400';
            $style = in_array($v['style'] ?? '', self::STYLES, true) ? (string) $v['style'] : 'normal';
            $out[] = ['weight' => $weight, 'style' => $style, 'files' => $files];
            if (count($out) >= 36) {
                break;
            }
        }
        return $out;
    }

    /* ------------------------------------------------------------------ CSS */

    /**
     * `@font-face` rules for the given fonts (one per variation with at least one file).
     *
     * @param array<int, array{family: string, display?: string, variations: array}> $fonts
     */
    public static function font_face_css(array $fonts): string
    {
        $out = [];
        foreach ($fonts as $font) {
            $family = self::sanitize_family($font['family'] ?? '');
            if ($family === '') {
                continue;
            }
            $display = self::sanitize_display($font['display'] ?? 'swap');
            foreach (self::sanitize_variations($font['variations'] ?? []) as $v) {
                $src = [];
                foreach (self::FORMATS as $ext => $format) {
                    if (isset($v['files'][$ext])) {
                        $src[] = 'url("' . self::css_url($v['files'][$ext]['url']) . '") format("' . $format . '")';
                    }
                }
                if (!$src) {
                    continue;
                }
                $out[] = '@font-face{font-family:"' . $family . '";src:' . implode(',', $src) . ';font-weight:' . $v['weight'] . ';font-style:' . $v['style'] . ';font-display:' . $display . '}';
            }
        }
        return implode("\n", $out);
    }

    /** A URL that cannot break out of `url("…")`. */
    private static function css_url(string $url): string
    {
        return str_replace(['"', '\\', "\n", "\r", '(', ')', '<', '>'], ['%22', '%5C', '', '', '%28', '%29', '%3C', '%3E'], $url);
    }

    /* ------------------------------------------------------------------ repository */

    /** @return int|WP_Error */
    public function save(array $input, int $id = 0)
    {
        if (!current_user_can(self::CAPABILITY)) {
            return new WP_Error('zadex_forbidden', __('You are not allowed to manage fonts.', 'zadex'), ['status' => 403]);
        }
        $family = self::sanitize_family($input['family'] ?? '');
        if ($family === '') {
            return new WP_Error('zadex_font_family', __('Enter a font family name.', 'zadex'), ['status' => 400]);
        }
        if ($id > 0) {
            $post = get_post($id);
            if (!$post || $post->post_type !== self::POST_TYPE) {
                return new WP_Error('zadex_not_found', __('Font not found.', 'zadex'), ['status' => 404]);
            }
        }
        $args = ['post_type' => self::POST_TYPE, 'post_title' => $family, 'post_status' => 'publish', 'post_content' => ''];
        if ($id > 0) {
            $args['ID'] = $id;
        }
        $result = $id > 0 ? wp_update_post(wp_slash($args), true) : wp_insert_post(wp_slash($args), true);
        if (is_wp_error($result)) {
            return $result;
        }
        $id = (int) $result;
        update_post_meta($id, self::META_VARIATIONS, wp_slash((string) wp_json_encode(self::sanitize_variations($input['variations'] ?? []), JSON_UNESCAPED_SLASHES)));
        update_post_meta($id, self::META_DISPLAY, self::sanitize_display($input['display'] ?? 'swap'));
        $this->rebuild_cache();
        return $id;
    }

    public function delete(int $id): bool
    {
        $post = get_post($id);
        if (!current_user_can(self::CAPABILITY) || !$post || $post->post_type !== self::POST_TYPE) {
            return false;
        }
        wp_delete_post($id, true);
        $this->rebuild_cache();
        return true;
    }

    public function get(int $id): ?array
    {
        $post = $id > 0 ? get_post($id) : null;
        return $post && $post->post_type === self::POST_TYPE ? self::from_post($post) : null;
    }

    public static function from_post(\WP_Post $post): array
    {
        $variations = json_decode((string) get_post_meta((int) $post->ID, self::META_VARIATIONS, true), true);
        return [
            'id'         => (int) $post->ID,
            'family'     => self::sanitize_family($post->post_title),
            'display'    => self::sanitize_display(get_post_meta((int) $post->ID, self::META_DISPLAY, true)),
            'variations' => self::sanitize_variations($variations),
        ];
    }

    /** Every font post (admin list). */
    public function all(): array
    {
        $posts = get_posts(['post_type' => self::POST_TYPE, 'post_status' => ['publish', 'draft', 'private'], 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC']);
        return array_map([self::class, 'from_post'], $posts);
    }

    public function rebuild_cache(): void
    {
        update_option(self::CACHE_OPTION, array_values(array_filter($this->all(), static fn(array $f): bool => $f['family'] !== '')));
    }

    /** Cached fonts (frontend). */
    public function fonts(): array
    {
        $cache = get_option(self::CACHE_OPTION, []);
        return is_array($cache) ? $cache : [];
    }

    public function css(): string
    {
        return self::font_face_css($this->fonts());
    }

    /** The `@font-face` rules as the inline style of the empty handle `zadex-custom-fonts` (printed in <head>). */
    public function enqueue_font_faces(): void
    {
        \Zadex\Frontend\Styles::add('zadex-custom-fonts', $this->css());
    }

    /* ------------------------------------------------------------------ Adobe Fonts */

    public static function sanitize_project($project): string
    {
        return substr(preg_replace('/[^a-z0-9]/', '', strtolower(is_string($project) ? trim($project) : '')) ?? '', 0, 32);
    }

    /** @return array{project: string, families: array<int, array{family: string, label: string}>, manual: bool, fetched: int} */
    public function adobe(): array
    {
        $raw = $this->settings->get(self::ADOBE_KEY, []);
        $raw = is_array($raw) ? $raw : [];
        return [
            'project'  => self::sanitize_project($raw['project'] ?? ''),
            'families' => self::sanitize_adobe_families($raw['families'] ?? []),
            'manual'   => !empty($raw['manual']),
            'fetched'  => (int) ($raw['fetched'] ?? 0),
        ];
    }

    /** @param mixed $raw list of {family, label} or strings (one family per line) */
    public static function sanitize_adobe_families($raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\r\n,]+/', $raw) ?: [];
        }
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $item) {
            $family = self::sanitize_family(is_array($item) ? ($item['family'] ?? '') : $item);
            if ($family === '' || isset($out[$family])) {
                continue;
            }
            $label = is_array($item) ? self::sanitize_family($item['label'] ?? '') : '';
            $out[$family] = ['family' => $family, 'label' => $label !== '' ? $label : $family];
        }
        return array_slice(array_values($out), 0, 100);
    }

    /**
     * Families of a published kit from the Typekit JSON API (`kit.families[].slug` is the CSS family name).
     *
     * @return array<int, array{family: string, label: string}>|WP_Error
     */
    public static function fetch_adobe_families(string $project)
    {
        $project = self::sanitize_project($project);
        if ($project === '') {
            return [];
        }
        $response = wp_remote_get('https://typekit.com/api/v1/json/kits/' . $project . '/published', ['timeout' => 8]);
        if (is_wp_error($response)) {
            return $response;
        }
        if ((int) wp_remote_retrieve_response_code($response) !== 200) {
            return new WP_Error('zadex_adobe', __('Adobe Fonts did not return this project. Check that the project id is right and published.', 'zadex'));
        }
        return self::parse_adobe_kit((string) wp_remote_retrieve_body($response));
    }

    /** @return array<int, array{family: string, label: string}> */
    public static function parse_adobe_kit(string $json): array
    {
        $data = json_decode($json, true);
        $families = is_array($data['kit']['families'] ?? null) ? $data['kit']['families'] : [];
        $list = [];
        foreach ($families as $f) {
            if (!is_array($f)) {
                continue;
            }
            $family = (string) ($f['slug'] ?? '');
            if ($family === '' && is_string($f['css_stack'] ?? null)) {
                $family = trim((string) strtok($f['css_stack'], ','), "\"' ");
            }
            $list[] = ['family' => $family, 'label' => (string) ($f['name'] ?? $family)];
        }
        return self::sanitize_adobe_families($list);
    }

    /**
     * Saves the Adobe project. A new project id fetches its families once; typed families win (manual mode).
     *
     * @return array|WP_Error the saved settings
     */
    public function save_adobe(string $project, string $manual_families = '', bool $refresh = false)
    {
        if (!current_user_can(self::CAPABILITY)) {
            return new WP_Error('zadex_forbidden', __('You are not allowed to manage fonts.', 'zadex'));
        }
        $current = $this->adobe();
        $project = self::sanitize_project($project);
        $manual = self::sanitize_adobe_families($manual_families);
        $next = ['project' => $project, 'families' => $current['families'], 'manual' => false, 'fetched' => $current['fetched']];
        $error = null;
        if ($project === '') {
            $next['families'] = [];
            $next['fetched'] = 0;
        } elseif ($manual) {
            $next['families'] = $manual;
            $next['manual'] = true;
        } elseif ($refresh || $project !== $current['project'] || $current['manual'] || !$current['families']) {
            $fetched = self::fetch_adobe_families($project);
            if (is_wp_error($fetched)) {
                $error = $fetched;
                $next['families'] = $project === $current['project'] ? $current['families'] : [];
            } else {
                $next['families'] = $fetched;
                $next['fetched'] = time();
            }
        }
        $this->settings->update([self::ADOBE_KEY => $next]);
        return $error ?? $next;
    }

    public static function adobe_css_url(string $project): string
    {
        return 'https://use.typekit.net/' . self::sanitize_project($project) . '.css';
    }

    public function enqueue_adobe(): void
    {
        $adobe = $this->adobe();
        if ($adobe['project'] !== '') {
            wp_enqueue_style(self::ADOBE_HANDLE, self::adobe_css_url($adobe['project']), [], ZADEX_VERSION);
        }
    }

    /* ------------------------------------------------------------------ editor */

    /** `siteAssets.fonts` for the editor config. */
    public function editor_config(): array
    {
        $families = [];
        foreach ($this->fonts() as $font) {
            $weights = array_values(array_unique(array_map(static fn(array $v): string => $v['weight'], $font['variations'] ?? [])));
            $families[] = ['family' => $font['family'], 'label' => $font['family'], 'source' => 'custom', 'weights' => $weights];
        }
        $adobe = $this->adobe();
        foreach ($adobe['project'] !== '' ? $adobe['families'] : [] as $f) {
            $families[] = ['family' => $f['family'], 'label' => $f['label'], 'source' => 'adobe'];
        }
        return [
            'families'    => $families,
            'css'         => $this->css(),
            'stylesheets' => $adobe['project'] !== '' ? [['id' => self::ADOBE_HANDLE . '-css', 'url' => self::adobe_css_url($adobe['project'])]] : [],
        ];
    }

    /* ------------------------------------------------------------------ uploads */

    /** Whether the bytes of a file look like the font format its extension claims. */
    public static function font_magic_ok(string $path, string $ext): bool
    {
        // Only the 4-byte signature of the uploaded temp file is read; WP_Filesystem has no partial read.
        $fh = is_file($path) ? fopen($path, 'rb') : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reads the font magic bytes of the upload temp file.
        if (!$fh) {
            return false;
        }
        $magic = (string) fread($fh, 4); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- see above.
        fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
        return self::magic_matches($magic, $ext);
    }

    public static function magic_matches(string $magic, string $ext): bool
    {
        switch (strtolower($ext)) {
            case 'woff2':
                return $magic === 'wOF2';
            case 'woff':
                return $magic === 'wOFF';
            case 'ttf':
                return in_array($magic, ["\x00\x01\x00\x00", 'true', 'OTTO'], true);
        }
        return false;
    }

    /** `upload_mimes` while our handler runs: the font types for users who can manage fonts. */
    public static function allow_font_mimes(array $mimes): array
    {
        if (current_user_can(self::CAPABILITY)) {
            foreach (self::MIMES as $ext => $mime) {
                $mimes[$ext] = $mime;
            }
        }
        return $mimes;
    }

    /**
     * `wp_check_filetype_and_ext` while our handler runs: PHP's fileinfo reports fonts inconsistently
     * (application/octet-stream, font/sfnt …), so a font whose magic bytes match its extension is accepted.
     */
    public static function check_font_filetype($data, $file, $filename, $mimes)
    {
        $ext = strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION));
        if (isset(self::MIMES[$ext]) && current_user_can(self::CAPABILITY) && self::font_magic_ok((string) $file, $ext)) {
            return ['ext' => $ext, 'type' => self::MIMES[$ext], 'proper_filename' => false];
        }
        return $data;
    }

    /** Runs $callback with the font upload filters on (and removes them afterwards). */
    public static function with_font_uploads(callable $callback)
    {
        add_filter('upload_mimes', [self::class, 'allow_font_mimes'], 99);
        add_filter('wp_check_filetype_and_ext', [self::class, 'check_font_filetype'], 99, 4);
        try {
            return $callback();
        } finally {
            remove_filter('upload_mimes', [self::class, 'allow_font_mimes'], 99);
            remove_filter('wp_check_filetype_and_ext', [self::class, 'check_font_filetype'], 99);
        }
    }

    /**
     * Stores one uploaded font file (a `$_FILES`-style array) in the media library.
     *
     * @return array{id: int, url: string}|WP_Error
     */
    public static function upload(array $file)
    {
        if (!current_user_can(self::CAPABILITY)) {
            return new WP_Error('zadex_forbidden', __('You are not allowed to manage fonts.', 'zadex'));
        }
        $name = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ((int) ($file['error'] ?? 1) !== 0 || !isset(self::MIMES[$ext])) {
            return new WP_Error('zadex_font_type', __('Font files must be .woff2, .woff or .ttf.', 'zadex'));
        }
        if ((int) ($file['size'] ?? 0) > 10 * 1024 * 1024 || !self::font_magic_ok((string) ($file['tmp_name'] ?? ''), $ext)) {
            return new WP_Error('zadex_font_type', __('This file is not a valid font file.', 'zadex'));
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $key = 'zadex_font_upload';
        $_FILES[$key] = $file;
        $id = self::with_font_uploads(static fn() => media_handle_upload($key, 0, [], ['test_form' => false]));
        unset($_FILES[$key]);
        if (is_wp_error($id)) {
            return $id;
        }
        return ['id' => (int) $id, 'url' => (string) wp_get_attachment_url((int) $id)];
    }
}
