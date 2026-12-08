<?php

namespace SoftminalCache\App\Import\Sources;

use SoftminalCache\App\Import\Mapping;
use SoftminalCache\App\Import\Result;

if (!defined('ABSPATH')) {
    exit;
}

/** WP Rocket: one option, `wp_rocket_settings`. */
final class WpRocket extends Base
{
    public function id(): string
    {
        return 'wp-rocket';
    }

    public function name(): string
    {
        return 'WP Rocket';
    }

    public function folder(): string
    {
        return 'wp-rocket';
    }

    public function read(callable $option): ?array
    {
        return self::arrayOf($option('wp_rocket_settings'));
    }

    public function map(array $raw): array
    {
        $r = new Result();
        $on = static fn(string $key): bool => Mapping::on($raw[$key] ?? null);

        $lifetime = Mapping::seconds($raw['purge_cron_interval'] ?? 0, (string) ($raw['purge_cron_unit'] ?? 'HOUR_IN_SECONDS'));
        self::lifetime($r, $lifetime);
        self::exclusions($r, Mapping::exclusions($raw['cache_reject_uri'] ?? []));
        self::cookies($r, Mapping::cookies($raw['cache_reject_cookies'] ?? []));
        self::loggedIn($r, $on('cache_logged_user'));
        self::mobile($r, $on('do_caching_mobile_files'));
        self::preload($r, $on('manual_preload') || $on('automatic_preload'));

        self::minifyCss($r, $on('minify_css'));
        self::minifyJs($r, $on('minify_js'));
        self::minifyHtml($r, $on('minify_html'));
        self::deferJs($r, $on('defer_all_js'));
        self::files($r, 'css', Mapping::assets($raw['exclude_css'] ?? []), __('Styles left alone', 'softminal-cache'));
        self::files($r, 'js', Mapping::assets(array_merge(Mapping::list($raw['exclude_js'] ?? []), Mapping::list($raw['exclude_defer_js'] ?? []))), __('Scripts left alone', 'softminal-cache'));

        self::lazyImages($r, $on('lazyload'));
        self::lazyFrames($r, $on('lazyload_iframes'));
        self::dimensions($r, $on('image_dimensions'));
        self::emoji($r, $on('emoji'));
        self::embeds($r, $on('embeds'));
        self::localFonts($r, $on('host_fonts_locally'));
        $r->skip(__('Combine Google Fonts requests (not available)', 'softminal-cache'), $on('minify_google_fonts'));

        self::delay($r, $on('delay_js'));
        $r->skip(__('Remove unused CSS (not available yet)', 'softminal-cache'), $on('remove_unused_css'));
        $r->skip(__('Critical CSS and async CSS (not available yet)', 'softminal-cache'), $on('async_css'));
        self::combine($r, $on('minify_concatenate_css'), $on('minify_concatenate_js'));
        self::cdn($r, $on('cdn'), Mapping::list($raw['cdn_cnames'] ?? []), Mapping::assets($raw['cdn_reject_files'] ?? []));

        return $r->toArray();
    }
}
