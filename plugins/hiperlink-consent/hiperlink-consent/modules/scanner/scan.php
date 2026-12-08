<?php
/**
 * Scanner module: the scan itself. A few pages of this site are loaded as a visitor without cookies (requests to the
 * site itself, never to anyone else), and their HTML and Set-Cookie headers are read for scripts, iframes, pixels,
 * fonts and cookies of other services. Each finding gets a suggested category and what happens before consent.
 * Loaded by admin.php and by the weekly job, never with a page view.
 */

namespace Hiperlink\Consent\Scanner;

defined( 'ABSPATH' ) || exit;

const SCAN_OPTION = 'hiperlink_consent_scan';
const MAX_ITEMS   = 60;

/*
 * Known services: key => array( name, category, address test, pieces of code, cookie name prefixes, who can hold it ).
 * Categories: necessary (no consent needed), analytics, marketing, none (a request to another server without cookies:
 * no consent category, but the visitor's IP address reaches that server). Who can hold it: google-tag (this plugin's
 * Google tag module with Consent Mode), blocker (the Script blocker knows it), embeds (Embeds behind consent),
 * google-message (Google's consent message), or '' (the Script blocker after its address is added).
 */
function services() {
    return array(
        'google-analytics' => array( 'Google Analytics', 'analytics', '#(^|\.)(google-analytics\.com|analytics\.google\.com)$|^www\.googletagmanager\.com/gtag/js\?id=G-#', array( "gtag('config','G-", 'google-analytics.com/analytics.js' ), array( '_ga', '_gid', '_gat' ), 'google-tag' ),
        'google-ads'       => array( 'Google Ads', 'marketing', '#(^|\.)(googleadservices\.com|doubleclick\.net)$|^www\.googletagmanager\.com/gtag/js\?id=AW-#', array( "gtag('config','AW-" ), array( '_gcl' ), 'google-tag' ),
        'google-tag'       => array( 'Google tag', 'analytics', '#^www\.googletagmanager\.com/gtag/js#', array(), array(), 'google-tag' ),
        'tag-manager'      => array( 'Google Tag Manager', 'analytics', '#^www\.googletagmanager\.com/gtm\.js#', array( 'googletagmanager.com/gtm.js' ), array(), 'google-tag' ),
        'adsense'          => array( 'Google AdSense', 'marketing', '#(^|\.)(googlesyndication\.com|adtrafficquality\.google)$#', array( 'adsbygoogle' ), array( '__gads', '__gpi', '__eoi' ), 'google-message' ),
        'google-message'   => array( "Google's consent message", 'necessary', '#^fundingchoicesmessages\.google\.com$#', array( 'signalGooglefcPresent' ), array( 'FCCDCF', 'FCNEC' ), '' ),
        'meta-pixel'       => array( 'Meta Pixel', 'marketing', '#^connect\.facebook\.net$|(^|\.)facebook\.com/tr#', array( 'fbq(' ), array( '_fbp', '_fbc' ), 'blocker' ),
        'tiktok'           => array( 'TikTok Pixel', 'marketing', '#^analytics\.tiktok\.com$#', array( 'ttq.page(', 'ttq.track(' ), array( '_ttp' ), 'blocker' ),
        'linkedin'         => array( 'LinkedIn Insight Tag', 'marketing', '#^(snap\.licdn\.com|px\.ads\.linkedin\.com)$#', array( '_linkedin_partner_id' ), array( 'li_', 'lidc', 'bcookie' ), 'blocker' ),
        'pinterest'        => array( 'Pinterest Tag', 'marketing', '#^ct\.pinterest\.com$|^s\.pinimg\.com/ct/#', array( 'pintrk(' ), array( '_pin' ), 'blocker' ),
        'bing'             => array( 'Microsoft Advertising (UET)', 'marketing', '#^bat\.bing\.com$#', array( 'uetq' ), array( '_uet' ), 'blocker' ),
        'x-pixel'          => array( 'X (Twitter) Pixel', 'marketing', '#^(static\.ads-twitter\.com|analytics\.twitter\.com)$#', array( 'twq(' ), array(), 'blocker' ),
        'snap'             => array( 'Snap Pixel', 'marketing', '#^(sc-static\.net|tr\.snapchat\.com)$#', array( 'snaptr(' ), array( '_scid' ), 'blocker' ),
        'reddit'           => array( 'Reddit Pixel', 'marketing', '#^www\.redditstatic\.com/ads#', array(), array( '_rdt' ), 'blocker' ),
        'hotjar'           => array( 'Hotjar', 'analytics', '#^(static|script)\.hotjar\.com$#', array( '_hjSettings' ), array( '_hj' ), 'blocker' ),
        'clarity'          => array( 'Microsoft Clarity', 'analytics', '#(^|\.)clarity\.ms$#', array( 'clarity.ms/tag' ), array( '_clck', '_clsk' ), 'blocker' ),
        'yandex'           => array( 'Yandex Metrica', 'analytics', '#^mc\.yandex\.(ru|com)$#', array(), array( '_ym' ), 'blocker' ),
        'matomo-cloud'     => array( 'Matomo Cloud', 'analytics', '#(^|\.)matomo\.cloud$#', array(), array( '_pk_' ), '' ),
        'jetpack-stats'    => array( 'Jetpack Stats', 'analytics', '#^(stats\.wp\.com|pixel\.wp\.com)$#', array(), array(), '' ),
        'crazy-egg'        => array( 'Crazy Egg', 'analytics', '#^script\.crazyegg\.com$#', array(), array( '_ce.' ), '' ),
        'mouseflow'        => array( 'Mouseflow', 'analytics', '#^cdn\.mouseflow\.com$#', array(), array( 'mf_' ), '' ),
        'plausible'        => array( 'Plausible', 'none', '#^plausible\.io$#', array(), array(), '' ),
        'fathom'           => array( 'Fathom', 'none', '#^cdn\.usefathom\.com$#', array(), array(), '' ),
        'hubspot'          => array( 'HubSpot', 'marketing', '#^(js\.hs-scripts\.com|js\.hs-analytics\.net|js\.hsforms\.net|js\.hs-banner\.com)$#', array(), array( '__hs', 'hubspotutk' ), '' ),
        'mailchimp'        => array( 'Mailchimp', 'marketing', '#^chimpstatic\.com$#', array(), array(), '' ),
        'tawk'             => array( 'Tawk.to chat', 'marketing', '#^embed\.tawk\.to$#', array(), array( 'TawkConnectionTime', '__tawkuuid' ), '' ),
        'tidio'            => array( 'Tidio chat', 'marketing', '#^code\.tidio\.co$#', array(), array(), '' ),
        'crisp'            => array( 'Crisp chat', 'marketing', '#^client\.crisp\.chat$#', array(), array( 'crisp-client' ), '' ),
        'intercom'         => array( 'Intercom', 'marketing', '#^widget\.intercom\.io$#', array(), array( 'intercom-' ), '' ),
        'youtube'          => array( 'YouTube', 'marketing', '#(^|\.)(youtube\.com|youtube-nocookie\.com)$#', array(), array( 'YSC', 'VISITOR_INFO1_LIVE' ), 'embeds' ),
        'vimeo'            => array( 'Vimeo', 'marketing', '#^player\.vimeo\.com$#', array(), array( 'vuid' ), 'embeds' ),
        'google-maps'      => array( 'Google Maps', 'marketing', '#^(maps\.google\.[a-z.]+|www\.google\.[a-z.]+/maps|maps\.googleapis\.com)#', array(), array(), 'embeds' ),
        'spotify'          => array( 'Spotify', 'marketing', '#^open\.spotify\.com$#', array(), array(), 'embeds' ),
        'soundcloud'       => array( 'SoundCloud', 'marketing', '#^w\.soundcloud\.com$#', array(), array(), 'embeds' ),
        'google-fonts'     => array( 'Google Fonts', 'none', '#^fonts\.(googleapis|gstatic)\.com$#', array(), array(), '' ),
        'recaptcha'        => array( 'Google reCAPTCHA', 'necessary', '#^(www\.google\.com/recaptcha|www\.gstatic\.com/recaptcha|www\.recaptcha\.net)#', array(), array( '_GRECAPTCHA' ), '' ),
        'turnstile'        => array( 'Cloudflare Turnstile', 'necessary', '#^challenges\.cloudflare\.com$#', array(), array(), '' ),
        'stripe'           => array( 'Stripe', 'necessary', '#^(js\.stripe\.com|m\.stripe\.network)$#', array(), array( '__stripe' ), '' ),
        'paypal'           => array( 'PayPal', 'necessary', '#^(www\.paypal\.com/sdk|www\.paypalobjects\.com)#', array(), array(), '' ),
        // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- a pattern that recognises these hosts in a scanned page; nothing is loaded from them.
        'cdn'              => array( 'Public code library (CDN)', 'none', '#^(cdnjs\.cloudflare\.com|cdn\.jsdelivr\.net|unpkg\.com|ajax\.googleapis\.com|code\.jquery\.com|stackpath\.bootstrapcdn\.com|use\.fontawesome\.com|kit\.fontawesome\.com)$#', array(), array(), '' ),
        'gravatar'         => array( 'Gravatar', 'none', '#^(secure\.|[0-9]\.)?gravatar\.com$#', array(), array(), '' ),
        'wordpress-org'    => array( 'WordPress.org (emoji)', 'none', '#^s\.w\.org$#', array(), array(), '' ),
        'woo-attribution'  => array( 'WooCommerce order attribution', 'marketing', '#^$#', array( '#id=sourcebuster-js-js#', '#id=wc-order-attribution-js#' ), array( 'sbjs_' ), 'banner' ),
    );
}

