<?php
/**
 * SEO Meta Provider Registry
 *
 * Central place that knows about every supported SEO plugin provider and
 * resolves which one (if any) is currently active. Everything else in the
 * "AI SEO Meta" module (settings, meta box button, generator) goes through
 * this registry rather than checking for Yoast (or any other plugin)
 * directly, so adding support for another SEO plugin later only means
 * adding a provider class here.
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @subpackage Includes/SeoMeta
 * @since 1.1.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WTOFE_SEO_Meta_Provider_Registry {

    /** @var WTOFE_SEO_Meta_Provider_Interface[]|null Cached provider instances. */
    private static $providers = null;

    /**
     * Returns every registered provider (regardless of active state), in
     * priority order. Add new providers to this list.
     *
     * @return WTOFE_SEO_Meta_Provider_Interface[]
     */
    public static function get_providers() {
        if ( null !== self::$providers ) {
            return self::$providers;
        }

        require_once WTOFE_AI_PLUGIN_DIR . 'includes/seo-meta/providers/class-seo-meta-provider-yoast.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/seo-meta/providers/class-seo-meta-provider-rank-math.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/seo-meta/providers/class-seo-meta-provider-aioseo.php';

        $providers = array(
            new WTOFE_SEO_Meta_Provider_Yoast(),
            new WTOFE_SEO_Meta_Provider_RankMath(),
            new WTOFE_SEO_Meta_Provider_AIOSEO(),
            // Future providers (SEOPress, etc.) go here.
        );

        /**
         * Filters the list of available SEO meta providers.
         *
         * @param WTOFE_SEO_Meta_Provider_Interface[] $providers
         */
        self::$providers = apply_filters( 'wtofe_seo_meta_providers', $providers );

        return self::$providers;
    }

    /**
     * Returns the first active SEO plugin provider, or null if none of the
     * supported SEO plugins are installed/active.
     *
     * @return WTOFE_SEO_Meta_Provider_Interface|null
     */
    public static function get_active_provider() {
        foreach ( self::get_providers() as $provider ) {
            if ( $provider->is_active() ) {
                return $provider;
            }
        }
        return null;
    }

    /**
     * Whether any supported SEO plugin is currently active.
     *
     * @return bool
     */
    public static function is_any_active() {
        return null !== self::get_active_provider();
    }
}
