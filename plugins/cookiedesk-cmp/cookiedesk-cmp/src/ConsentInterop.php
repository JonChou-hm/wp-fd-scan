<?php

declare(strict_types=1);
namespace CookieDesk\WordPress;

/** WP Consent API remains a separately installed interoperability plugin, not WordPress core. */
final class ConsentInterop
{
    public const HANDLE = 'cookiedesk-wp-consent-bridge';
    public const CATEGORIES = ['functional','statistics','statistics-anonymous','preferences','marketing'];

    /** Only our explicitly enabled, valid, site-local CMP can claim provider role. */
    public static function enabled(mixed $stored, mixed $legacy): bool
    {
        try { return Settings::fromStorage($stored,$legacy)->configuration->enabled; }
        catch (\InvalidArgumentException) { return false; }
    }
    public static function apiPresent(): bool
    {
        return function_exists('wp_get_consent_type') && function_exists('wp_has_consent');
    }
    /** Anonymous pre-consent must be strict. Do not supersede another CMP's explicit opt-in/out mode. */
    public function consentType(mixed $current): mixed
    {
        if (!self::enabled(get_option(Configuration::OPTION_NAME,Settings::defaults()),
            get_option('cookiedesk_cmp_resource_rules',ResourceRules::defaults()))) return $current;
        return $current===false || $current===null || $current==='' ? 'optin' : $current;
    }
    public function declareProvider(mixed $registered): bool
    {
        return self::enabled(get_option(Configuration::OPTION_NAME,Settings::defaults()),
            get_option('cookiedesk_cmp_resource_rules',ResourceRules::defaults())) || $registered===true;
    }
    public function register(): void
    {
        add_filter('wp_get_consent_type', [$this,'consentType'],10,1);
        add_filter('wp_consent_api_registered_cookiedesk-cmp/cookiedesk-cmp.php',[$this,'declareProvider'],10,1);
        add_action('wp_enqueue_scripts',[$this,'enqueue'],PHP_INT_MAX);
    }
    public function enqueue(): void
    {
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) return;
        if (!self::apiPresent() || !function_exists('wp_script_is')
            || !wp_script_is('wp-consent-api','enqueued')) return;
        $stored=get_option(Configuration::OPTION_NAME,Settings::defaults());
        try { $config=Settings::fromStorage($stored,
            get_option('cookiedesk_cmp_resource_rules',ResourceRules::defaults()))->configuration; }
        catch (\InvalidArgumentException) { return; }
        if (!$config->enabled) return;
        wp_enqueue_script(self::HANDLE,plugins_url('assets/consent-api.js',dirname(__DIR__).'/cookiedesk-cmp.php'),
            ['wp-consent-api'],Plugin::VERSION,true);
        wp_add_inline_script(self::HANDLE,
            'window.CookieDeskWpConsentConfig='.wp_json_encode(['public_key'=>$config->publicKey,
                'bridge_version'=>'1.0.0','consent_type'=>'optin'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';','before');
    }
    /** @return array<string,mixed> */
    public static function diagnostic(): array
    {
        $valid=self::enabled(get_option(Configuration::OPTION_NAME,Settings::defaults()),
            get_option('cookiedesk_cmp_resource_rules',ResourceRules::defaults()));
        $available=self::apiPresent();
        $type=$available?wp_get_consent_type():false;
        return ['provider_configured'=>$valid,'companion_installed'=>$available,
            'consent_type'=>is_string($type)?$type:'not_set',
            'state'=>!$valid?'cmp_not_connected':(!$available?'companion_missing':($type!=='optin'?'provider_conflict_review':'bridge_requires_live_verification')),
            'statistics_anonymous_policy'=>'requires_analytics_grant_not_auto_exempt',
            'service_consent_overridden'=>false,'php_server_consent_claimed'=>false,
            'actual_browser_blocking_verified'=>false];
    }
}
