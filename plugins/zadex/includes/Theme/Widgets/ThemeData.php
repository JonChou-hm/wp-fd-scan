<?php
namespace Zadex\Theme\Widgets;

defined('ABSPATH') || exit;

use Zadex\Dynamic\Context;
use Zadex\Frontend\Renderer;
use Zadex\Theme\TemplatePost;

/**
 * Shared helpers of the theme widgets (T115-T117: site-logo, nav-menu, post-*, archive-*, breadcrumbs ...).
 *
 *  - the post a data widget renders: `Renderer::context()` (single templates set it to the post in the loop),
 *    and when that post is a theme template (the editor preview POST /render of a template) its preview post;
 *  - the menus option list for `optionsFrom: "menus"` (filter `zadex/editor/config`, key `data.menus`);
 *  - small rendering helpers (icons, whitelisted tags, editor-only notices, breakpoint widths).
 *
 * Wired by one line in Plugin.php: `\Zadex\Theme\Widgets\ThemeData::register()`.
 */
final class ThemeData
{
    public static function register(): void
    {
        add_filter('zadex/editor/config', [self::class, 'editor_config'], 10, 1);
    }

    /** Adds `data.menus` (WordPress navigation menus) for select controls with `optionsFrom: "menus"`. */
    public static function editor_config($config): array
    {
        $config = is_array($config) ? $config : [];
        $data = is_array($config['data'] ?? null) ? $config['data'] : [];
        $data['menus'] = Menus::options();
        $config['data'] = $data;
        return $config;
    }

    /** Test override of is_preview() (null = detect REST_REQUEST). */
    public static ?bool $force_preview = null;

    /** @var null|callable(array): object test seam replacing `new WP_Query($args)` (archive-posts). */
    public static $query_factory = null;

    /**
     * The query an archive / product-archive template preview stands on (a local WP_Query set by
     * views/template-preview.php; the main query of that request stays the template's own).
     */
    public static ?object $preview_query = null;

    public static function set_preview_query(?object $query): void
    {
        self::$preview_query = $query;
    }

    /** The query "current query" widgets read: the template preview's query, else the main query. */
    public static function main_query(): ?object
    {
        if (self::$preview_query !== null) {
            return self::$preview_query;
        }
        $main = $GLOBALS['wp_query'] ?? null;
        return is_object($main) ? $main : null;
    }

    /** A posts query (object with `posts` and `max_num_pages`). */
    public static function query(array $args): object
    {
        if (is_callable(self::$query_factory)) {
            return (self::$query_factory)($args);
        }
        return new \WP_Query($args);
    }

    /** True while rendering an editor preview (POST /render): widgets then show placeholders instead of nothing. */
    public static function is_preview(): bool
    {
        if (self::$force_preview !== null) {
            return self::$force_preview;
        }
        return defined('REST_REQUEST') && REST_REQUEST;
    }

    /** The post a data widget renders (0 = none). A theme template stands for its preview post. */
    public static function post_id(Renderer $renderer): int
    {
        $id = $renderer->context()->post_id;
        if ($id > 0 && TemplatePost::is_template($id)) {
            return TemplatePost::preview_post($id);
        }
        return $id;
    }

    /** @return \WP_Post|null */
    public static function post(Renderer $renderer): ?object
    {
        $id = self::post_id($renderer);
        if ($id <= 0 || !function_exists('get_post')) {
            return null;
        }
        $post = get_post($id);
        return is_object($post) ? $post : null;
    }

    /** Dynamic-tag context for the post the widget renders (see post_id()). */
    public static function context(Renderer $renderer): Context
    {
        $ctx = $renderer->context();
        $id = self::post_id($renderer);
        return $id === $ctx->post_id ? $ctx : Context::for_post($id);
    }

    /**
     * True when the page being rendered is a theme template on its own (the editor canvas or preview of a
     * template, where archive widgets show the blog query instead of the request's query).
     */
    public static function in_template_preview(Renderer $renderer): bool
    {
        $id = $renderer->context()->post_id;
        return $id > 0 && TemplatePost::is_template($id);
    }

    /** Whitelisted HTML tag. */
    public static function tag($value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    /** Icon control value (`{library, value, svg}`) as markup ('' when empty). */
    public static function icon($icon, string $class): string
    {
        if (!is_array($icon)) {
            return '';
        }
        if (!empty($icon['svg']) && is_string($icon['svg'])) {
            return '<span class="' . esc_attr($class) . '" aria-hidden="true">' . \Zadex\Documents\Sanitizer::clean_svg($icon['svg']) . '</span>';
        }
        if (!empty($icon['value']) && is_string($icon['value'])) {
            $library = is_string($icon['library'] ?? null) ? $icon['library'] : '';
            return '<span class="' . esc_attr($class) . '" aria-hidden="true"><i class="' . esc_attr(trim($library . ' ' . $icon['value'])) . '"></i></span>';
        }
        return '';
    }

    /** Editor-only hint printed inside a widget with nothing to show (never on the live site). */
    public static function notice(string $text): string
    {
        return self::is_preview() ? '<span class="zx-theme-empty">' . esc_html($text) . '</span>' : '';
    }

    /** Width in px of a max-width breakpoint (site settings, else the defaults); 0 when unknown. */
    public static function breakpoint_px(string $key): int
    {
        $all = null;
        if (class_exists('\Zadex\Plugin') && defined('ZADEX_WIDGETS_PATH')) {
            try {
                $plugin = \Zadex\Plugin::instance();
                $all = isset($plugin->settings) ? $plugin->settings->breakpoints() : null;
            } catch (\Throwable $e) {
                $all = null;
            }
        }
        if (!is_array($all)) {
            $all = \Zadex\Settings::default_breakpoints();
        }
        $bp = $all[$key] ?? null;
        if (!is_array($bp) || ($bp['direction'] ?? 'max') !== 'max') {
            return 0;
        }
        return max(0, (int) ($bp['value'] ?? 0));
    }

    /**
     * `data-zx-collapse` value of a menu: "always", a max width in px, or '' (never collapses).
     */
    public static function collapse_attr(string $setting): string
    {
        if ($setting === 'always') {
            return 'always';
        }
        if ($setting === '' || $setting === 'none') {
            return '';
        }
        $px = self::breakpoint_px($setting);
        return $px > 0 ? (string) $px : '';
    }

    /** Adds classes to the start of the `class="…"` attribute of a root attribute string. */
    public static function add_classes(string $attrs, array $classes): string
    {
        $classes = array_filter(array_map('sanitize_html_class', $classes));
        if (!$classes) {
            return $attrs;
        }
        return (string) preg_replace('/class="/', 'class="' . implode(' ', $classes) . ' ', $attrs, 1);
    }

    /** A url control value (`{url, target, nofollow}`) as ` href="…" target rel` attributes ('' when empty). */
    public static function link_attrs($link): string
    {
        $link = is_array($link) ? $link : [];
        $href = isset($link['url']) && is_string($link['url']) ? $link['url'] : '';
        if ($href === '') {
            return '';
        }
        $rel = [];
        if (!empty($link['nofollow'])) {
            $rel[] = 'nofollow';
        }
        $blank = ($link['target'] ?? '') === '_blank';
        if ($blank) {
            $rel[] = 'noopener';
        }
        return ' href="' . esc_url($href) . '"' . ($blank ? ' target="_blank"' : '') . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '');
    }
}
