<?php
/** Banner module: settings tab under Settings > Consent and the suggested privacy policy text. Loaded only in the dashboard. */

namespace Hiperlink\Consent\Banner;

use const Hiperlink\Consent\BANNER_OPTION;
use function Hiperlink\Consent\banner_settings;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/stats.php';

function sanitize( $input ) {
    $input = is_array( $input ) ? $input : array();
    $old   = banner_settings();
    $texts = array();
    foreach ( array_keys( default_texts() ) as $key ) {
        $value = isset( $input['texts'][ $key ] ) ? (string) $input['texts'][ $key ] : '';
        $value = 'message' === $key ? wp_kses( $value, message_tags() ) : sanitize_text_field( $value );
        if ( '' !== trim( $value ) ) {
            $texts[ $key ] = mb_substr( trim( $value ), 0, 'message' === $key ? 1000 : 200 );
        }
    }
    // The form sends cats[analytics]=1; a value that is already clean (WordPress sanitizes twice when it adds the option) is a list.
    $cats = array();
    foreach ( isset( $input['cats'] ) && is_array( $input['cats'] ) ? $input['cats'] : array() as $key => $value ) {
        $cats[] = in_array( $value, array( 'analytics', 'marketing' ), true ) ? $value : ( $value ? $key : '' );
    }
    return array(
        'colors' => sanitize_colors( $input, $old['colors'] ),
        'cats'   => array_values( array_intersect( array( 'analytics', 'marketing' ), $cats ) ),
        'days'   => max( 1, min( 395, isset( $input['days'] ) ? (int) $input['days'] : 180 ) ),
        'always' => empty( $input['always'] ) ? 0 : 1,
        // WordPress may run this twice on one save; the second run gets the raised revision back and keeps it.
        'rev'    => max( $old['rev'], isset( $input['rev'] ) ? (int) $input['rev'] : 0 ) + ( empty( $input['ask_again'] ) ? 0 : 1 ),
        'texts'  => $texts,
        'stats'  => empty( $input['stats'] ) ? 0 : 1,
        'button' => empty( $input['button'] ) ? 0 : 1,
        'cmp'    => isset( $input['cmp'] ) && 'google' === $input['cmp'] ? 'google' : 'own',
    );
}

/** The stylesheet's colours, which the colour fields show until the owner picks others. */
function default_colors() {
    return array( 'bg' => '#ffffff', 'fg' => '#1e1e1e', 'button_bg' => '#1e1e1e', 'button_fg' => '#ffffff' );
}

/** A colour from sanitize_hex_color() as #rrggbb in lower case (#fff becomes #ffffff). */
function long_hex( $color ) {
    $hex = strtolower( ltrim( (string) $color, '#' ) );
    return '#' . ( 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex );
}

/** WCAG contrast ratio of two colours from sanitize_hex_color() (1 to 21). */
function contrast( $a, $b ) {
    $lum = static function ( $color ) {
        $l = array();
        foreach ( str_split( substr( long_hex( $color ), 1 ), 2 ) as $part ) {
            $c   = hexdec( $part ) / 255;
            $l[] = $c <= 0.04045 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
        }
        return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
    };
    $x = $lum( $a );
    $y = $lum( $b );
    return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
}

/**
 * Colours from the form: only those that differ from the stylesheet are kept, "Default colours" removes them all. A
 * pair of text and background below 4.5:1 (WCAG AA) is not saved; the previous colours of that pair stay.
 */
