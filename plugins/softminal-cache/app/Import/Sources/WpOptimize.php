<?php

namespace SoftminalCache\App\Import\Sources;

use SoftminalCache\App\Import\Mapping;
use SoftminalCache\App\Import\Result;

if (!defined('ABSPATH')) {
    exit;
}

/** WP-Optimize: `wpo_cache_config` (page cache) and `wpo_minify_config` (minify). */
final class WpOptimize extends Base
{
    public function id(): string
    {
        return 'wp-optimize';
    }

    public function name(): string
    {
        return 'WP-Optimize';
    }

    public function folder(): string
    {
        return 'wp-optimize';
    }

    public function read(callable $option): ?array
    {
        $cache  = self::arrayOf($option('wpo_cache_config'));
        $minify = self::arrayOf($option('wpo_minify_config'));
        if ($cache === null && $minify === null) {
            return null;
        }

        return ['cache' => $cache ?? [], 'minify' => $minify ?? []];
    }

    public function map(array $raw): array
    {
        $r      = new Result();
        $cache  = isset($raw['cache']) && is_array($raw['cache']) ? $raw['cache'] : [];
        $minify = isset($raw['minify']) && is_array($raw['minify']) ? $raw['minify'] : [];
        $c      = static fn(string $key): bool => Mapping::on($cache[$key] ?? null);
        $m      = static fn(string $key): bool => Mapping::on($minify[$key] ?? null);

        // page_cache_length is already seconds; the value/unit pair is what the admin typed.
        $seconds = isset($cache['page_cache_length']) && is_numeric($cache['page_cache_length']) && (int) $cache['page_cache_length'] > 0
            ? (int) $cache['page_cache_length']
            : Mapping::seconds($cache['page_cache_length_value'] ?? 0, (string) ($cache['page_cache_length_unit'] ?? 'hours'));
        self::lifetime($r, $seconds);
        self::exclusions($r, Mapping::exclusions($cache['cache_exception_urls'] ?? []));
        self::cookies($r, Mapping::cookies($cache['cache_exception_cookies'] ?? []));
        self::mobile($r, $c('enable_mobile_caching'));
        self::preload($r, $c('enable_schedule_preload'));
        self::browserCache($r, $c('enable_browser_cache') || $m('enable_browser_cache'));

        self::minifyCss($r, $m('enable_css_minification'));
        self::minifyJs($r, $m('enable_js_minification'));
        // WP-Optimize keeps html_minification on by default, so it only counts while its minify feature is on.
        self::minifyHtml($r, $m('enabled') && $m('html_minification'));
        self::deferJs($r, in_array((string) ($minify['enable_defer_js'] ?? ''), ['individual', 'all'], true));
        self::files($r, 'css', Mapping::assets($minify['exclude_css'] ?? []), __('Styles left alone', 'softminal-cache'));
        self::files($r, 'js', Mapping::assets($minify['exclude_js'] ?? []), __('Scripts left alone', 'softminal-cache'));
        self::emoji($r, $m('disable_emojis') || $c('disable_emojis'));

        self::combine($r, $m('enable_merging_of_css'), $m('enable_merging_of_js'));
        $r->skip(__('Critical CSS and async CSS (not available yet)', 'softminal-cache'), $m('async_css') || $m('enable_css_async'));

        return $r->toArray();
    }
}
