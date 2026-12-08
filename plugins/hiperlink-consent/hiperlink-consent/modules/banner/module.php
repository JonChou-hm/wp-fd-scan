<?php
/**
 * Banner module: the cookie banner (Accept, Reject, Settings with categories), its small script and stylesheet, and the
 * [hiperlink_consent_settings] shortcode that opens it again. Nothing is printed unless something waits for consent.
 * Loaded by hiperlink-consent.php only when the module is on; its settings tab is in admin.php.
 *
 * consent.js (kept short, so its notes are here):
 * - The choice is the first-party cookie hiperlink_consent = "<revision>.<analytics 0|1><marketing 0|1>"; a cookie of
 *   an older revision counts as no choice. Escape closes the banner only when a choice exists and is never a choice.
 *   read() keeps a bit only for a category the banner offers (one the owner removed is never allowed by an old cookie);
 *   bits() is the raw cookie, so forget() also deletes the cookies of a removed category on the next choice.
 * - A choice sends gtag('consent','update'), a hiperlink_consent dataLayer event, the hiperlink-consent DOM event and,
 *   with the WP Consent API plugin, wp_set_consent() (without a choice it only takes back an earlier allow).
 * - Waiting scripts (type="text/plain" data-hiperlink-consent="<categories>") run one after another in page order, and
 *   only for a category whose answer is exactly true (a name such as "constructor" is never allowed);
 *   embeds (.hlc-embed) get their iframe back from the <template>. A withdrawn category deletes the usual cookies of
 *   that category on this host and its parent domains, and reloads the page, since running scripts cannot be stopped.
 * - With data-tcf, or when Google's consent message is found on the page (__tcfapi, googlefc or its script), no banner
 *   is shown. AdSense often adds Google's message seconds after the page, so consent.js keeps checking for __tcfapi
 *   every half second for at most 10 minutes: with data-tcf always, otherwise while our banner is open, and hides our
 *   banner when it comes. Without data-tcf, googlefc or Google's script alone (no __tcfapi yet) hold our banner back for
 *   at most 3 seconds, then it shows, so a page whose Google message never loads still asks. Then the IAB TCF answers
 *   decide (purposes 1 and 8 allow analytics; 1, 3 and 4 marketing; everything where the GDPR does not apply), and
 *   links to #cookie-settings show Google's message again (googlefc.showRevocationMessage).
 * - The TCF answer is also stored in our cookie: when the visitor answers (useractioncomplete), or when a loaded answer
 *   differs from the stored one or none is stored; an unchanged answer does not renew the cookie on every page.
 *   cmpuishown (Google asks, also again) deletes it. With data-tcf, a page where Google's message does not load
 *   (Hiperlink Ads shows no ads there, lazy ads without a publisher ID) never gets an answer from Google: it uses that
 *   stored answer (consent update, waiting scripts, embeds) until Google's message gives one. It is the visitor's own
 *   earlier answer, never a timeout: without one nothing runs. A link to #cookie-settings on such a page withdraws it
 *   (the cookie and the usual cookies of its categories are deleted and the page reloads), since there is no Google
 *   message to show.
 */

namespace Hiperlink\Consent\Banner;

use function Hiperlink\Consent\banner_settings;
use function Hiperlink\Consent\categories;

defined( 'ABSPATH' ) || exit;

/** Whether this page gets the banner: something waits for consent, or the owner shows it anyway. */
function needed() {
    return ! is_admin() && ( \Hiperlink\Consent\consent_needed() || ! empty( banner_settings()['always'] ) || preview() );
}

/**
 * "Preview banner" on the Banner tab: ?hiperlink_consent_preview=1 shows the banner to an administrator, open, even
 * with a stored choice or before a tag is set. It only displays the page, so it needs no nonce; a query string keeps
 * page caches out of it.
 */
function preview() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, for administrators.
    return isset( $_GET[ \Hiperlink\Consent\name( 'hiperlink_consent_preview' ) ] ) && ! \Hiperlink\Consent\google_cmp() && current_user_can( 'manage_options' );
}

