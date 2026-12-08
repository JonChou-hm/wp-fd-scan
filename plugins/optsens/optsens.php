<?php
/**
 * Plugin Name: OptSens | Cookie Consent Platform for GDPR & CCPA
 * Plugin URI: https://docs.optsens.com/docs/install/wordpress
 * Description: Single platform to manage cookie consent and privacy compliance across your entire website portfolio. Native support for GDPR, CCPA, ZZPL (Serbia), FADP (Switzerland), IAB TCF 2.3, Google Consent Mode v2 and more.
 * Version: 1.0.2
 * Author: OptSens d.o.o.
 * Author URI: https://optsens.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: optsens
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'OPTSENS_VERSION',       '1.0.2' );
define( 'OPTSENS_PATH',          plugin_dir_path( __FILE__ ) );
define( 'OPTSENS_URL',           plugin_dir_url( __FILE__ ) );
define( 'OPTSENS_OPTION_KEY',    'optsens_site_id' );
define( 'OPTSENS_SETTINGS_GROUP', 'optsens_settings_group' );
define( 'OPTSENS_NONCE_ACTION',  'optsens_validate_nonce' );
define( 'OPTSENS_CDN_BASE',      'https://cdn.optsens.com' );
define( 'OPTSENS_API_BASE',      'https://api.optsens.com' );
define( 'OPTSENS_VALIDATE_TRANSIENT_TTL', 5 * MINUTE_IN_SECONDS );

/**
 * Load admin logic only when in dashboard.
 */
if ( is_admin() ) {
    require_once OPTSENS_PATH . 'admin/optsens-admin.php';
}

/**
 * Inject the OptSens CMP script as the FIRST element in <head>.
 *
 * Why direct echo at the earliest wp_head priority and not wp_enqueue_script:
 * a Consent Management Platform must run BEFORE any tracking script
 * (Google Analytics, Meta Pixel, etc.) so the auto-blocking layer can
 * intercept them. wp_enqueue_script renders scripts in batched <script>
 * blocks at a fixed position inside wp_head output, which is not guaranteed
 * to be first. Direct echo at the earliest priority hook is the only way
 * to keep the CMP script ahead of every other tracker on the page.
 *
 * External-service exemption: the script IS the service. It dynamically
 * loads per-site consent configuration from cdn.optsens.com and cannot run
 * locally. See readme.txt "External services" section.
 */
function optsens_add_cmp_script() {
    $site_id = get_option( OPTSENS_OPTION_KEY );
    if ( empty( $site_id ) ) {
        return;
    }
    $src = OPTSENS_CDN_BASE . '/optsens.min.js/' . rawurlencode( $site_id );
    echo "\n\n" . '<!-- OptSens Consent Manager -->' . "\n\n";
    // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- CMP must load before all trackers; enqueue cannot guarantee first position.
    echo '<script src="' . esc_url( $src ) . '"></script>' . "\n\n";
    echo '<!-- End OptSens Consent Manager -->' . "\n\n";
}
add_action( 'wp_head', 'optsens_add_cmp_script', -9999 );

/**
 * WP Consent API integration (https://wordpress.org/plugins/wp-consent-api/).
 *
 * Active only when the WP Consent API plugin is installed. The OptSens
 * script stays the source of truth; these hooks pass the visitor's choice to
 * the API so plugins that read it (Site Kit and others) follow the banner.
 *
 * Consent type is always "optin" and the API's category cookies are written
 * only after the visitor has made a choice. Until then every category reads
 * as "no consent", so no plugin can grant anything the banner has not, and
 * Google Consent Mode keeps the defaults the OptSens script set (including
 * its opt-out region defaults). A withdrawn choice resets the cookies to
 * "deny", the same state as a first visit.
 *
 * Category mapping (WP Consent API <- OptSens):
 *   functional           <- always allowed (strictly necessary in the API)
 *   preferences          <- functional
 *   statistics           <- analytics
 *   statistics-anonymous <- analytics or performance
 *   marketing            <- advertising
 */
function optsens_wp_consent_api_enabled() {
    return function_exists( 'wp_has_consent' ) && ! empty( get_option( OPTSENS_OPTION_KEY ) );
}

// The plugin itself sets no cookies of its own; declare it compatible.
add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );

// OptSens is the consent manager on this site, so its type wins over earlier filters.
function optsens_wp_consent_type( $type ) {
    return optsens_wp_consent_api_enabled() ? 'optin' : $type;
}
add_filter( 'wp_get_consent_type', 'optsens_wp_consent_type', 20 );

/**
 * Site Kit turns API categories into Google Consent Mode updates. Align its
 * map with the one the OptSens script uses, so both always send the same
 * values: personalization_storage is left to OptSens (performance category).
 */
function optsens_sitekit_consent_category_map( $map ) {
    if ( ! optsens_wp_consent_api_enabled() ) {
        return $map;
    }
    return array(
        'statistics'  => array( 'analytics_storage' ),
        'marketing'   => array( 'ad_storage', 'ad_user_data', 'ad_personalization' ),
        'preferences' => array( 'functionality_storage' ),
        'functional'  => array( 'security_storage' ),
    );
}
add_filter( 'googlesitekit_consent_category_map', 'optsens_sitekit_consent_category_map' );

function optsens_enqueue_wp_consent_bridge() {
    if ( is_admin() || ! optsens_wp_consent_api_enabled() ) {
        return;
    }

    wp_register_script( 'optsens-wp-consent', false, array(), OPTSENS_VERSION, false );
    wp_enqueue_script( 'optsens-wp-consent' );
    wp_add_inline_script( 'optsens-wp-consent', optsens_wp_consent_bridge_js() );
}
add_action( 'wp_enqueue_scripts', 'optsens_enqueue_wp_consent_bridge' );

function optsens_wp_consent_bridge_js() {
    return <<<'JS'
(function () {
    var MAP = {
        preferences: function (c) { return c.functional; },
        statistics: function (c) { return c.analytics; },
        'statistics-anonymous': function (c) { return c.analytics || c.performance; },
        marketing: function (c) { return c.advertising; }
    };
    var wired = false;

    window.wp_consent_type = 'optin';

    function decided(c) {
        return !!c && !c.expired && c.action && c.action !== 'none';
    }

    function hasApiCookies() {
        var prefix = (window.consent_api && window.consent_api.cookie_prefix) || 'wp_consent';
        return document.cookie.indexOf(prefix + '_') !== -1;
    }

    function sync(c) {
        if (!c || typeof window.wp_set_consent !== 'function') { return; }
        var given = decided(c);
        // No choice yet: write nothing. After a withdrawal, reset to "deny".
        if (!given && !hasApiCookies()) { return; }
        window.wp_set_consent('functional', 'allow');
        for (var key in MAP) {
            if (Object.prototype.hasOwnProperty.call(MAP, key)) {
                window.wp_set_consent(key, given && MAP[key](c) ? 'allow' : 'deny');
            }
        }
    }

    function current() {
        return window.OptSens ? window.OptSens.consent : null;
    }

    // Script optimizers can delay the OptSens or WP Consent API scripts, so
    // connect as soon as OptSens exists and catch up once the page is loaded.
    function wire() {
        if (wired || !window.OptSens || typeof window.OptSens.on !== 'function') { return; }
        wired = true;
        window.OptSens.on('ready', function () { sync(current()); });
        window.OptSens.on('consent_update', function (c) { sync(c || current()); });
    }

    function catchUp() {
        wire();
        sync(current());
    }

    wire();
    document.addEventListener('DOMContentLoaded', catchUp);
    window.addEventListener('load', catchUp);
})();
JS;
}
