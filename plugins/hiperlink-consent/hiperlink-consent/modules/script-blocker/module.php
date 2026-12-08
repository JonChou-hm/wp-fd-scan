<?php
/**
 * Script blocker module: scripts of known trackers printed in wp_head, wp_body_open and wp_footer get
 * type="text/plain" and data-hiperlink-consent="<category>", so the browser skips them until the banner script runs
 * them after consent. Their <noscript> pixels are removed. Only the output of those three hooks is changed, through
 * WordPress's own page buffer (6.9 and newer). Loaded by hiperlink-consent.php only when the module is on; its
 * settings tab is in admin.php.
 */

namespace Hiperlink\Consent\ScriptBlocker;

defined( 'ABSPATH' ) || exit;

const OPTION = 'hiperlink_consent_script-blocker';

/** Pieces of a script address or of inline code, and the category that must be allowed first. */
function known() {
    return array(
        // Meta Pixel.
        'connect.facebook.net'     => 'marketing',
        'facebook.com/tr?'         => 'marketing',
        'fbq('                     => 'marketing',
        // TikTok Pixel.
        'analytics.tiktok.com'     => 'marketing',
        'ttq.track('               => 'marketing',
        'ttq.page('                => 'marketing',
        // LinkedIn Insight Tag.
        'snap.licdn.com'           => 'marketing',
        'px.ads.linkedin.com'      => 'marketing',
        '_linkedin_partner_id'     => 'marketing',
        // Pinterest Tag.
        's.pinimg.com/ct/'         => 'marketing',
        'ct.pinterest.com'         => 'marketing',
        'pintrk('                  => 'marketing',
        // Microsoft Advertising (UET).
        'bat.bing.com'             => 'marketing',
        // X (Twitter) Pixel.
        'static.ads-twitter.com'   => 'marketing',
        'analytics.twitter.com'    => 'marketing',
        'twq('                     => 'marketing',
        // Snap Pixel.
        'sc-static.net/scevent'    => 'marketing',
        'tr.snapchat.com'          => 'marketing',
        'snaptr('                  => 'marketing',
        // Reddit Pixel.
        'redditstatic.com/ads'     => 'marketing',
        // Hotjar, Microsoft Clarity, Yandex Metrica.
        'static.hotjar.com'        => 'analytics',
        'script.hotjar.com'        => 'analytics',
        'clarity.ms'               => 'analytics',
        'mc.yandex.ru'             => 'analytics',
        'mc.yandex.com'            => 'analytics',
    );
}

function settings() {
    $saved = get_option( OPTION, array() );
    return array( 'extra' => is_array( $saved ) && isset( $saved['extra'] ) && is_array( $saved['extra'] ) ? $saved['extra'] : array() );
}

/** Known pieces plus the owner's own, filterable: piece => category. */
function patterns() {
    $patterns = known();
    foreach ( settings()['extra'] as $piece => $cat ) {
        $patterns[ (string) $piece ] = 'analytics' === $cat ? 'analytics' : 'marketing';
    }
    return (array) apply_filters( 'hiperlink_consent_blocked_scripts', $patterns );
}

/** Category of a script, from its address (or its code when it has none), or '' when it is not a tracker. */
function category_for( $src, $code ) {
    $haystack = '' !== $src ? $src : $code;
    // Google's consent message is never held, and with it AdSense is not either: AdSense reads the TCF answers itself.
    if ( preg_match( '#fundingchoicesmessages\.google\.com|signalGooglefcPresent#i', $haystack ) || ( \Hiperlink\Consent\google_cmp() && preg_match( '#googlesyndication\.com|adsbygoogle#i', $haystack ) ) ) {
        return '';
    }
    foreach ( patterns() as $piece => $cat ) {
        if ( '' !== (string) $piece && false !== stripos( $haystack, (string) $piece ) ) {
            return $cat;
        }
    }
    return '';
}

/** An attribute's value, read left to right as a browser reads it (text such as title="src=x" is never taken for it). */
function attribute( $attrs, $name ) {
    return html_entity_decode( (string) \Hiperlink\Consent\tag_attribute( $attrs, $name ), ENT_QUOTES );
}

/**
 * Marks tracker scripts in a piece of HTML and drops their <noscript> pixels. The patterns read a script's code in runs
 * without backtracking, so megabytes of inline JSON are fine; if PCRE still gives up (pcre.backtrack_limit), the HTML
 * is passed on as it was rather than lost.
 */
