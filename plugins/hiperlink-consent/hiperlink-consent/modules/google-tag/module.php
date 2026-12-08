<?php
/**
 * Google tag module: the official GA4 (gtag.js) or Google Tag Manager snippet, preceded by Google Consent Mode v2
 * defaults (all four types denied, wait_for_update) and the visitor's stored choice. Loaded by hiperlink-consent.php
 * only when the module is on; its settings tab is in admin.php.
 */

namespace Hiperlink\Consent\GoogleTag;

defined( 'ABSPATH' ) || exit;

const OPTION = 'hiperlink_consent_google-tag';

/**
 * Basic consent mode by default (Filip, 8. 11. 2026.): nothing from Google loads until the visitor accepts. A saved
 * choice of Advanced stays as it is; only sites without a saved mode get Basic.
 */
function defaults() {
    return array(
        'id'          => '',
        'extra'       => '',
        'mode'        => 'basic',
        'skip_admins' => 1,
    );
}

function settings() {
    $saved = get_option( OPTION, array() );
    $s     = array_merge( defaults(), is_array( $saved ) ? array_intersect_key( $saved, defaults() ) : array() );
    $s['mode'] = 'advanced' === $s['mode'] ? 'advanced' : 'basic';
    return $s;
}

/** A GA4 measurement ID (G-), Google tag ID (GT-), Google Ads ID (AW-) or Tag Manager container ID (GTM-), or ''. */
function clean_id( $id ) {
    $id = strtoupper( trim( (string) $id ) );
    return preg_match( '/^(G|GT|AW|GTM)-[A-Z0-9]{4,20}$/', $id ) ? $id : '';
}

function tag_id() {
    return clean_id( settings()['id'] );
}

function is_gtm( $id ) {
    return 0 === strpos( $id, 'GTM-' );
}

/** At most this many more IDs for the same gtag.js: Google Ads (AW-) or a second GA4 stream, never a container. */
const MAX_EXTRA = 5;

/** Valid, distinct, non-container IDs from a list separated by spaces, commas or new lines. */
function parse_extra( $list ) {
    $ids = array();
    foreach ( preg_split( '/[\s,;]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY ) as $raw ) {
        $id = clean_id( $raw );
        if ( '' !== $id && ! is_gtm( $id ) && ! in_array( $id, $ids, true ) && count( $ids ) < MAX_EXTRA ) {
            $ids[] = $id;
        }
    }
    return $ids;
}

/** The extra IDs printed with the main one (never the main ID itself). */
function extra_ids() {
    return array_values( array_diff( parse_extra( settings()['extra'] ), array( tag_id() ) ) );
}

/** Whether this request gets the tag: an ID is set, it is a front-end page and the visitor is not an excluded admin. */
function active() {
    $s      = settings();
    $active = '' !== tag_id() && ! is_admin() && ! ( $s['skip_admins'] && current_user_can( 'manage_options' ) );
    return (bool) apply_filters( 'hiperlink_consent_print_tag', $active );
}

function needed( $needed ) {
    return $needed || active();
}
add_filter( 'hiperlink_consent_needed', __NAMESPACE__ . '\needed' );

/**
 * Consent defaults, then the stored choice (so a returning visitor's page view is measured as they chose, before the
 * tag loads). Categories the banner does not offer stay denied.
 */
function defaults_script() {
    if ( \Hiperlink\Consent\google_cmp() ) {
        return google_cmp_defaults_script();
    }
    $cats = \Hiperlink\Consent\categories();
    $rev  = (int) \Hiperlink\Consent\banner_settings()['rev'];
    $a    = in_array( 'analytics', $cats, true ) ? "'1'===m[2]" : 'false';
    $k    = in_array( 'marketing', $cats, true ) ? "'1'===m[3]" : 'false';
    return "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}\n"
        . "gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',wait_for_update:500});\n"
        . "gtag('set','ads_data_redaction',true);\n"
        . "(function(m){if(!m||m[1]!=='" . $rev . "')return;var a=" . $a . "?'granted':'denied',k=" . $k . "?'granted':'denied';"
        . "gtag('consent','update',{analytics_storage:a,ad_storage:k,ad_user_data:k,ad_personalization:k});})"
        . "(document.cookie.match(/(?:^|;\\s*)" . \Hiperlink\Consent\name( 'hiperlink_consent' ) . "=(\\d+)\\.([01])([01])/));";
}

/** Countries where Google's consent message asks for consent: the EEA, the United Kingdom and Switzerland. */
function google_cmp_regions() {
    return (array) apply_filters( 'hiperlink_consent_google_cmp_regions', array( 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'IS', 'LI', 'NO', 'GB', 'CH' ) );
}

/**
 * With Google's consent message, the defaults are denied only where that message asks, so nothing is measured there
 * before it loads, and Google's message sends the updates. Only on a page where that message does not load (no ads on
 * it), consent.js sends the visitor's answer stored from an earlier page; elsewhere Google tags keep their own defaults.
 */
function google_cmp_defaults_script() {
    return "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}\n"
        . "gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',wait_for_update:500,region:"
        . wp_json_encode( array_values( array_filter( google_cmp_regions(), static function ( $code ) {
            return is_string( $code ) && preg_match( '/^[A-Z]{2}(-[A-Z0-9]{1,3})?$/', $code );
        } ) ) )
        . "});\ngtag('set','ads_data_redaction',true);";
}

/**
 * The snippets, as high in <head> as WordPress allows. In basic mode the Google parts are type="text/plain" and the
 * banner script runs them once the visitor allows analytics or marketing. The <noscript> part of the Tag Manager
 * snippet is left out: without JavaScript a visitor cannot give consent.
 */
function print_tag() {
    if ( ! active() ) {
        return;
    }
    $id   = tag_id();
    $n    = '\Hiperlink\Consent\name';
    $wait = array();
    if ( 'basic' === settings()['mode'] ) {
        $wait = array(
            'type'                           => 'text/plain',
            $n( 'data-hiperlink-consent' ) => implode( ' ', \Hiperlink\Consent\categories() ),
        );
    }
    wp_print_inline_script_tag( defaults_script(), array( 'id' => $n( 'hiperlink-consent-defaults' ) ) );
    $gtag = extra_ids();
    if ( is_gtm( $id ) ) {
        $gtm = "(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],"
            . "j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;"
            . "f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','" . $id . "');";
        wp_print_inline_script_tag( $gtm, array( 'id' => $n( 'hiperlink-consent-gtm' ) ) + $wait );
        if ( ! $gtag ) {
            return;
        }
    } else {
        array_unshift( $gtag, $id );
    }
    // One gtag.js for every ID, as in Google's own snippet for more destinations: one config line each.
    wp_print_script_tag(
        array(
            'id'    => $n( 'hiperlink-consent-gtag' ),
            'async' => true,
            'src'   => 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $gtag[0] ),
        ) + $wait
    );
    $js = "gtag('js',new Date());";
    foreach ( $gtag as $one ) {
        $js .= "\ngtag('config','" . $one . "');";
    }
    wp_print_inline_script_tag( $js, array( 'id' => $n( 'hiperlink-consent-config' ) ) + $wait );
}
add_action( 'wp_head', __NAMESPACE__ . '\print_tag', 2 );
