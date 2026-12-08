<?php
/**
 * Embeds module: iframes of video, map and audio services in post content become a placeholder (title, the provider's
 * privacy note, a Load button and a link to open it on the provider's site) until the visitor allows marketing, the
 * category these embeds fall under, because the provider can set cookies and recognise the visitor across sites. The
 * real iframe waits in a <template>, which browsers do not load; consent.js puts it back. No thumbnail is shown:
 * fetching one would itself contact the provider before consent, from the visitor's browser or from your server.
 * Loaded by hiperlink-consent.php only when the module is on.
 */

namespace Hiperlink\Consent\Embeds;

defined( 'ABSPATH' ) || exit;

/**
 * Providers: key => array( name, kind (video, map, audio), privacy policy, category, host test, optional test of host
 * and path together ). The host test sees only the host, so a path such as /x.youtube.com on another site never counts.
 */
function providers() {
    $providers = array(
        'youtube'     => array( 'YouTube', 'video', 'https://policies.google.com/privacy', 'marketing', '#(^|\.)(youtube\.com|youtube-nocookie\.com)$#' ),
        'vimeo'       => array( 'Vimeo', 'video', 'https://vimeo.com/privacy', 'marketing', '#^player\.vimeo\.com$#' ),
        'dailymotion' => array( 'Dailymotion', 'video', 'https://legal.dailymotion.com/en/privacy-policy/', 'marketing', '#(^|\.)dailymotion\.com$#' ),
        'google-maps' => array( 'Google Maps', 'map', 'https://policies.google.com/privacy', 'marketing', '#^(www\.|maps\.)?google\.[a-z]{2,3}(\.[a-z]{2})?$#', '#^maps\.[^/]+(/|$)|^[^/]+/maps(/|$)#' ),
        'spotify'     => array( 'Spotify', 'audio', 'https://www.spotify.com/legal/privacy-policy/', 'marketing', '#^open\.spotify\.com$#' ),
        'soundcloud'  => array( 'SoundCloud', 'audio', 'https://soundcloud.com/pages/privacy', 'marketing', '#^w\.soundcloud\.com$#' ),
        // Facebook, Instagram and TikTok embed players and posts (host, then host and path), not their other pages.
        'facebook-video' => array( 'Facebook', 'video', 'https://www.facebook.com/privacy/policy/', 'marketing', '#^(www\.|web\.|m\.)?facebook\.com$#', '#^[^/]+/plugins/video\.php#' ),
        'facebook'    => array( 'Facebook', 'post', 'https://www.facebook.com/privacy/policy/', 'marketing', '#^(www\.|web\.|m\.)?facebook\.com$#', '#^[^/]+/plugins/#' ),
        'instagram'   => array( 'Instagram', 'post', 'https://privacycenter.instagram.com/policy/', 'marketing', '#^(www\.)?instagram\.com$#', '#^[^/]+/(p|reel|reels|tv)/#' ),
        'tiktok'      => array( 'TikTok', 'video', 'https://www.tiktok.com/legal/page/eea/privacy-policy/en', 'marketing', '#^(www\.)?tiktok\.com$#', '#^[^/]+/(embed|player)/#' ),
    );
    return (array) apply_filters( 'hiperlink_consent_embed_providers', $providers );
}

/** Provider key of an http(s) iframe address, or ''. A provider with a path test (Google Maps, Facebook…) needs both. */
function provider_for( $src ) {
    $parts = wp_parse_url( html_entity_decode( (string) $src, ENT_QUOTES ) );
    if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? 'https' ), array( 'http', 'https' ), true ) ) {
        return '';
    }
    $host = strtolower( $parts['host'] );
    foreach ( providers() as $key => $p ) {
        if ( preg_match( $p[4], $host ) && ( empty( $p[5] ) || preg_match( $p[5], $host . ( $parts['path'] ?? '' ) ) ) ) {
            return $key;
        }
    }
    return '';
}

/** YouTube's embed player from youtube-nocookie.com, which sets no cookies until the video plays. */
function nocookie( $src ) {
    return (string) preg_replace( '#^(https?:)?//(www\.)?youtube\.com/embed/#i', 'https://www.youtube-nocookie.com/embed/', $src );
}

function attribute( $tag, $name ) {
    return html_entity_decode( attribute_raw( $tag, $name ), ENT_QUOTES );
}

/**
 * The iframe's own size for the placeholder, so the page does not move when the iframe takes its place. Browsers keep
 * an iframe's height attribute even when a theme narrows it (Twenty Twenty-Five does not narrow it at all), so the box
 * takes the same height and width, never wider than the column; aspect-ratio is the shape for themes that drop the
 * height. Only plain pixel numbers count; without both, the stylesheet's 16:9 (maps 4:3) stays. Inside WordPress's
 * responsive embed wrapper the stylesheet places the box like the iframe, which wins over these values.
 */