/** Cookies a site needs to work, which need no consent: name prefix => what they are. */
function necessary_cookies() {
    return array(
        'wordpress_'               => 'WordPress',
        'wp-settings'              => 'WordPress',
        'wp_lang'                  => 'WordPress',
        'comment_author'           => 'WordPress',
        'wp-postpass'              => 'WordPress',
        'wp_woocommerce_session_'  => 'WooCommerce',
        'woocommerce_'             => 'WooCommerce',
        'wc_'                      => 'WooCommerce',
        'PHPSESSID'                => 'PHP',
        '__cf_bm'                  => 'Cloudflare',
        'cf_clearance'             => 'Cloudflare',
        '_cfuvid'                  => 'Cloudflare',
        'pll_language'             => 'Polylang',
        'wp-wpml_current_language' => 'WPML',
        '_icl_'                    => 'WPML',
        'hiperlink_consent'        => 'Hiperlink Consent',
    );
}

/** The service and category of a cookie name: array( service name, category ), unknown when nothing fits. */
function cookie_category( $name ) {
    $name = (string) $name;
    foreach ( array( \Hiperlink\Consent\name( 'hiperlink_consent' ), \Hiperlink\Consent\name( 'hiperlink_consent_id' ) ) as $own ) {
        if ( $own === $name ) {
            return array( 'Hiperlink Consent', 'necessary' );
        }
    }
    foreach ( necessary_cookies() as $prefix => $what ) {
        if ( 0 === strpos( $name, $prefix ) ) {
            return array( $what, 'necessary' );
        }
    }
    foreach ( services() as $s ) {
        foreach ( $s[4] as $prefix ) {
            if ( 0 === strpos( $name, $prefix ) ) {
                return array( $s[0], $s[1] );
            }
        }
    }
    return array( '', 'unknown' );
}