function sanitize_colors( $input, $old ) {
    $defaults = default_colors();
    $before   = array();
    foreach ( $defaults as $key => $default ) {
        $color          = isset( $old[ $key ] ) && is_string( $old[ $key ] ) ? sanitize_hex_color( $old[ $key ] ) : '';
        $before[ $key ] = $color ? long_hex( $color ) : $default;
    }
    if ( ! empty( $input['colors_reset'] ) ) {
        return array();
    }
    $pick = array();
    foreach ( $defaults as $key => $default ) {
        $color        = isset( $input['colors'][ $key ] ) && is_string( $input['colors'][ $key ] ) ? sanitize_hex_color( $input['colors'][ $key ] ) : '';
        $pick[ $key ] = $color ? long_hex( $color ) : $before[ $key ];
    }
    foreach ( array( array( 'fg', 'bg' ), array( 'button_fg', 'button_bg' ) ) as $pair ) {
        if ( contrast( $pick[ $pair[0] ], $pick[ $pair[1] ] ) < 4.5 ) {
            foreach ( $pair as $key ) {
                $pick[ $key ] = $before[ $key ];
            }
            add_settings_error( BANNER_OPTION, 'colors-' . $pair[0], 'fg' === $pair[0] ? __( 'The banner text colour was not saved: its contrast with the banner background is below 4.5:1, so some visitors could not read it.', 'hiperlink-consent' ) : __( 'The button colours were not saved: the contrast of the button text with the button background is below 4.5:1, so some visitors could not read it.', 'hiperlink-consent' ) );
        }
    }
    $colors = array();
    foreach ( $pick as $key => $color ) {
        if ( long_hex( $color ) !== $defaults[ $key ] ) {
            $colors[ $key ] = $color;
        }
    }
    return $colors;
}

/**
 * Whether the site shows AdSense, so Google's consent message is the right choice in the EU: Hiperlink Ads with a saved
 * publisher ID, Site Kit's AdSense module, or AdSense found in the home page by the last "Check now".
 */
function adsense_on_site() {
    if ( function_exists( '\Hiperlink\Ads\module_enabled' ) && \Hiperlink\Ads\module_enabled( 'adsense' ) && function_exists( '\Hiperlink\Ads\AdSense\client' ) && '' !== (string) \Hiperlink\Ads\AdSense\client() ) {
        return true;
    }
    if ( defined( 'GOOGLESITEKIT_VERSION' ) && in_array( 'adsense', (array) get_option( 'googlesitekit_active_modules', array() ), true ) ) {
        return true;
    }
    return true === front_page_check()['seen'];
}

/** The stored result of the home page check: seen true/false, or null before the first check; time of the check. */
function front_page_check() {
    $stored = get_transient( 'hiperlink_consent_adsense' );
    if ( ! is_array( $stored ) || ! isset( $stored['time'] ) ) {
        return array( 'seen' => null, 'time' => 0 );
    }
    return array( 'seen' => isset( $stored['seen'] ) ? (bool) $stored['seen'] : null, 'time' => (int) $stored['time'] );
}

/**
 * Looks for AdSense or Google's consent message in the home page's HTML, whichever plugin or theme adds them: one
 * request to the site itself, as a visitor without cookies, only when the owner presses "Check now" (never while a
 * screen loads). The answer is kept for 30 days.
 */
function check_front_page() {
    $response = wp_remote_get( home_url( '/' ), array( 'timeout' => 10, 'redirection' => 3 ) );
    $html     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
    $result   = array(
        'seen' => '' === $html ? null : (bool) preg_match( '#adsbygoogle\.js|googlesyndication\.com/pagead|fundingchoicesmessages\.google\.com#i', $html ),
        'time' => time(),
    );
    set_transient( 'hiperlink_consent_adsense', $result, 30 * DAY_IN_SECONDS );
    return $result;
}

/** "Check now" on the Banner tab. */
function handle_check_front_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-consent' ), '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'hiperlink_consent_check_adsense' );
    check_front_page();
    wp_safe_redirect( \Hiperlink\Consent\tab_url( 'banner' ) );
    exit;
}
add_action( 'admin_post_hiperlink_consent_check_adsense', __NAMESPACE__ . '\handle_check_front_page' );