/** Default texts, in the site's language; the message follows the categories the banner offers. */
function default_texts() {
    $cats = categories();
    if ( in_array( 'analytics', $cats, true ) && in_array( 'marketing', $cats, true ) ) {
        $message = __( 'We use cookies to make this site work and, if you allow it, to measure visits and for marketing. You can change this at any time.', 'hiperlink-consent' );
    } elseif ( in_array( 'marketing', $cats, true ) ) {
        $message = __( 'We use cookies to make this site work and, if you allow it, for marketing. You can change this at any time.', 'hiperlink-consent' );
    } else {
        $message = __( 'We use cookies to make this site work and, if you allow it, to measure visits. You can change this at any time.', 'hiperlink-consent' );
    }
    return array(
        'title'          => __( 'Cookies on this site', 'hiperlink-consent' ),
        'message'        => $message,
        'accept'         => __( 'Accept all', 'hiperlink-consent' ),
        'reject'         => __( 'Reject all', 'hiperlink-consent' ),
        'settings'       => __( 'Settings', 'hiperlink-consent' ),
        'save'           => __( 'Save choices', 'hiperlink-consent' ),
        'necessary'      => __( 'Necessary', 'hiperlink-consent' ),
        'necessary_desc' => __( 'Needed for the site to work, for example to remember this choice. Always on.', 'hiperlink-consent' ),
        'analytics'      => __( 'Analytics', 'hiperlink-consent' ),
        'analytics_desc' => __( 'Help us understand how visitors use the site, for example with Google Analytics.', 'hiperlink-consent' ),
        'marketing'      => __( 'Marketing', 'hiperlink-consent' ),
        'marketing_desc' => __( 'Used to measure and personalise ads, for example by Google Ads or Meta.', 'hiperlink-consent' ),
        'privacy'        => __( 'Privacy policy', 'hiperlink-consent' ),
        'reopen'         => __( 'Cookie settings', 'hiperlink-consent' ),
    );
}

/** Texts shown to visitors: the owner's own where set, the defaults elsewhere. */
function texts() {
    $texts = default_texts();
    foreach ( banner_settings()['texts'] as $key => $text ) {
        if ( isset( $texts[ $key ] ) && is_string( $text ) && '' !== trim( $text ) ) {
            $texts[ $key ] = $text;
        }
    }
    return (array) apply_filters( 'hiperlink_consent_texts', $texts );
}

/** Tags allowed in the banner message. */
function message_tags() {
    return array(
        'a'      => array( 'href' => true, 'target' => true, 'rel' => true ),
        'strong' => array(),
        'em'     => array(),
        'br'     => array(),
    );
}

/**
 * Tags and attributes of the banner markup (render_banner(), the corner button and the line the Consent log module adds
 * inside), for wp_kses() when quiet mode prints it with this site's names. data-* covers the renamed data attributes.
 */
function allowed_html() {
    $data = array( 'data-*' => true );
    return array_merge(
        message_tags(),
        array(
            'div'      => $data + array( 'id' => true, 'class' => true, 'role' => true, 'aria-modal' => true, 'aria-labelledby' => true, 'aria-describedby' => true, 'tabindex' => true, 'hidden' => true ),
            'h2'       => array( 'id' => true, 'class' => true ),
            'p'        => $data + array( 'id' => true, 'class' => true, 'hidden' => true ),
            'code'     => array(),
            'fieldset' => array( 'id' => true, 'class' => true, 'hidden' => true ),
            'legend'   => array( 'class' => true ),
            'input'    => array( 'type' => true, 'id' => true, 'name' => true, 'checked' => true, 'disabled' => true, 'aria-describedby' => true ),
            'label'    => array( 'for' => true ),
            'span'     => array( 'id' => true, 'class' => true ),
            'button'   => $data + array( 'type' => true, 'class' => true, 'aria-expanded' => true, 'aria-controls' => true, 'hidden' => true ),
        )
    );
}

/** Banner colours chosen on the Banner tab: custom property => colour, only those that differ from the stylesheet. */
function colors() {
    $names  = array( 'bg' => 'hlc-bg', 'fg' => 'hlc-fg', 'button_bg' => 'hlc-button-bg', 'button_fg' => 'hlc-button-fg' );
    $colors = array();
    foreach ( banner_settings()['colors'] as $key => $color ) {
        $color = isset( $names[ $key ] ) && is_string( $color ) ? sanitize_hex_color( $color ) : '';
        if ( $color ) {
            $colors[ $names[ $key ] ] = $color;
        }
    }
    return $colors;
}

/**
 * banner.css without comments and extra spaces, plus the owner's colours. It is printed inline in <head> rather than as a
 * file: about 1 KB compressed, and a file would be one more request that holds back the first paint of every page with
 * the banner (the embed placeholders need it at once, so it cannot wait for the script).
 */