function filter_html( $html ) {
    if ( false === stripos( $html, '<script' ) && false === stripos( $html, '<noscript' ) ) {
        return $html;
    }
    $original = $html;
    $marker   = \Hiperlink\Consent\name( 'data-hiperlink-consent' );
    $own      = array_map( '\Hiperlink\Consent\name', array( 'hiperlink-consent-defaults', 'hiperlink-consent-config', 'hiperlink-consent-gtag', 'hiperlink-consent-gtm' ) );
    $own[]    = \Hiperlink\Consent\name( 'hiperlink-consent-handle' ) . '-js';
    $html     = preg_replace_callback(
        '#<script\b([^>]*+)>((?:[^<]++|<(?!/script\s*>))*+)</script\s*>#i',
        static function ( $m ) use ( $marker, $own ) {
            $attrs = $m[1];
            if ( null !== \Hiperlink\Consent\tag_attribute( $attrs, $marker ) || in_array( attribute( $attrs, 'id' ), $own, true ) || 0 === strpos( attribute( $attrs, 'id' ), 'hiperlink-consent' ) ) {
                return $m[0];
            }
            $type = strtolower( trim( attribute( $attrs, 'type' ) ) );
            if ( '' !== $type && ! in_array( $type, array( 'text/javascript', 'application/javascript', 'module' ), true ) ) {
                return $m[0];
            }
            $cat = category_for( attribute( $attrs, 'src' ), $m[2] );
            if ( '' === $cat ) {
                return $m[0];
            }
            $attrs = preg_replace( '/\stype\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $attrs );
            return '<script type="text/plain" ' . $marker . '="' . esc_attr( $cat ) . '"' . ( 'module' === $type ? ' ' . \Hiperlink\Consent\name( 'data-hiperlink-type' ) . '="module"' : '' ) . $attrs . '>' . $m[2] . '</script>';
        },
        $html
    );
    if ( null === $html ) {
        return $original;
    }
    $marked = $html;
    $html   = preg_replace_callback(
        '#<noscript\b[^>]*+>((?:[^<]++|<(?!/noscript\s*>))*+)</noscript\s*>#i',
        static function ( $m ) {
            return preg_match( '#<(img|iframe)\b#i', $m[1] ) && '' !== category_for( '', $m[1] ) ? '' : $m[0];
        },
        $html
    );
    return null === $html ? $marked : $html;
}

/*
 * Only the output of the three hooks is changed, and the plugin opens no output buffer of its own. WordPress 6.9 and
 * newer pass the finished page through the wp_template_enhancement_output_buffer filter (core opens and closes that
 * buffer). When it has started, each hook's output is framed by a comment with a random mark, the filter changes only
 * what lies between the marks and removes them. Older WordPress has no such filter: the module then changes nothing,
 * and its tab says so.
 */

/** Whether this WordPress has the template enhancement output buffer (6.9 and newer). */
function supported() {
    return function_exists( 'wp_start_template_enhancement_output_buffer' );
}

/** Core's page buffer has started: a new random mark for this request. */
function started() {
    $GLOBALS['hiperlink_consent_mark'] = bin2hex( random_bytes( 8 ) );
}

function mark( $close = false ) {
    return empty( $GLOBALS['hiperlink_consent_mark'] ) ? '' : '<!--' . ( $close ? '/' : '' ) . $GLOBALS['hiperlink_consent_mark'] . '-->';
}

function open_mark() {
    if ( ! empty( $GLOBALS['hiperlink_consent_mark'] ) ) {
        echo '<!--' . esc_html( $GLOBALS['hiperlink_consent_mark'] ) . '-->';
    }
}

function close_mark() {
    if ( ! empty( $GLOBALS['hiperlink_consent_mark'] ) ) {
        echo '<!--/' . esc_html( $GLOBALS['hiperlink_consent_mark'] ) . '-->';
    }
}

/** The filter on the finished page: tracker scripts marked in the hooks' output only, the marks removed. */
function filter_page( $html ) {
    $html  = (string) $html;
    $open  = mark();
    $close = mark( true );
    if ( '' === $open || false === strpos( $html, $open ) ) {
        return $html;
    }
    $out = '';
    $pos = 0;
    while ( false !== ( $start = strpos( $html, $open, $pos ) ) ) {
        $end = strpos( $html, $close, $start );
        if ( false === $end ) {
            break;
        }
        $from = $start + strlen( $open );
        $out .= substr( $html, $pos, $start - $pos ) . filter_html( substr( $html, $from, $end - $from ) );
        $pos  = $end + strlen( $close );
    }
    return str_replace( array( $open, $close ), '', $out . substr( $html, $pos ) );
}

if ( ! is_admin() ) {
    add_action( 'wp_template_enhancement_output_buffer_started', __NAMESPACE__ . '\started' );
    add_filter( 'wp_template_enhancement_output_buffer', __NAMESPACE__ . '\filter_page', PHP_INT_MIN );
    foreach ( array( 'wp_head', 'wp_body_open', 'wp_footer' ) as $hiperlink_consent_hook ) {
        add_action( $hiperlink_consent_hook, __NAMESPACE__ . '\open_mark', PHP_INT_MIN );
        add_action( $hiperlink_consent_hook, __NAMESPACE__ . '\close_mark', PHP_INT_MAX );
    }
    unset( $hiperlink_consent_hook );
}

add_filter( 'hiperlink_consent_needed', '__return_true' );
