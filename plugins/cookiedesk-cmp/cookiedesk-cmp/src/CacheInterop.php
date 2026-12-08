<?php

declare(strict_types=1);
namespace CookieDesk\WordPress;

/** Advice only: never disable another plugin, purge external caches or rewrite optimization settings. */
final class CacheInterop
{
    private const PLUGINS = [
        'litespeed-cache/litespeed-cache.php'=>'LiteSpeed Cache',
        'wp-rocket/wp-rocket.php'=>'WP Rocket',
        'autoptimize/autoptimize.php'=>'Autoptimize',
        'w3-total-cache/w3-total-cache.php'=>'W3 Total Cache',
        'wp-fastest-cache/wpFastestCache.php'=>'WP Fastest Cache',
        'perfmatters/perfmatters.php'=>'Perfmatters',
        'sg-cachepress/sg-cachepress.php'=>'SiteGround Optimizer',
    ];
    /** @return array<string,mixed> */
    public static function report(): array
    {
        $active=function_exists('get_option') ? get_option('active_plugins',[]):[];
        $network=function_exists('get_site_option') ? get_site_option('active_sitewide_plugins',[]):[];
        $active=is_array($active)?$active:[];
        $network=is_array($network)?$network:[];
        $detected=[];
        foreach (self::PLUGINS as $entry=>$label) {
            if (in_array($entry,$active,true) || array_key_exists($entry,$network)) $detected[]=$label;
        }
        return ['known_active'=>array_values($detected),
            'exclusions'=>['cookiedesk-bootstrap.js','assets/resources.js','assets/health.js',
                'assets/consent-api.js','wp-consent-api'],
            'required_actions'=>['exclude_from_js_delay','exclude_from_async_defer_conversion',
                'exclude_from_js_combine_reordering','owner_purge_page_and_cdn_cache_then_rescan'],
            'changes_applied'=>false,'hardcoded_tags_verified'=>false,'cache_parity_verified'=>false,
            'unsupported_optimizer_behavior'=>'review_required'];
    }
}