/** Cookie prefixes for the browser check on the Scanner tab: prefix => array( service, category ), longest first. */
function cookie_table() {
    $table = array();
    foreach ( necessary_cookies() as $prefix => $what ) {
        $table[ $prefix ] = array( $what, 'necessary' );
    }
    foreach ( services() as $s ) {
        foreach ( $s[4] as $prefix ) {
            $table[ $prefix ] = array( $s[0], $s[1] );
        }
    }
    foreach ( array( \Hiperlink\Consent\name( 'hiperlink_consent' ), \Hiperlink\Consent\name( 'hiperlink_consent_id' ) ) as $own ) {
        $table[ $own ] = array( 'Hiperlink Consent', 'necessary' );
    }
    uksort( $table, static function ( $a, $b ) {
        return strlen( $b ) <=> strlen( $a );
    } );
    return $table;
}

/** Host plus path of an address ("www.googletagmanager.com/gtag/js?id=G-1"), lower case host; '' for this site's own or a relative one. */
function address( $url, $own_host ) {
    $url = html_entity_decode( trim( (string) $url ), ENT_QUOTES );
    if ( 0 === strpos( $url, '//' ) ) {
        $url = 'https:' . $url;
    }
    $parts = wp_parse_url( $url );
    if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
        return '';
    }
    $host = strtolower( $parts['host'] );
    if ( $host === $own_host || ( 'www.' . $host ) === $own_host || $host === ( 'www.' . $own_host ) ) {
        return '';
    }
    return $host . ( $parts['path'] ?? '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
}

