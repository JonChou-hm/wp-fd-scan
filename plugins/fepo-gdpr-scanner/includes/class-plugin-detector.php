<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Fepo_Gdpr_Plugin_Detector — Detects active tracker plugins.
 *
 * Compares the list of active WP plugins against a hardcoded set of
 * known tracker-plugin slugs to provide a "probable source" hint in
 * the scan result. No network calls, no file I/O beyond WP option reads.
 *
 * PHP 7.4 compatible.
 */
class Fepo_Gdpr_Plugin_Detector {

    /**
     * Known tracker-plugin slugs mapped to human-readable labels.
     *
     * Keys are the directory slug (dirname of the plugin file relative to
     * wp-content/plugins). Values are display labels for the scan result.
     *
     * @var array<string, string>
     */
    private static $known_tracker_plugins = array(
        // Google Tag Manager
        'duracelltomi-google-tag-manager'    => 'GTM4WP (Google Tag Manager)',
        'tag-manager'                        => 'Google Tag Manager',

        // Google Analytics / Site Kit
        'google-analytics-for-wordpress'     => 'MonsterInsights (Google Analytics)',
        'google-site-kit'                    => 'Google Site Kit',
        'googleanalytics'                    => 'GA Google Analytics',
        'ga-google-analytics'                => 'GA Google Analytics',

        // Google Ads
        'google-listings-and-ads'            => 'Google Listings & Ads (WooCommerce)',

        // Facebook / Meta
        'official-facebook-pixel'            => 'Facebook Pixel (Meta)',
        'facebook-for-woocommerce'           => 'Facebook for WooCommerce',
        'pixelyoursite'                      => 'PixelYourSite',
        'pixelyoursite-pro'                  => 'PixelYourSite Pro',

        // Hotjar
        'hotjar'                             => 'Hotjar',
        'hotjar-heatmaps-session-recordings' => 'Hotjar Heatmaps',

        // Microsoft Clarity
        'microsoft-clarity'                  => 'Microsoft Clarity',
        'clarity'                            => 'Microsoft Clarity',

        // TikTok / Snap
        'tiktok-for-business'                => 'TikTok Pixel',
        'snapchat-for-woocommerce'           => 'Snapchat Pixel',

        // Pinterest
        'pinterest-for-woocommerce'          => 'Pinterest Tag',

        // LinkedIn
        'linkedin-insight-tag'               => 'LinkedIn Insight Tag',

        // HubSpot
        'leadin'                             => 'HubSpot Tracking',
    );

    /**
     * Detect which known tracker plugins are currently active.
     *
     * Guards get_plugins() with a require_once of the WP admin plugin file
     * (which is not loaded on the front-end). Falls back gracefully to the
     * active_plugins option alone if even that fails.
     *
     * @return array List of human-readable labels for active tracker plugins.
     *               Empty array if none found.
     */
    public static function detect_tracker_plugins() {
        $active_slugs = self::get_active_plugin_slugs();
        $detected     = array();

        foreach ( $active_slugs as $slug ) {
            if ( isset( self::$known_tracker_plugins[ $slug ] ) ) {
                $label = self::$known_tracker_plugins[ $slug ];
                // Avoid duplicates (e.g. two keys mapping to the same label).
                if ( ! in_array( $label, $detected, true ) ) {
                    $detected[] = $label;
                }
            }
        }

        return $detected;
    }

    // ── Private helpers ───────────────────────────────────────────────────

    /**
     * Collect directory slugs of all ACTIVE plugins.
     *
     * Uses ONLY active_plugins (and active_sitewide_plugins on Multisite) —
     * NOT get_plugins(), which lists every INSTALLED plugin including deactivated
     * ones. A tracker plugin that is installed but switched off loads nothing, so
     * reporting it as a "probable source" would be a false positive. We only want
     * plugins that actually run. active_plugins is also always available (no
     * wp-admin context / get_plugins() needed).
     *
     * @return string[] Directory slugs, e.g. ['akismet', 'woocommerce', ...].
     */
    private static function get_active_plugin_slugs() {
        // Per-site active plugins: list of 'plugin-dir/plugin-file.php'.
        $active = (array) get_option( 'active_plugins', array() );

        // Multisite: network-activated plugins live in a separate option, stored
        // as an associative array keyed by 'plugin-dir/plugin-file.php'.
        if ( is_multisite() ) {
            $sitewide = get_site_option( 'active_sitewide_plugins', array() );
            if ( is_array( $sitewide ) ) {
                $active = array_merge( $active, array_keys( $sitewide ) );
            }
        }

        $slugs = array();
        foreach ( $active as $plugin_file ) {
            $slug = dirname( $plugin_file );
            if ( '.' !== $slug && ! in_array( $slug, $slugs, true ) ) {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }
}
