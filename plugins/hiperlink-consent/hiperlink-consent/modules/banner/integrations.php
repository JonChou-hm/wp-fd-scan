<?php
/**
 * Banner module: other plugins that must follow the visitor's choice. Loaded by module.php; every hook checks that the
 * banner is shown on the page, so nothing changes while the plugin is not set up.
 *
 * WooCommerce order attribution: sourcebuster.js sets sbjs_* cookies with the visitor's source (referrer, UTM campaign)
 * so orders can be credited to marketing channels. It waits for marketing consent, the category WooCommerce itself
 * uses in its WP Consent API integration. Its scripts are held like any other waiting script and run once marketing
 * is allowed. WooCommerce's own switch (wc_order_attribution_allow_tracking) cannot be used alone: it is decided when
 * the page is built, so a cached page would carry one visitor's answer to the next, and turning it off makes
 * WooCommerce delete the cookies on every page, which loses where a consenting visitor first came from.
 *
 * WP Consent API: when the plugin is active, the banner is the consent tool for it (opt-in), and consent.js sets its
 * categories from the visitor's choice, so plugins that follow the API respect it.
 */

namespace Hiperlink\Consent\Banner;

defined( 'ABSPATH' ) || exit;

/** Script handles of WooCommerce order attribution, in the order they run. */
function woocommerce_handles() {
    return array( 'sourcebuster-js', 'wc-order-attribution', 'wp-consent-api-integration' );
}

/** The WooCommerce scripts get type="text/plain" and wait for marketing; their inline settings run as usual. */
function hold_woocommerce( $tag, $handle ) {
    if ( ! in_array( $handle, woocommerce_handles(), true ) || ! needed() ) {
        return $tag;
    }
    return (string) preg_replace_callback(
        '#<script\b([^>]*\bid=(["\'])' . preg_quote( $handle, '#' ) . '-js\2[^>]*)>#',
        static function ( $m ) {
            return '<script type="text/plain" ' . \Hiperlink\Consent\name( 'data-hiperlink-consent' ) . '="marketing"' . preg_replace( '/\stype\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $m[1] ) . '>';
        },
        $tag,
        1
    );
}
add_filter( 'script_loader_tag', __NAMESPACE__ . '\hold_woocommerce', 10, 2 );

/** The held scripts run only after consent, so once they run, tracking is allowed (the same answer on every cached page). */
function allow_woocommerce_tracking( $allow ) {
    return needed() ? true : $allow;
}
add_filter( 'wc_order_attribution_allow_tracking', __NAMESPACE__ . '\allow_woocommerce_tracking', 99 );

/** WP Consent API: opt-in consent, this plugin registered as following it, and its cookies kept as long as ours. */
function wp_consent_api_type( $type ) {
    return needed() ? 'optin' : $type;
}
add_filter( 'wp_get_consent_type', __NAMESPACE__ . '\wp_consent_api_type' );

function wp_consent_api_days( $days ) {
    return needed() ? \Hiperlink\Consent\banner_settings()['days'] : $days;
}
add_filter( 'wp_consent_api_cookie_expiration', __NAMESPACE__ . '\wp_consent_api_days' );

add_filter( 'wp_consent_api_registered_' . plugin_basename( dirname( __DIR__, 2 ) . '/hiperlink-consent.php' ), '__return_true' );