/** The known service an address or piece of code belongs to, or ''. */
function service_for( $addr, $code ) {
    $host = strtok( $addr, '/?' );
    foreach ( services() as $key => $s ) {
        if ( '' !== $addr && ( preg_match( $s[2], (string) $host ) || preg_match( $s[2], $addr ) ) ) {
            return $key;
        }
    }
    if ( '' === $code ) {
        return '';
    }
    // Pieces are compared without spaces and with single quotes, so gtag( "config", "G-…" ) is found as well.
    $flat = str_replace( '"', "'", (string) preg_replace( '/\s+/', '', $code ) );
    foreach ( services() as $key => $s ) {
        foreach ( $s[3] as $piece ) {
            if ( false !== stripos( $flat, $piece ) ) {
                return $key;
            }
        }
    }
    // An inline snippet that adds a script from another server names that server's address.
    if ( preg_match_all( '#(?:https?:)?//([a-z0-9.-]+\.[a-z]{2,})(/[^\s"\'<>]*)?#i', $code, $m, PREG_SET_ORDER ) ) {
        foreach ( $m as $found ) {
            $key = service_for( strtolower( $found[1] ) . ( $found[2] ?? '' ), '' );
            if ( '' !== $key ) {
                return $key;
            }
        }
    }
    return '';
}

/** The first address in a piece of code that belongs to the service $key, or ''. */
function inline_address( $code, $key, $own_host ) {
    if ( preg_match_all( '#(?:https?:)?//[a-z0-9.-]+\.[a-z]{2,}[^\s"\'<>]*#i', (string) $code, $m ) ) {
        foreach ( $m[0] as $url ) {
            $addr = address( $url, $own_host );
            if ( '' !== $addr && service_for( $addr, '' ) === $key ) {
                return $addr;
            }
        }
    }
    return '';
}

function attr( $attrs, $name ) {
    return html_entity_decode( (string) \Hiperlink\Consent\tag_attribute( $attrs, $name ), ENT_QUOTES );
}

function has_attr( $attrs, $name ) {
    return null !== \Hiperlink\Consent\tag_attribute( $attrs, $name );
}

/*
 * What happens before consent, from the most to the least worrying: loads (it loads for every visitor), no-js (a pixel
 * for visitors without JavaScript), google-message (Google's consent message decides), consent-mode (the Google tag
 * loads, but Consent Mode keeps its cookies off until consent), held (it waits for consent).
 */
function statuses() {
    return array( 'loads', 'no-js', 'google-message', 'consent-mode', 'held' );
}

/** The storage types a Google tag of each service needs denied before it loads to count as kept off by Consent Mode. */
function consent_mode_needs() {
    return array(
        'google-analytics' => array( 'analytics_storage' ),
        'google-ads'       => array( 'ad_storage' ),
        'google-tag'       => array( 'analytics_storage', 'ad_storage' ),
        'tag-manager'      => array( 'analytics_storage', 'ad_storage' ),
    );
}

/**
 * Applies the gtag('consent','default',{...}) calls in a piece of code to $state, in order. $state holds the value of
 * each storage type for everyone ('all') and for a default limited to regions ('eu'), which counts only when its
 * regions name every EU country (a smaller list leaves visitors elsewhere in the EU with Google's own default, granted).
 * Types a default does not name keep their earlier value; with none at all Google treats them as granted.
 */
