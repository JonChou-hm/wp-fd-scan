<?php

namespace SoftminalCache\App\Import\Sources;

use SoftminalCache\App\Import\Mapping;
use SoftminalCache\App\Import\Result;

if (!defined('ABSPATH')) {
    exit;
}

/** WP Fastest Cache: two options holding JSON, `WpFastestCache` (settings) and `WpFastestCacheExclude` (rules). */
final class WpFastestCache extends Base
{
    public function id(): string
    {
        return 'wp-fastest-cache';
    }

    public function name(): string
    {
        return 'WP Fastest Cache';
    }

    public function folder(): string
    {
        return 'wp-fastest-cache';
    }

    public function read(callable $option): ?array
    {
        $settings = self::arrayOf($option('WpFastestCache'));
        if ($settings === null) {
            return null;
        }
        $rules = self::arrayOf($option('WpFastestCacheExclude'));

        return ['settings' => $settings, 'rules' => $rules === null ? [] : array_values($rules)];
    }

    public function map(array $raw): array
    {
        $r        = new Result();
        $settings = isset($raw['settings']) && is_array($raw['settings']) ? $raw['settings'] : [];
        $on       = static fn(string $key): bool => Mapping::on($settings[$key] ?? null);

        $r->skip(__('Logged-in users never see the cache (already the case here)', 'softminal-cache'), $on('wpFastestCacheLoggedInUser'));
        self::mobile($r, $on('wpFastestCacheMobile'));
        self::minifyCss($r, $on('wpFastestCacheMinifyCss'));
        self::minifyJs($r, $on('wpFastestCacheMinifyJs'));
        self::minifyHtml($r, $on('wpFastestCacheMinifyHtml'));
        self::emoji($r, $on('wpFastestCacheDisableEmojis'));
        self::lazyImages($r, $on('wpFastestCacheLazyLoad'));
        self::browserCache($r, $on('wpFastestCacheLBC'));
        self::compression($r, $on('wpFastestCacheGzip'));
        self::preload($r, $on('wpFastestCachePreload'));

        $pages   = [];
        $cookies = [];
        $css     = [];
        $js      = [];
        foreach (isset($raw['rules']) && is_array($raw['rules']) ? $raw['rules'] : [] as $rule) {
            if (!is_array($rule) || !isset($rule['content']) || !is_string($rule['content'])) {
                continue;
            }
            $content = trim($rule['content']);
            $kind    = (string) ($rule['type'] ?? 'page');
            $prefix  = (string) ($rule['prefix'] ?? 'exact');
            if ($content === '') {
                continue;
            }
            if ($kind === 'page') {
                $path = '/' . ltrim($content, '/');
                // "Starts with" and "contains" become wildcards; "exact" stays an exact path.
                $pages[] = $prefix === 'startwith' ? $path . '*' : ($prefix === 'contain' ? '*' . ltrim($path, '/') . '*' : $path);
            } elseif ($kind === 'cookie') {
                $cookies[] = $content;
            } elseif ($kind === 'css') {
                $css[] = $content;
            } elseif ($kind === 'js') {
                $js[] = $content;
            }
        }
        self::exclusions($r, Mapping::exclusions($pages));
        self::cookies($r, Mapping::cookies($cookies));
        self::files($r, 'css', Mapping::assets($css), __('Styles left alone', 'softminal-cache'));
        self::files($r, 'js', Mapping::assets($js), __('Scripts left alone', 'softminal-cache'));

        self::combine($r, $on('wpFastestCacheCombineCss'), $on('wpFastestCacheCombineJs'));
        $r->skip(__('Render-blocking scripts and critical CSS (not available yet)', 'softminal-cache'), $on('wpFastestCacheRenderBlocking') || $on('wpFastestCacheGenerateCriticalCss'));
        self::delay($r, $on('wpFastestCacheDelayJS'));

        return $r->toArray();
    }
}
