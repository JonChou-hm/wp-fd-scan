<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resolves portal / API / CDN hosts from GOGOGET_ENV.
 */
class GogoGet_Env
{
    public static function is_test(): bool
    {
        return strtolower((string) GOGOGET_ENV) !== 'production';
    }

    public static function portal_origin(): string
    {
        return self::is_test() ? 'https://test.gogofind.ai' : 'https://gogofind.ai';
    }

    /**
     * Short name in sentences (“Connect your gogofind.ai account”).
     */
    public static function brand_name(): string
    {
        return 'gogofind.ai';
    }

    /**
     * Plugin list and wp-admin menu label (Directory display name: gogofind Search).
     */
    public static function listing_name(): string
    {
        return 'gogofind Search';
    }

    /**
     * Brand domain as shown in copy. Hosts the plugin talks to come from portal_origin() and the API origins.
     */
    public static function brand_domain(): string
    {
        return 'gogofind.ai';
    }

    /**
     * Admin header wordmark (rocket + gogofind.ai), same artwork as the Wix dashboard header.
     */
    public static function logo_url(): string
    {
        return plugins_url('assets/gogofindLogo.png', GOGOGET_PLUGIN_FILE);
    }

    public static function auth_api_origin(): string
    {
        return self::is_test()
            ? 'https://auth-api-test.gogokc.ai'
            : 'https://auth-api.gogokc.ai';
    }

    public static function platform_api_origin(): string
    {
        return self::is_test()
            ? 'https://api-test.gogokc.ai'
            : 'https://api.gogokc.ai';
    }

    public static function search_snippet_url(): string
    {
        $container = self::is_test() ? 'search-plugin-snippet-test' : 'search-plugin-snippet';
        return 'https://gogostorage-f9fhfkgge4g8dvgk.z03.azurefd.net/' . $container . '/main.js';
    }

    /**
     * Inline bar/icon widget script URL.
     * Bundled in the plugin until search-inline-widget* CDN containers are published.
     */
    public static function inline_widget_url(): string
    {
        return GOGOGET_PLUGIN_URL . 'assets/inline-widget/main.js';
    }

    public static function inline_widget_style_url(): string
    {
        return GOGOGET_PLUGIN_URL . 'assets/inline-widget/main.css';
    }

    /**
     * Admin header badge. Only the test environment is labelled; merchants on the
     * Directory build see no environment name.
     */
    public static function env_badge(): string
    {
        return self::is_test() ? 'TEST' : '';
    }
}
