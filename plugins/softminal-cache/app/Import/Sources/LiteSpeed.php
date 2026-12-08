<?php

namespace SoftminalCache\App\Import\Sources;

use SoftminalCache\App\Import\Mapping;
use SoftminalCache\App\Import\Result;

if (!defined('ABSPATH')) {
    exit;
}

/** LiteSpeed Cache: one option per setting, named `litespeed.conf.<key>`. */
final class LiteSpeed extends Base
{
    const KEYS = [
        'cache', 'cache-priv', 'cache-mobile', 'cache-ttl_pub', 'cache-exc', 'cache-exc_cookies', 'cache-browser',
        'optm-css_min', 'optm-js_min', 'optm-js_defer', 'optm-css_exc', 'optm-js_exc', 'optm-js_defer_exc',
        'optm-emoji_rm', 'optm-qs_rm', 'optm-ggfonts_async', 'optm-css_font_display', 'media-lazy', 'media-iframe_lazy', 'media-add_missing_sizes',
        'crawler', 'optm-css_comb', 'optm-js_comb', 'optm-css_async', 'optm-ucss', 'optm-js_delay_inc', 'cdn',
    ];

    public function id(): string
    {
        return 'litespeed';
    }

    public function name(): string
    {
        return 'LiteSpeed Cache';
    }

    public function folder(): string
    {
        return 'litespeed-cache';
    }

    public function read(callable $option): ?array
    {
        $found = [];
        foreach (self::KEYS as $key) {
            $value = $option('litespeed.conf.' . $key);
            if ($value !== false && $value !== null) {
                $found[$key] = $value;
            }
        }

        return $found === [] ? null : $found;
    }

    public function map(array $raw): array
    {
        $r  = new Result();
        $on = static fn(string $key): bool => Mapping::on($raw[$key] ?? null);

        self::lifetime($r, (int) ($raw['cache-ttl_pub'] ?? 0));
        self::exclusions($r, Mapping::exclusionsWith($raw['cache-exc'] ?? [], [Mapping::class, 'containsExclusion']));
        self::cookies($r, Mapping::cookies($raw['cache-exc_cookies'] ?? []));
        self::loggedIn($r, $on('cache-priv'));
        self::mobile($r, $on('cache-mobile'));
        self::browserCache($r, $on('cache-browser'));
        self::preload($r, $on('crawler'));

        self::minifyCss($r, $on('optm-css_min'));
        self::minifyJs($r, $on('optm-js_min'));
        self::minifyHtml($r, $on('optm-html_min'));
        // LiteSpeed's defer setting is 0 (off), 1 (defer) or 2 (delay); only a plain defer carries over.
        self::deferJs($r, (string) ($raw['optm-js_defer'] ?? '0') === '1');
        self::delay($r, (string) ($raw['optm-js_defer'] ?? '0') === '2');
        self::files($r, 'css', Mapping::assets($raw['optm-css_exc'] ?? []), __('Styles left alone', 'softminal-cache'));
        self::files($r, 'js', Mapping::assets(array_merge(Mapping::list($raw['optm-js_exc'] ?? []), Mapping::list($raw['optm-js_defer_exc'] ?? []))), __('Scripts left alone', 'softminal-cache'));

        self::lazyImages($r, $on('media-lazy'));
        self::lazyFrames($r, $on('media-iframe_lazy'));
        self::dimensions($r, $on('media-add_missing_sizes'));
        self::emoji($r, $on('optm-emoji_rm'));
        self::queryStrings($r, $on('optm-qs_rm'));
        // 2 is "swap" in LiteSpeed's font-display setting; the async switch is a different thing.
        self::fontSwap($r, (string) ($raw['optm-css_font_display'] ?? '') === '2');

        $r->skip(__('Remove unused CSS (not available yet)', 'softminal-cache'), $on('optm-ucss'));
        $r->skip(__('Critical CSS and async CSS (not available yet)', 'softminal-cache'), $on('optm-css_async'));
        self::combine($r, $on('optm-css_comb'), $on('optm-js_comb'));
        $mapping = is_array($raw['cdn-mapping'] ?? null) ? $raw['cdn-mapping'] : [];
        self::cdn($r, $on('cdn'), array_values(array_filter(array_map(static fn($row): string => is_array($row) ? (string) ($row['url'] ?? '') : '', $mapping))), Mapping::assets($raw['cdn-exc'] ?? []));

        return $r->toArray();
    }
}