function inline_css() {
    $css = (string) file_get_contents( __DIR__ . '/banner.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of this plugin.
    $css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
    $css = (string) preg_replace( '/\s+/', ' ', $css );
    $css = trim( str_replace( array( ' {', '{ ', '; ', ' }', '} ', ': ', ', ' ), array( '{', '{', ';', '}', '}', ':', ',' ), $css ) );
    $vars = '';
    foreach ( colors() as $property => $color ) {
        $vars .= '--' . $property . ':' . $color . ';';
    }
    return '' === $vars ? $css : $css . '#hiperlink-consent,.hlc-corner{' . $vars . '}';
}

function enqueue() {
    if ( ! needed() ) {
        return;
    }
    if ( \Hiperlink\Consent\quiet() ) {
        enqueue_quiet();
        return;
    }
    wp_register_style( 'hiperlink-consent', false, array(), \Hiperlink\Consent\VERSION );
    wp_enqueue_style( 'hiperlink-consent' );
    wp_add_inline_style( 'hiperlink-consent', inline_css() );
    wp_enqueue_script( 'hiperlink-consent', plugins_url( 'consent.js', __FILE__ ), array(), \Hiperlink\Consent\VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
}

/**
 * Quiet mode: the styles inline with this site's names, and the script as a copy from uploads/ with those names and no
 * ?ver= (a new copy has a new file name), or inline when uploads/ cannot be written. The handle is a quiet name too,
 * since WordPress prints it as the id.
 */
function enqueue_quiet() {
    \Hiperlink\Consent\load_quiet();
    $handle = \Hiperlink\Consent\name( 'hiperlink-consent-handle' );
    wp_register_style( $handle, false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- quiet mode: no ?ver=.
    wp_enqueue_style( $handle );
    wp_add_inline_style( $handle, strtr( inline_css(), \Hiperlink\Consent\name_map() ) );
    list( $js_url, $js ) = \Hiperlink\Consent\quiet_asset( __DIR__ . '/consent.js' );
    if ( '' !== $js_url ) {
        wp_enqueue_script( $handle, $js_url, array(), null, array( 'in_footer' => true, 'strategy' => 'defer' ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- quiet mode: no ?ver=, a new copy has a new file name.
    } else {
        wp_register_script( $handle, false, array(), null, array( 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- quiet mode: no ?ver=, a new copy has a new file name.
        wp_enqueue_script( $handle );
        wp_add_inline_script( $handle, $js );
    }
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\enqueue' );

/**
 * The banner, hidden until consent.js finds no valid choice. The same HTML goes to every visitor, so page caches can
 * keep the page; the script moves the banner to the start of <body>, so keyboard users reach it first.
 */
function render() {
    if ( ! needed() ) {
        return;
    }
    if ( ! \Hiperlink\Consent\quiet() ) {
        render_banner();
        return;
    }
    // Quiet mode: the same markup with this site's names (they are written in one place, public_names()).
    \Hiperlink\Consent\load_quiet();
    ob_start();
    render_banner();
    echo wp_kses( strtr( (string) ob_get_clean(), \Hiperlink\Consent\name_map() ), allowed_html() );
}
add_action( 'wp_footer', __NAMESPACE__ . '\render', 5 );

function render_banner() {
    $s = banner_settings();
    if ( \Hiperlink\Consent\google_cmp() ) {
        // Google's consent message asks instead: no banner, only the anchor consent.js reads its settings from (the
        // revision and days keep the visitor's answer for pages where Google's message does not load).
        echo '<div id="hiperlink-consent" data-tcf data-rev="' . esc_attr( (string) $s['rev'] ) . '" data-days="' . esc_attr( (string) $s['days'] ) . '" data-cats="analytics marketing" hidden></div>' . "\n";
        return;
    }
    $t       = texts();
    $privacy = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
    echo '<div id="hiperlink-consent" class="hiperlink-consent" role="dialog" aria-modal="false" aria-labelledby="hiperlink-consent-title" aria-describedby="hiperlink-consent-text" tabindex="-1"'
        . ' data-rev="' . esc_attr( (string) $s['rev'] ) . '" data-days="' . esc_attr( (string) $s['days'] ) . '" data-cats="' . esc_attr( implode( ' ', $s['cats'] ) ) . '"'
        . ( stats_url() ? ' data-stats="' . esc_url( stats_url() ) . '"' : '' ) . ( preview() ? '' : ' hidden' ) . '><div class="hlc-in">';
    echo '<h2 id="hiperlink-consent-title" class="hlc-title">' . esc_html( $t['title'] ) . '</h2>';
    echo '<p id="hiperlink-consent-text" class="hlc-text">' . wp_kses( $t['message'], message_tags() );
    if ( $privacy ) {
        echo ' <a href="' . esc_url( $privacy ) . '">' . esc_html( $t['privacy'] ) . '</a>';
    }
    echo '</p>';
    echo '<fieldset id="hiperlink-consent-cats" class="hlc-cats" hidden><legend class="hlc-legend">' . esc_html__( 'Cookie categories', 'hiperlink-consent' ) . '</legend>';
    $rows = array_merge( array( 'necessary' ), $s['cats'] );
    foreach ( $rows as $cat ) {
        $field = 'hiperlink-consent-' . $cat;
        echo '<div class="hlc-cat"><input type="checkbox" id="' . esc_attr( $field ) . '"' . ( 'necessary' === $cat ? ' checked disabled' : ' name="' . esc_attr( $cat ) . '"' ) . ' aria-describedby="' . esc_attr( $field . '-desc' ) . '"> ';
        echo '<label for="' . esc_attr( $field ) . '">' . esc_html( $t[ $cat ] ) . '</label>';
        echo '<span class="hlc-desc" id="' . esc_attr( $field . '-desc' ) . '">' . esc_html( $t[ $cat . '_desc' ] ) . '</span></div>';
    }
    echo '</fieldset>';
    // Other modules add a line here (the Consent log module: the visitor's consent ID).
    do_action( 'hiperlink_consent_banner_inside' );
    echo '<div class="hlc-actions">';
    echo '<button type="button" class="hlc-btn" data-hlc="reject">' . esc_html( $t['reject'] ) . '</button>';
    echo '<button type="button" class="hlc-btn" data-hlc="settings" aria-expanded="false" aria-controls="hiperlink-consent-cats">' . esc_html( $t['settings'] ) . '</button>';
    echo '<button type="button" class="hlc-btn" data-hlc="save" hidden>' . esc_html( $t['save'] ) . '</button>';
    echo '<button type="button" class="hlc-btn" data-hlc="accept">' . esc_html( $t['accept'] ) . '</button>';
    echo '</div></div></div>' . "\n";
    if ( ! empty( $s['button'] ) ) {
        // The corner button (off by default): consent.js shows it once a choice is stored and the banner is closed.
        echo '<button type="button" class="hiperlink-consent-open hlc-corner" hidden>' . esc_html( $t['reopen'] ) . '</button>' . "\n";
    }
}

/**
 * [hiperlink_consent_settings text="…"]: a button that opens the banner again. Menu links to #cookie-settings do the
 * same. Prints nothing on pages without the banner.
 */
function shortcode( $atts ) {
    if ( ! needed() ) {
        return '';
    }
    $atts = shortcode_atts( array( 'text' => '' ), $atts, 'hiperlink_consent_settings' );
    $text = '' !== trim( (string) $atts['text'] ) ? (string) $atts['text'] : texts()['reopen'];
    return '<button type="button" class="' . esc_attr( \Hiperlink\Consent\name( 'hiperlink-consent-open' ) ) . '">' . esc_html( $text ) . '</button>';
}
add_shortcode( 'hiperlink_consent_settings', __NAMESPACE__ . '\shortcode' );

require __DIR__ . '/integrations.php';
/** Address consent.js sends a choice to, or '' when consent statistics are off. */
function stats_url() {
    return empty( banner_settings()['stats'] ) ? '' : rest_url( stats_route()[0] . '/' . stats_route()[1] );
}

/** REST namespace and route for counting a choice; in quiet mode names of this site. */
function stats_route() {
    return \Hiperlink\Consent\quiet() ? array( \Hiperlink\Consent\name( 'hiperlink-consent-rest' ) . '/v1', \Hiperlink\Consent\name( 'hiperlink-consent-rest-choice' ) ) : array( 'hiperlink-consent/v1', 'choice' );
}

/* The statistics code (stats.php) loads only for the REST request that counts a choice, never with a page. */
add_action(
    'rest_api_init',
    static function () {
        if ( stats_url() ) {
            require_once __DIR__ . '/stats.php';
            register_route();
        }
    }
);