function apply_consent_defaults( $code, $state ) {
    if ( '' === $code || ! preg_match_all( '#gtag\(\s*[\'"]consent[\'"]\s*,\s*[\'"]default[\'"]\s*,\s*\{([^{}]*)\}#', $code, $calls ) ) {
        return $state;
    }
    $eu = array( 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE' );
    foreach ( $calls[1] as $args ) {
        $scope = 'all';
        if ( preg_match( '#[\'"]?region[\'"]?\s*:\s*\[([^\]]*)\]#', $args, $region ) ) {
            preg_match_all( '#[\'"]([A-Za-z]{2})[\'"]#', $region[1], $codes );
            if ( array_diff( $eu, array_map( 'strtoupper', $codes[1] ) ) ) {
                continue;
            }
            $scope = 'eu';
        }
        foreach ( array( 'analytics_storage', 'ad_storage' ) as $type ) {
            if ( preg_match( '#[\'"]?' . $type . '[\'"]?\s*:\s*[\'"](denied|granted)[\'"]#', $args, $value ) ) {
                $state[ $scope ][ $type ] = $value[1];
            }
        }
    }
    return $state;
}

/** Whether the defaults applied so far deny every storage type in $types for visitors in the EU. */
function consent_mode_denies( $state, $types ) {
    foreach ( $types as $type ) {
        $value = isset( $state['eu'][ $type ] ) ? $state['eu'][ $type ] : ( isset( $state['all'][ $type ] ) ? $state['all'][ $type ] : 'granted' );
        if ( 'denied' !== $value ) {
            return false;
        }
    }
    return true;
}

/**
 * Everything of other services in one page: a list of array( key, addr, kind, status ). key is a service key, or
 * "host:<host>" for an address of another server the scanner does not know. kind: script, iframe, image, style, link.
 */
function parse_page( $html, $own_host ) {
    $found  = array();
    $marker = array_unique( array( 'data-hiperlink-consent', \Hiperlink\Consent\name( 'data-hiperlink-consent' ) ) );
    $add    = static function ( $addr, $code, $kind, $status ) use ( &$found ) {
        $key = service_for( $addr, $code );
        if ( '' === $key && '' !== $addr ) {
            $key = 'host:' . strtok( $addr, '/?' );
        }
        if ( '' !== $key ) {
            $found[] = array( $key, $addr, $kind, $status );
        }
    };
    $html = (string) $html;
    // Embeds behind consent keep their iframe in a <template> until consent.
    $html = (string) preg_replace_callback(
        '#<template\b[^>]*+>((?:[^<]++|<(?!/template\s*>))*+)</template\s*>#i',
        static function ( $m ) use ( $add, $own_host ) {
            if ( preg_match_all( '#<iframe\b([^>]*)>#i', $m[1], $frames ) ) {
                foreach ( $frames[1] as $attrs ) {
                    $add( address( attr( $attrs, 'src' ), $own_host ), '', 'iframe', 'held' );
                }
            }
            return '';
        },
        $html
    );
    // Google's Consent Mode defaults, from this plugin or another one, count only from where they are in the page on.
    $consent = array(
        'all' => array(),
        'eu'  => array(),
    );
    $needs   = consent_mode_needs();
    if ( preg_match_all( '#<script\b([^>]*+)>((?:[^<]++|<(?!/script\s*>))*+)</script\s*>#i', $html, $scripts, PREG_SET_ORDER ) ) {
        foreach ( $scripts as $s ) {
            $attrs = $s[1];
            $type  = strtolower( trim( attr( $attrs, 'type' ) ) );
            $held  = false;
            foreach ( $marker as $m ) {
                $held = $held || has_attr( $attrs, $m );
            }
            // Only a script the browser skips waits: the banner script runs those with type="text/plain" once allowed.
            $held = $held && 'text/plain' === $type;
            if ( ! $held && '' !== $type && ! in_array( $type, array( 'text/javascript', 'application/javascript', 'module' ), true ) ) {
                continue;
            }
            $addr = address( attr( $attrs, 'src' ), $own_host );
            // The id is marked so a piece can name a whole script handle ("#id=sourcebuster-js-js#").
            $code = '#id=' . attr( $attrs, 'id' ) . '# ' . substr( $s[2], 0, 20000 );
            $key  = service_for( $addr, $code );
            // In an inline script, defaults before its first Google command count for it, the rest from the next script on.
            $before = $held ? '' : $s[2];
            $after  = '';
            if ( preg_match( '#gtag\(\s*[\'"](?:config|event|js)[\'"]#', $before, $first, PREG_OFFSET_CAPTURE ) ) {
                $after  = substr( $before, $first[0][1] );
                $before = substr( $before, 0, $first[0][1] );
            }
            $consent = apply_consent_defaults( $before, $consent );
            $denies  = isset( $needs[ $key ] ) && consent_mode_denies( $consent, $needs[ $key ] );
            $consent = apply_consent_defaults( $after, $consent );
            if ( '' === $addr && '' === $key ) {
                continue;
            }
            $status = $held ? 'held' : 'loads';
            if ( ! $held && $denies ) {
                $status = 'consent-mode';
            }
            if ( ! $held && in_array( $key, array( 'adsense', 'google-message' ), true ) && \Hiperlink\Consent\google_cmp() ) {
                $status = 'google-message';
            }
            if ( '' === $addr && '' !== $key ) {
                // An inline snippet of a known service: the address it loads from, when it names one, for the list.
                $addr = inline_address( $s[2], $key, $own_host );
            }
            $add( $addr, '' === $addr ? $code : '', 'script', $status );
        }
    }
    $html = (string) preg_replace( '#<script\b[^>]*+>(?:[^<]++|<(?!/script\s*>))*+</script\s*>#i', '', $html );
    // Pixels for visitors without JavaScript.
    if ( preg_match_all( '#<noscript\b[^>]*+>((?:[^<]++|<(?!/noscript\s*>))*+)</noscript\s*>#i', $html, $nos ) ) {
        foreach ( $nos[1] as $inner ) {
            if ( preg_match_all( '#<(img|iframe)\b([^>]*)>#i', $inner, $tags, PREG_SET_ORDER ) ) {
                foreach ( $tags as $tag ) {
                    $add( address( attr( $tag[2], 'src' ), $own_host ), '', 'img' === strtolower( $tag[1] ) ? 'image' : 'iframe', 'no-js' );
                }
            }
        }
    }
    $html = (string) preg_replace( '#<noscript\b[^>]*+>(?:[^<]++|<(?!/noscript\s*>))*+</noscript\s*>#i', '', $html );
    foreach ( array( 'iframe' => 'src', 'img' => 'src', 'link' => 'href' ) as $tag => $src ) {
        if ( preg_match_all( '#<' . $tag . '\b([^>]*)>#i', $html, $tags ) ) {
            foreach ( $tags[1] as $attrs ) {
                $kind = $tag;
                if ( 'link' === $tag ) {
                    $rel = strtolower( attr( $attrs, 'rel' ) );
                    if ( ! preg_match( '/\b(stylesheet|preload|modulepreload|preconnect|dns-prefetch)\b/', $rel ) ) {
                        continue;
                    }
                    $kind = false !== strpos( $rel, 'stylesheet' ) ? 'style' : 'link';
                }
                $addr = address( attr( $attrs, $src ), $own_host );
                if ( '' === $addr ) {
                    continue;
                }
                // Images and hints of unknown servers (a CDN of the site's own images) are left out; known ones count.
                if ( in_array( $kind, array( 'img', 'link' ), true ) && '' === service_for( $addr, '' ) ) {
                    continue;
                }
                $add( $addr, '', 'img' === $kind ? 'image' : $kind, 'loads' );
            }
        }
    }
    return $found;
}

/** Up to four pages: the home page, the newest post, the privacy policy and the shop (filter hiperlink_consent_scan_urls). */
function scan_urls() {
    $urls  = array( home_url( '/' ) );
    $posts = get_posts( array( 'numberposts' => 1, 'post_type' => 'post', 'post_status' => 'publish', 'fields' => 'ids' ) );
    if ( $posts ) {
        $urls[] = get_permalink( $posts[0] );
    }
    $urls[] = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
    $urls[] = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';
    $urls   = (array) apply_filters( 'hiperlink_consent_scan_urls', array_values( array_unique( array_filter( array_map( 'strval', $urls ) ) ) ) );
    return array_slice( array_values( array_filter( $urls, static function ( $u ) {
        return is_string( $u ) && 0 === strpos( $u, home_url() );
    } ) ), 0, 4 );
}

/** One page as a visitor: array( status code or 0, HTML, cookie names, error ). */
function fetch_page( $url ) {
    $response = wp_remote_get(
        $url,
        array(
            'timeout'             => 15,
            'redirection'         => 3,
            'cookies'             => array(),
            'limit_response_size' => 3 * MB_IN_BYTES,
            'headers'             => array( 'Cache-Control' => 'no-cache' ),
        )
    );
    if ( is_wp_error( $response ) ) {
        return array( 0, '', array(), $response->get_error_message() );
    }
    $names = array();
    foreach ( (array) wp_remote_retrieve_cookies( $response ) as $cookie ) {
        if ( is_object( $cookie ) && isset( $cookie->name ) ) {
            $names[] = (string) $cookie->name;
        }
    }
    return array( (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ), $names, '' );
}

/**
 * Scans the pages and stores the result: time, auto (the weekly job), pages, services and cookies. Services keep the
 * most worrying status found on any page. With $auto, services that load before consent and were not seen loading in
 * the previous scan are kept in 'alert' for a notice in the dashboard.
 */
function run_scan( $auto = false, $fetch = null ) {
    $fetch    = $fetch ? $fetch : __NAMESPACE__ . '\fetch_page';
    $own_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    $pages    = array();
    $services = array();
    $cookies  = array();
    $rank     = array_flip( statuses() );
    $known    = services();
    foreach ( scan_urls() as $url ) {
        list( $code, $html, $names, $error ) = call_user_func( $fetch, $url );
        $pages[] = array( 'url' => $url, 'code' => $code, 'error' => substr( (string) $error, 0, 200 ) );
        if ( 200 !== $code ) {
            continue;
        }
        foreach ( parse_page( $html, $own_host ) as $f ) {
            list( $key, $addr, $kind, $status ) = $f;
            if ( ! isset( $services[ $key ] ) ) {
                if ( count( $services ) >= MAX_ITEMS ) {
                    continue;
                }
                $services[ $key ] = array(
                    'name'   => isset( $known[ $key ] ) ? $known[ $key ][0] : substr( $key, 5 ),
                    'cat'    => isset( $known[ $key ] ) ? $known[ $key ][1] : 'unknown',
                    'by'     => isset( $known[ $key ] ) ? $known[ $key ][5] : '',
                    'status' => $status,
                    'hosts'  => array(),
                    'kinds'  => array(),
                    'pages'  => array(),
                );
            }
            $row = &$services[ $key ];
            if ( $rank[ $status ] < $rank[ $row['status'] ] ) {
                $row['status'] = $status;
            }
            $host = (string) strtok( $addr, '/?' );
            if ( '' !== $host && ! in_array( $host, $row['hosts'], true ) && count( $row['hosts'] ) < 5 ) {
                $row['hosts'][] = $host;
            }
            if ( ! in_array( $kind, $row['kinds'], true ) ) {
                $row['kinds'][] = $kind;
            }
            if ( ! in_array( $url, $row['pages'], true ) ) {
                $row['pages'][] = $url;
            }
            unset( $row );
        }
        foreach ( $names as $name ) {
            if ( ! isset( $cookies[ $name ] ) && count( $cookies ) < MAX_ITEMS ) {
                list( $what, $cat ) = cookie_category( $name );
                $cookies[ $name ]   = array( 'service' => $what, 'cat' => $cat );
            }
        }
    }
    uasort( $services, static function ( $a, $b ) use ( $rank ) {
        return array( $rank[ $a['status'] ], $a['name'] ) <=> array( $rank[ $b['status'] ], $b['name'] );
    } );
    $before = get_option( SCAN_OPTION, array() );
    $alert  = is_array( $before ) && isset( $before['alert'] ) ? (array) $before['alert'] : array();
    if ( $auto && is_array( $before ) && isset( $before['services'] ) ) {
        foreach ( $services as $key => $row ) {
            $was = isset( $before['services'][ $key ] ) ? $before['services'][ $key ]['status'] : '';
            if ( worrying( $row ) && 'loads' !== $was && ! in_array( $row['name'], $alert, true ) ) {
                $alert[] = $row['name'];
            }
        }
    }
    $result = array(
        'time'     => time(),
        'auto'     => $auto ? 1 : 0,
        'pages'    => $pages,
        'services' => $services,
        'cookies'  => $cookies,
        'alert'    => array_slice( $alert, 0, 10 ),
    );
    if ( null === get_option( SCAN_OPTION, null ) ) {
        add_option( SCAN_OPTION, $result, '', false );
    } else {
        update_option( SCAN_OPTION, $result, false );
    }
    return $result;
}

/** Whether a service needs the owner: it loads before consent and is not necessary or cookie-free. */
function worrying( $row ) {
    return 'loads' === $row['status'] && in_array( $row['cat'], array( 'analytics', 'marketing', 'unknown' ), true );
}

/** The stored scan, or null before the first one. */
function last_scan() {
    $scan = get_option( SCAN_OPTION, null );
    return is_array( $scan ) && isset( $scan['time'], $scan['services'] ) ? $scan : null;
}