function size_style( $iframe ) {
    $width  = attribute( $iframe, 'width' );
    $height = attribute( $iframe, 'height' );
    if ( ! preg_match( '/^\s*(\d{2,4})(px)?\s*$/i', $width, $w ) || ! preg_match( '/^\s*(\d{2,4})(px)?\s*$/i', $height, $h ) ) {
        return '';
    }
    $w = (int) $w[1];
    $h = (int) $h[1];
    // inline-block with overflow sits on the text line exactly like the inline iframe it stands for (both rest on their bottom edge); margins come from the theme, as for the iframe.
    return $w > 0 && $h > 0 ? ' style="' . esc_attr( 'display:inline-block;vertical-align:baseline;aspect-ratio:' . $w . '/' . $h . ';width:' . $w . 'px;height:' . $h . 'px;max-width:100%' ) . '"' : '';
}

/** The placeholder for one iframe. */
function placeholder( $iframe, $key ) {
    list( $name, $kind, $privacy, $cat ) = providers()[ $key ];
    $src    = attribute( $iframe, 'src' );
    $real   = 'youtube' === $key ? str_replace( attribute_raw( $iframe, 'src' ), esc_attr( nocookie( $src ) ), $iframe ) : $iframe;
    $title  = trim( attribute( $iframe, 'title' ) );
    $labels = array(
        'video' => array( __( 'Load video', 'hiperlink-consent' ), __( 'Video', 'hiperlink-consent' ) ),
        'map'   => array( __( 'Load map', 'hiperlink-consent' ), __( 'Map', 'hiperlink-consent' ) ),
        'audio' => array( __( 'Load player', 'hiperlink-consent' ), __( 'Audio', 'hiperlink-consent' ) ),
        'post'  => array( __( 'Load post', 'hiperlink-consent' ), __( 'Post', 'hiperlink-consent' ) ),
    );
    $label  = $labels[ $kind ] ?? array( __( 'Load content', 'hiperlink-consent' ), $name );
    /* translators: %1$s: provider name such as YouTube */
    $note = sprintf( __( 'This is hosted by %1$s. Loading it lets %1$s set cookies and see your visit.', 'hiperlink-consent' ), $name );
    /* translators: %s: provider name such as YouTube */
    $policy = sprintf( __( '%s privacy policy', 'hiperlink-consent' ), $name );
    /* translators: %s: provider name such as YouTube */
    $open = sprintf( __( 'Open on %s', 'hiperlink-consent' ), $name );
    $n = '\Hiperlink\Consent\name';
    return '<div class="' . esc_attr( $n( 'hlc-embed' ) . ' ' . $n( 'hlc-embed-' . $kind ) ) . '" ' . $n( 'data-hiperlink-consent' ) . '="' . esc_attr( $cat ) . '"' . ( 'video' === $kind ? ' ' . $n( 'data-hlc-play' ) : '' ) . size_style( $iframe ) . '>'
        . '<p class="' . esc_attr( $n( 'hlc-embed-title' ) ) . '">' . esc_html( '' !== $title ? $title : $label[1] . ': ' . $name ) . '</p>'
        . '<p class="' . esc_attr( $n( 'hlc-embed-note' ) ) . '">' . esc_html( $note ) . ' <a href="' . esc_url( $privacy ) . '" target="_blank" rel="noopener">' . esc_html( $policy ) . '</a></p>'
        . '<p class="' . esc_attr( $n( 'hlc-embed-actions' ) ) . '"><button type="button" class="' . esc_attr( $n( 'hlc-embed-load' ) ) . '">' . esc_html( $label[0] ) . '</button> '
        . '<a href="' . esc_url( 'youtube' === $key ? nocookie( $src ) : $src ) . '" target="_blank" rel="noopener">' . esc_html( $open ) . '</a></p>'
        . '<template>' . $real . '</template></div>';
}

/** An attribute exactly as written (still HTML-encoded), for a replacement inside the tag. */
function attribute_raw( $tag, $name ) {
    return (string) \Hiperlink\Consent\tag_attribute( $tag, $name );
}

/** Post content with the iframes of known providers behind placeholders. */
function filter_content( $html ) {
    // Automatic excerpts run the_content too: the placeholder's text would become the excerpt, the iframe itself has none.
    if ( ! is_string( $html ) || false === stripos( $html, '<iframe' ) || is_admin() || is_feed() || doing_filter( 'get_the_excerpt' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
        return $html;
    }
    // Read without backtracking; if PCRE still gives up, the content stays as it was instead of becoming empty.
    $out = preg_replace_callback(
        '#<iframe\b[^>]*+>(?:[^<]++|<(?!/iframe\s*>))*+</iframe\s*>#i',
        static function ( $m ) {
            $key = provider_for( attribute( $m[0], 'src' ) );
            return '' === $key ? $m[0] : placeholder( $m[0], $key );
        },
        $html
    );
    return null === $out ? $html : $out;
}
add_filter( 'the_content', __NAMESPACE__ . '\filter_content', 99 );
// Text and block widgets (classic widget areas) do not pass through the_content.
add_filter( 'widget_text_content', __NAMESPACE__ . '\filter_content', 99 );
add_filter( 'widget_block_content', __NAMESPACE__ . '\filter_content', 99 );

/* Embeds wait for consent, so the banner is needed while this module is on. */
add_filter( 'hiperlink_consent_needed', '__return_true' );