/** The stored check with its date and the "Check now" button; nothing is requested while the tab loads. */
function render_front_page_check() {
    $check = front_page_check();
    if ( null === $check['seen'] && 0 === $check['time'] ) {
        $text = __( 'AdSense in your home page: not checked yet.', 'hiperlink-consent' );
    } elseif ( null === $check['seen'] ) {
        /* translators: %s: date and time of the check */
        $text = sprintf( __( 'AdSense in your home page: the page could not be loaded (%s).', 'hiperlink-consent' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $check['time'] ) );
    } elseif ( $check['seen'] ) {
        /* translators: %s: date and time of the check */
        $text = sprintf( __( 'AdSense in your home page: found (%s).', 'hiperlink-consent' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $check['time'] ) );
    } else {
        /* translators: %s: date and time of the check */
        $text = sprintf( __( 'AdSense in your home page: not found (%s).', 'hiperlink-consent' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $check['time'] ) );
    }
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p>' . esc_html( $text ) . ' ';
    wp_nonce_field( 'hiperlink_consent_check_adsense' );
    echo '<input type="hidden" name="action" value="hiperlink_consent_check_adsense"><button type="submit" class="button button-small">' . esc_html__( 'Check now', 'hiperlink-consent' ) . '</button></p></form>';
}

function register_settings() {
    register_setting( 'hiperlink_consent_banner', BANNER_OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\Consent\Banner\sanitize', 'default' => array() ) );
    if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
        wp_add_privacy_policy_content(
            __( 'Hiperlink Consent', 'hiperlink-consent' ),
            '<p>' . esc_html__( 'When you choose which cookies to allow, this site stores your choice in a cookie named hiperlink_consent, so the banner does not ask again on every page. It holds only your choice and its version, no personal data, and it expires after the number of days set by the site owner. You can change your choice at any time with the cookie settings link.', 'hiperlink-consent' ) . '</p>'
        );
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

/**
 * Whether visitors have a way back to the banner after their first choice: a menu link to #cookie-settings, or that
 * link, the shortcode or the button's class in content, block templates, navigation, reusable blocks or widgets. A few
 * searches, only while the Banner tab is open.
 */
function reopen_link_found() {
    $needles = array_unique( array( '#cookie-settings', '[hiperlink_consent_settings', 'hiperlink-consent-open', \Hiperlink\Consent\name( 'hiperlink-consent-open' ) ) );
    $base    = array(
        'posts_per_page'         => 1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    );
    $menu = get_posts(
        $base + array(
            'post_type'  => 'nav_menu_item',
            'meta_query' => array( array( 'key' => '_menu_item_url', 'value' => '#cookie-settings', 'compare' => 'LIKE' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once, while the settings tab is open.
        )
    );
    if ( $menu ) {
        return true;
    }
    $types = array_values( array_unique( array_merge( array_values( get_post_types( array( 'public' => true ) ) ), array( 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_block' ) ) ) );
    $types = array_values( array_diff( $types, array( 'attachment' ) ) );
    foreach ( $needles as $needle ) {
        if ( get_posts( $base + array( 's' => $needle, 'sentence' => true, 'post_type' => $types, 'post_status' => array( 'publish', 'private' ) ) ) ) {
            return true;
        }
    }
    foreach ( array( 'widget_block', 'widget_text', 'widget_custom_html', 'theme_mods_' . get_stylesheet() ) as $option ) {
        $value = (string) wp_json_encode( get_option( $option, '' ) );
        foreach ( $needles as $needle ) {
            if ( false !== strpos( $value, $needle ) ) {
                return true;
            }
        }
    }
    return false;
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $s     = banner_settings();
    $name  = BANNER_OPTION;
    $texts = default_texts();
    echo '<p>' . esc_html( needed_text() );
    if ( 'google' !== $s['cmp'] && ! banner_shown_to_visitors() ) {
        echo ' <a href="' . esc_url( \Hiperlink\Consent\tab_url( 'google-tag' ) ) . '">' . esc_html__( 'Add a Google tag ID', 'hiperlink-consent' ) . '</a> · <a href="' . esc_url( \Hiperlink\Consent\tab_url() ) . '">' . esc_html__( 'Turn on the Script blocker module', 'hiperlink-consent' ) . '</a>';
    }
    if ( 'google' !== $s['cmp'] ) {
        // Opens the home page with the banner shown to this administrator, even with a stored choice or no tag yet.
        echo ' <a href="' . esc_url( add_query_arg( \Hiperlink\Consent\name( 'hiperlink_consent_preview' ), '1', home_url( '/' ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview banner', 'hiperlink-consent' ) . '</a>';
    }
    echo '</p>';
    render_quiet_names();
    echo '<p>' . esc_html__( 'Visitors can open the banner again with a menu or footer link to #cookie-settings, or with the shortcode [hiperlink_consent_settings]. A link to your privacy policy page is added to the message.', 'hiperlink-consent' ) . ' <a href="' . esc_url( admin_url( 'options-privacy.php' ) ) . '">' . esc_html__( 'Privacy settings', 'hiperlink-consent' ) . '</a></p>';
    if ( 'google' !== $s['cmp'] && banner_shown_to_visitors() && empty( $s['button'] ) && ! reopen_link_found() ) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'No link that opens the banner again was found in your menus, pages, templates or widgets. Visitors must be able to change or withdraw their choice as easily as they gave it: add a custom link with the URL #cookie-settings to your footer menu, or the shortcode [hiperlink_consent_settings] to your footer or privacy policy page, or turn on the corner button below.', 'hiperlink-consent' ) . ' <a href="' . esc_url( admin_url( 'nav-menus.php' ) ) . '">' . esc_html__( 'Menus', 'hiperlink-consent' ) . '</a></p></div>';
    }
    if ( 'google' === $s['cmp'] ) {
        echo '<div class="notice notice-info inline"><p>' . esc_html__( 'With Google\'s consent message, a page where that message does not load (for example a page without ads) gets no answer from Google. There, the Google tag in basic mode, blocked scripts and embeds run only for visitors whose answer from an earlier page is stored; for everyone else they wait. Make sure Google\'s message loads on the pages where you need measurement, or use this banner instead.', 'hiperlink-consent' ) . '</p></div>';
    }
    if ( class_exists( 'WooCommerce' ) ) {
        $marketing = in_array( 'marketing', $s['cats'], true );
        echo '<p>' . esc_html( $marketing ? __( 'WooCommerce order attribution (the sbjs_ cookies that record where a visitor came from) waits until the visitor allows marketing.', 'hiperlink-consent' ) : __( 'WooCommerce order attribution waits for marketing consent, which the banner does not offer, so orders are not credited to a source.', 'hiperlink-consent' ) ) . '</p>';
    }
    if ( function_exists( 'wp_has_consent' ) ) {
        echo '<p>' . esc_html__( 'The WP Consent API plugin is active: plugins that follow it get the visitor\'s choice for statistics and marketing from this banner.', 'hiperlink-consent' ) . '</p>';
    }
    if ( 'google' !== $s['cmp'] && adsense_on_site() ) {
        echo '<div class="notice notice-warning inline is-dismissible"><p>' . esc_html__( 'Your site shows AdSense ads. For visitors in the EEA, the UK and Switzerland, AdSense needs the answer of a Google-certified consent tool (IAB TCF), which this banner is not. Turn on the privacy message in AdSense (Privacy & messaging) and choose "Google\'s consent message" below, so visitors see one message.', 'hiperlink-consent' ) . '</p></div>';
    }
    if ( 'google' !== $s['cmp'] ) {
        render_front_page_check();
    }
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_consent_banner' );
    echo '<table class="form-table" role="presentation"><tbody>';

    echo '<tr><th scope="row" id="hiperlink-consent-cmp-label">' . esc_html__( 'Who asks visitors', 'hiperlink-consent' ) . '</th><td><fieldset aria-labelledby="hiperlink-consent-cmp-label">';
    $modes = array(
        'own'    => array( __( 'This banner', 'hiperlink-consent' ), __( 'The banner below asks for analytics and marketing.', 'hiperlink-consent' ) ),
        'google' => array( __( 'Google\'s consent message (AdSense privacy message, IAB TCF)', 'hiperlink-consent' ), __( 'For sites with AdSense: Google\'s message asks everything and this banner is never shown. Embeds, blocked scripts and WooCommerce attribution follow the visitor\'s answers in Google\'s message, and the Google tag gets denied defaults only in the EEA, the UK and Switzerland, where Google\'s message updates them.', 'hiperlink-consent' ) ),
    );
    foreach ( $modes as $mode => $text ) {
        echo '<p><label><input type="radio" name="' . esc_attr( $name ) . '[cmp]" value="' . esc_attr( $mode ) . '"' . checked( $s['cmp'], $mode, false ) . '> <strong>' . esc_html( $text[0] ) . '</strong></label><br><span class="description">' . esc_html( $text[1] ) . '</span></p>';
    }
    echo '</fieldset></td></tr>';

    echo '<tr><th scope="row" id="hiperlink-consent-cats-label">' . esc_html__( 'Categories', 'hiperlink-consent' ) . '</th><td><fieldset aria-labelledby="hiperlink-consent-cats-label">';
    foreach ( array( 'analytics' => $texts['analytics'], 'marketing' => $texts['marketing'] ) as $cat => $label ) {
        echo '<label><input type="checkbox" name="' . esc_attr( $name . '[cats][' . $cat . ']' ) . '" value="1"' . checked( in_array( $cat, $s['cats'], true ), true, false ) . '> ' . esc_html( $label ) . '</label><br>';
    }
    echo '<p class="description">' . esc_html__( 'Offer only the categories your site uses. Necessary cookies are always on. A category you leave out stays denied for every visitor.', 'hiperlink-consent' ) . '</p>';
    echo '</fieldset></td></tr>';

    echo '<tr><th scope="row"><label for="hiperlink-consent-days">' . esc_html__( 'Remember the choice for', 'hiperlink-consent' ) . '</label></th><td>';
    echo '<input type="number" class="small-text" min="1" max="395" id="hiperlink-consent-days" name="' . esc_attr( $name ) . '[days]" value="' . esc_attr( (string) $s['days'] ) . '" aria-describedby="hiperlink-consent-days-desc"> ' . esc_html__( 'days', 'hiperlink-consent' );
    echo '<p class="description" id="hiperlink-consent-days-desc">' . esc_html__( 'After that the banner asks again. Many sites use 180 days; the maximum is 395 (13 months).', 'hiperlink-consent' ) . '</p>';
    echo '</td></tr>';
    echo '</tbody></table>';

    // Settings most sites never change, under Advanced (shared hl-admin look); open while one of them is in use.
    $advanced = array( __( 'Colours', 'hiperlink-consent' ), __( 'Without a Google tag', 'hiperlink-consent' ), __( 'Ask again', 'hiperlink-consent' ), __( 'Statistics', 'hiperlink-consent' ), __( 'Corner button', 'hiperlink-consent' ) );
    $in_use   = ! empty( $s['colors'] ) || ! empty( $s['always'] ) || ! empty( $s['stats'] ) || ! empty( $s['button'] );
    echo '<details class="hl-advanced"' . ( $in_use ? ' open' : '' ) . '><summary>' . esc_html__( 'Advanced', 'hiperlink-consent' ) . ' <span>' . esc_html( implode( ', ', $advanced ) ) . '</span></summary>';
    echo '<table class="form-table" role="presentation"><tbody>';

    echo '<tr><th scope="row" id="hiperlink-consent-colors-label">' . esc_html__( 'Colours', 'hiperlink-consent' ) . '</th><td><fieldset aria-labelledby="hiperlink-consent-colors-label" aria-describedby="hiperlink-consent-colors-desc">';
    $current = default_colors();
    foreach ( $s['colors'] as $key => $color ) {
        if ( isset( $current[ $key ] ) && is_string( $color ) && sanitize_hex_color( $color ) ) {
            $current[ $key ] = long_hex( $color );
        }
    }
    $color_labels = array(
        'bg'        => __( 'Banner background', 'hiperlink-consent' ),
        'fg'        => __( 'Banner text', 'hiperlink-consent' ),
        'button_bg' => __( 'Button background', 'hiperlink-consent' ),
        'button_fg' => __( 'Button text', 'hiperlink-consent' ),
    );
    foreach ( $color_labels as $key => $label ) {
        echo '<p><input type="color" id="' . esc_attr( 'hiperlink-consent-color-' . $key ) . '" name="' . esc_attr( $name . '[colors][' . $key . ']' ) . '" value="' . esc_attr( $current[ $key ] ) . '"> <label for="' . esc_attr( 'hiperlink-consent-color-' . $key ) . '">' . esc_html( $label ) . '</label></p>';
    }
    echo '<p><label><input type="checkbox" name="' . esc_attr( $name ) . '[colors_reset]" value="1"> ' . esc_html__( 'Use the default colours', 'hiperlink-consent' ) . '</label></p>';
    echo '<p class="description" id="hiperlink-consent-colors-desc">' . esc_html__( 'The banner uses your theme\'s font. Text and button colours need a contrast of at least 4.5:1 with their background, or they are not saved.', 'hiperlink-consent' ) . '</p>';
    echo '</fieldset></td></tr>';

    echo '<tr><th scope="row">' . esc_html__( 'Without a Google tag', 'hiperlink-consent' ) . '</th><td>';
    echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[always]" value="1"' . checked( ! empty( $s['always'] ), true, false ) . ' aria-describedby="hiperlink-consent-always-desc"> ' . esc_html__( 'Show the banner even when no tag or blocked script waits for consent', 'hiperlink-consent' ) . '</label>';
    echo '<p class="description" id="hiperlink-consent-always-desc">' . esc_html__( 'For sites whose own scripts read the choice from the hiperlink-consent event or the hiperlink_consent cookie.', 'hiperlink-consent' ) . '</p>';
    echo '</td></tr>';

    echo '<tr><th scope="row">' . esc_html__( 'Ask again', 'hiperlink-consent' ) . '</th><td>';
    echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[ask_again]" value="1" aria-describedby="hiperlink-consent-again-desc"> ' . esc_html__( 'Ask every visitor again when I save', 'hiperlink-consent' ) . '</label>';
    echo '<p class="description" id="hiperlink-consent-again-desc">' . esc_html( has_action( 'hiperlink_cache_clear_all' ) ? __( 'Use it after you add a new tool or change what a category covers. Hiperlink Cache is cleared when you save.', 'hiperlink-consent' ) : __( 'Use it after you add a new tool or change what a category covers. Clear your page cache afterwards.', 'hiperlink-consent' ) ) . '</p>';
    echo '</td></tr>';

    echo '<tr><th scope="row">' . esc_html__( 'Statistics', 'hiperlink-consent' ) . '</th><td>';
    echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[stats]" value="1"' . checked( ! empty( $s['stats'] ), true, false ) . ' aria-describedby="hiperlink-consent-stats-desc"> ' . esc_html__( 'Count choices per day', 'hiperlink-consent' ) . '</label>';
    echo '<p class="description" id="hiperlink-consent-stats-desc">' . esc_html__( 'Only daily totals of Accept all, Reject all and Save choices, kept for 120 days on your site. No IP address, no ID and no page are stored.', 'hiperlink-consent' ) . '</p>';
    echo '</td></tr>';

    echo '<tr><th scope="row">' . esc_html__( 'Corner button', 'hiperlink-consent' ) . '</th><td>';
    echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[button]" value="1"' . checked( ! empty( $s['button'] ), true, false ) . ' aria-describedby="hiperlink-consent-button-desc"> ' . esc_html__( 'Show a small Cookie settings button in the bottom left corner', 'hiperlink-consent' ) . '</label>';
    echo '<p class="description" id="hiperlink-consent-button-desc">' . esc_html__( 'It appears after the visitor\'s first choice and opens the banner again. Leave it off when your footer already has a link to #cookie-settings.', 'hiperlink-consent' ) . '</p>';
    echo '</td></tr>';
    echo '</tbody></table></details>';
    echo '<details class="hl-advanced"><summary>' . esc_html__( 'Banner texts', 'hiperlink-consent' ) . '</summary>';
    echo '<p>' . esc_html__( 'Leave a field empty to use the default text in the language of your site. The message may contain links and bold or italic text.', 'hiperlink-consent' ) . '</p>';
    echo '<table class="form-table" role="presentation"><tbody>';
    $labels = text_labels();
    foreach ( $texts as $key => $default ) {
        $field = 'hiperlink-consent-text-' . $key;
        $value = isset( $s['texts'][ $key ] ) ? (string) $s['texts'][ $key ] : '';
        echo '<tr><th scope="row"><label for="' . esc_attr( $field ) . '">' . esc_html( $labels[ $key ] ) . '</label></th><td>';
        if ( 'message' === $key || substr( $key, -5 ) === '_desc' ) {
            echo '<textarea class="large-text" rows="3" id="' . esc_attr( $field ) . '" name="' . esc_attr( $name . '[texts][' . $key . ']' ) . '" placeholder="' . esc_attr( $default ) . '">' . esc_textarea( $value ) . '</textarea>';
        } else {
            echo '<input type="text" class="regular-text" id="' . esc_attr( $field ) . '" name="' . esc_attr( $name . '[texts][' . $key . ']' ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $default ) . '">';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></details>';
    submit_button( __( 'Save changes', 'hiperlink-consent' ) );
    echo '</form>';
    render_stats();
}

/**
 * Quiet mode (Hiperlink Security's "Hide footprints", or HIPERLINK_QUIET in wp-config.php): the names this site uses
 * instead of the plugin's, for the owner's own buttons, scripts, GTM triggers and CSS.
 */
function render_quiet_names() {
    if ( ! \Hiperlink\Consent\quiet() ) {
        return;
    }
    $n    = '\Hiperlink\Consent\name';
    $rows = array(
        __( 'Class for your own "Cookie settings" buttons', 'hiperlink-consent' ) => $n( 'hiperlink-consent-open' ),
        __( 'Attribute for your own scripts that wait for consent', 'hiperlink-consent' ) => $n( 'data-hiperlink-consent' ) . '="marketing"',
        __( 'DOM event after a choice', 'hiperlink-consent' ) => $n( 'hiperlink-consent' ),
        __( 'dataLayer event after a choice (GTM trigger)', 'hiperlink-consent' ) => $n( 'hiperlink_consent' ),
        __( 'Cookie with the choice', 'hiperlink-consent' ) => $n( 'hiperlink_consent' ),
        __( 'CSS custom properties for the colours', 'hiperlink-consent' ) => '--' . $n( 'hlc-bg' ) . ', --' . $n( 'hlc-fg' ) . ', --' . $n( 'hlc-button-bg' ) . ', --' . $n( 'hlc-button-fg' ),
    );
    echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Quiet mode is on', 'hiperlink-consent' ) . '</strong> ';
    echo esc_html__( 'Pages show no name or path of this plugin: the names below are made for this site. Visitors are asked again once, because the cookie has a new name.', 'hiperlink-consent' ) . '</p><ul>';
    foreach ( $rows as $label => $value ) {
        echo '<li>' . esc_html( $label ) . ': <code>' . esc_html( $value ) . '</code></li>';
    }
    echo '</ul><p>' . esc_html(
        sprintf(
            /* translators: 1: the attribute name used outside quiet mode, 2: the attribute name in quiet mode */
            __( 'Scripts that you marked yourself with %1$s in posts or the theme do not run in quiet mode: change the attribute to %2$s.', 'hiperlink-consent' ),
            'data-hiperlink-consent',
            $n( 'data-hiperlink-consent' )
        )
    ) . '</p></div>';
}

/** The last 30 days with choices, newest first, and the totals of those days. */
function render_stats() {
    $stats = stats_days();
    if ( empty( banner_settings()['stats'] ) && empty( $stats ) ) {
        return;
    }
    echo '<h2>' . esc_html__( 'Choices per day', 'hiperlink-consent' ) . '</h2>';
    if ( ! $stats ) {
        echo '<p>' . esc_html__( 'No choices counted yet.', 'hiperlink-consent' ) . '</p>';
        return;
    }
    $rows  = array_slice( $stats, 0, 30, true );
    $total = array( 0, 0, 0 );
    echo '<table class="widefat striped" style="max-width:40rem"><thead><tr><th scope="col">' . esc_html__( 'Day', 'hiperlink-consent' ) . '</th><th scope="col">' . esc_html__( 'Accept all', 'hiperlink-consent' ) . '</th><th scope="col">' . esc_html__( 'Reject all', 'hiperlink-consent' ) . '</th><th scope="col">' . esc_html__( 'Custom', 'hiperlink-consent' ) . '</th></tr></thead><tbody>';
    foreach ( $rows as $day => $row ) {
        echo '<tr><th scope="row">' . esc_html( (string) $day ) . '</th><td>' . esc_html( number_format_i18n( $row[0] ) ) . '</td><td>' . esc_html( number_format_i18n( $row[1] ) ) . '</td><td>' . esc_html( number_format_i18n( $row[2] ) ) . '</td></tr>';
        $total = array( $total[0] + $row[0], $total[1] + $row[1], $total[2] + $row[2] );
    }
    $sum = max( 1, array_sum( $total ) );
    echo '</tbody><tfoot><tr><th scope="row">' . esc_html__( 'Total', 'hiperlink-consent' ) . '</th>';
    foreach ( $total as $n ) {
        echo '<td>' . esc_html( number_format_i18n( $n ) . ' (' . round( 100 * $n / $sum ) . '%)' ) . '</td>';
    }
    echo '</tr></tfoot></table>';
    echo '<p class="description">' . esc_html__( 'Counted in the visitor\'s browser after each choice, so the numbers are approximate: visitors who block scripts are missing, and anyone could send extra counts.', 'hiperlink-consent' ) . '</p>';
}

/** Labels of the text fields on the settings tab. */
function text_labels() {
    return array(
        'title'          => __( 'Title', 'hiperlink-consent' ),
        'message'        => __( 'Message', 'hiperlink-consent' ),
        'accept'         => __( 'Accept button', 'hiperlink-consent' ),
        'reject'         => __( 'Reject button', 'hiperlink-consent' ),
        'settings'       => __( 'Settings button', 'hiperlink-consent' ),
        'save'           => __( 'Save button', 'hiperlink-consent' ),
        'necessary'      => __( 'Necessary: name', 'hiperlink-consent' ),
        'necessary_desc' => __( 'Necessary: description', 'hiperlink-consent' ),
        'analytics'      => __( 'Analytics: name', 'hiperlink-consent' ),
        'analytics_desc' => __( 'Analytics: description', 'hiperlink-consent' ),
        'marketing'      => __( 'Marketing: name', 'hiperlink-consent' ),
        'marketing_desc' => __( 'Marketing: description', 'hiperlink-consent' ),
        'privacy'        => __( 'Privacy policy link', 'hiperlink-consent' ),
        'reopen'         => __( 'Shortcode button', 'hiperlink-consent' ),
    );
}

/** One sentence on whether visitors see the banner now. */
function needed_text() {
    if ( \Hiperlink\Consent\google_cmp() ) {
        return __( 'Google\'s consent message asks your visitors, so this banner is never shown.', 'hiperlink-consent' );
    }
    if ( banner_shown_to_visitors() ) {
        return empty( banner_settings()['always'] ) || something_waits() ? __( 'Visitors without a stored choice see the banner.', 'hiperlink-consent' ) : __( 'Visitors without a stored choice see the banner, because it is set to show without a Google tag.', 'hiperlink-consent' );
    }
    return __( 'The banner is not shown yet.', 'hiperlink-consent' );
}

/** Whether a Google tag, the script blocker or the embeds placeholders wait for consent (seen from the dashboard). */
function something_waits() {
    $tag = \Hiperlink\Consent\module_enabled( 'google-tag' ) && function_exists( '\Hiperlink\Consent\GoogleTag\tag_id' ) && '' !== \Hiperlink\Consent\GoogleTag\tag_id();
    return $tag || \Hiperlink\Consent\module_enabled( 'script-blocker' ) || \Hiperlink\Consent\module_enabled( 'embeds' );
}

function banner_shown_to_visitors() {
    return something_waits() || ! empty( banner_settings()['always'] );
}

add_action( 'admin_menu', static function () {
    \Hiperlink\Consent\register_tab( 'banner', __( 'Banner', 'hiperlink-consent' ), __NAMESPACE__ . '\render_tab' );
} );
