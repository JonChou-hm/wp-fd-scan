<?php

namespace SoftminalCache\App\Import\Sources;

use SoftminalCache\App\Import\Mapping;
use SoftminalCache\App\Import\Result;

if (!defined('ABSPATH')) {
    exit;
}

/** Perfmatters: one option, `perfmatters_options`, with a few nested groups. It has no page cache. */
final class Perfmatters extends Base
{
    public function id(): string
    {
        return 'perfmatters';
    }

    public function name(): string
    {
        return 'Perfmatters';
    }

    public function folder(): string
    {
        return 'perfmatters';
    }

    public function read(callable $option): ?array
    {
        return self::arrayOf($option('perfmatters_options'));
    }

    public function map(array $raw): array
    {
        $r      = new Result();
        $on     = static fn(string $key): bool => Mapping::on($raw[$key] ?? null);
        $group  = static fn(string $name): array => isset($raw[$name]) && is_array($raw[$name]) ? $raw[$name] : [];
        $lazy   = $group('lazyload');
        $fonts  = $group('fonts');
        $assets = $group('assets');

        self::emoji($r, $on('disable_emojis'));
        self::embeds($r, $on('disable_embeds'));
        self::queryStrings($r, $on('remove_query_strings'));
        self::jqueryMigrate($r, $on('remove_jquery_migrate') || $on('disable_jquery_migrate'));
        $r->flag('modules.bloat.dashicons', $on('disable_dashicons'), __('Remove Dashicons for visitors', 'softminal-cache'));
        $r->flag('modules.bloat.xmlrpc', $on('disable_xmlrpc'), __('Turn off XML-RPC', 'softminal-cache'));
        $r->flag('modules.bloat.head_links', $on('remove_rsd_link') || $on('remove_wlwmanifest_link') || $on('remove_shortlink') || $on('remove_rest_api_links'), __('Remove extra links from the page head', 'softminal-cache'));
        $r->flag('modules.bloat.self_pingbacks', $on('disable_self_pingbacks'), __('Stop pingbacks to your own site', 'softminal-cache'));
        $r->flag('modules.bloat.feeds', $on('disable_rss_feeds'), __('Turn off RSS feeds', 'softminal-cache'));
        $r->flag('modules.bloat.rest_anonymous', in_array($raw['disable_rest_api'] ?? '', ['disable_non_admins', 'disable_logged_out'], true), __('Keep the WordPress REST API for logged-in users', 'softminal-cache'));
        $r->flag('modules.bloat.cart_fragments', $on('disable_woocommerce_cart_fragmentation'), __('Stop WooCommerce cart fragments outside the shop', 'softminal-cache'));
        $r->flag('modules.bloat.woo_assets', $on('disable_woocommerce_scripts'), __('Remove WooCommerce files outside the shop', 'softminal-cache'));

        self::lazyImages($r, Mapping::on($lazy['lazy_loading'] ?? null));
        self::lazyFrames($r, Mapping::on($lazy['lazy_loading_iframes'] ?? null));
        self::dimensions($r, Mapping::on($lazy['image_dimensions'] ?? null));
        self::localFonts($r, Mapping::on($fonts['local_google_fonts'] ?? null));
        self::fontSwap($r, Mapping::on($fonts['display_swap'] ?? null));
        $r->flag('modules.bloat.google_fonts', Mapping::on($fonts['disable_google_fonts'] ?? null), __('Remove Google Fonts', 'softminal-cache'));
        self::minifyJs($r, Mapping::on($assets['minify_js'] ?? null));
        self::minifyCss($r, Mapping::on($assets['minify_css'] ?? null));
        self::deferJs($r, Mapping::on($assets['defer_js'] ?? null));
        self::files($r, 'js', Mapping::assets($assets['defer_js_exclusions'] ?? []), __('Scripts left alone', 'softminal-cache'));

        self::delay($r, Mapping::on($assets['delay_js'] ?? null));
        $r->skip(__('Script Manager rules (set these up again under Optimize)', 'softminal-cache'), Mapping::on($assets['script_manager'] ?? null));
        $r->skip(__('Remove unused CSS (not available yet)', 'softminal-cache'), Mapping::on($assets['remove_unused_css'] ?? null));
        self::cdn($r, Mapping::on($group('cdn')['enable_cdn'] ?? null), [(string) ($group('cdn')['cdn_url'] ?? '')], Mapping::assets($group('cdn')['cdn_exclusions'] ?? []));

        return $r->toArray();
    }
}
