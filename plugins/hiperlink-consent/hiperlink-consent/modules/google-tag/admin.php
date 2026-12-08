<?php
/** Google tag module: settings tab under Settings > Consent. Loaded only in the dashboard. */

namespace Hiperlink\Consent\GoogleTag;

defined( 'ABSPATH' ) || exit;

function sanitize( $input ) {
    $input = is_array( $input ) ? $input : array();
    $raw   = isset( $input['id'] ) ? sanitize_text_field( (string) $input['id'] ) : '';
    $id    = clean_id( $raw );
    if ( is_universal_analytics( $raw ) ) {
        add_settings_error( OPTION, 'ua', ua_notice() );
        $id = clean_id( settings()['id'] );
    } elseif ( '' !== $raw && '' === $id ) {
        add_settings_error( OPTION, 'id', __( 'That is not a Google tag ID. Use a GA4 measurement ID such as G-ABC123DEF4 or a Tag Manager container ID such as GTM-ABC1234.', 'hiperlink-consent' ) );
        $id = clean_id( settings()['id'] );
    }
    $list  = isset( $input['extra'] ) ? sanitize_text_field( (string) $input['extra'] ) : '';
    $extra = parse_extra( $list );
    $given = array_unique( array_map( __NAMESPACE__ . '\clean_id', preg_split( '/[\s,;]+/', $list, -1, PREG_SPLIT_NO_EMPTY ) ) );
    if ( count( $given ) > count( $extra ) ) {
        /* translators: %d: how many extra IDs are allowed */
        add_settings_error( OPTION, 'extra', sprintf( __( 'Some extra IDs were left out. Only Google Ads (AW-…), GA4 (G-…) and Google tag (GT-…) IDs fit there, at most %d, and no Tag Manager container.', 'hiperlink-consent' ), MAX_EXTRA ) );
    }
    if ( '' === $id && $extra ) {
        $id = array_shift( $extra );
    }
    return array(
        'id'          => $id,
        'extra'       => implode( ' ', array_diff( $extra, array( $id ) ) ),
        'mode'        => isset( $input['mode'] ) && 'advanced' === $input['mode'] ? 'advanced' : 'basic',
        'skip_admins' => empty( $input['skip_admins'] ) ? 0 : 1,
    );
}

/** A Universal Analytics property ID (UA-12345678-1). */
function is_universal_analytics( $id ) {
    return (bool) preg_match( '/^UA-\d{4,12}-\d{1,4}$/i', trim( (string) $id ) );
}

function ua_notice() {
    return __( 'UA- IDs belong to Universal Analytics, which Google switched off in July 2023 (July 2024 for Analytics 360): such a tag sends nothing any more and can be removed from your site. This plugin adds Google Analytics 4: enter your GA4 measurement ID (G-…) instead.', 'hiperlink-consent' );
}

function register_settings() {
    register_setting( 'hiperlink_consent_google-tag', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\Consent\GoogleTag\sanitize', 'default' => array() ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

/*
 * Moving from Site Kit by Google or Rank Math. Their settings are only read, never changed. Site Kit 1.191.0: the
 * analytics module keeps its IDs in googlesitekit_analytics-4_settings (measurementID, googleTagID, useSnippet), Tag
 * Manager in googlesitekit_tagmanager_settings (containerID, useSnippet), Ads in googlesitekit_ads_settings
 * (conversionID; paxConversionID wins when both are set); the modules that are on are in googlesitekit_active_modules.
 * Rank Math 1.0.282: rank_math_google_analytic_options (measurement_id, property_id, install_code as 'on'/'off', true
 * or 1), printed only when 'analytics' is in rank_math_modules, without waiting for consent (checked on a test site).
 */

/** Tag IDs Site Kit has stored: id => array( label, whether Site Kit itself places that tag ). */
function site_kit_ids() {
    if ( ! defined( 'GOOGLESITEKIT_VERSION' ) ) {
        return array();
    }
    $active = (array) get_option( 'googlesitekit_active_modules', array() );
    $ga4    = (array) get_option( 'googlesitekit_analytics-4_settings', array() );
    $gtm    = (array) get_option( 'googlesitekit_tagmanager_settings', array() );
    $ids    = array();
    $places = in_array( 'analytics-4', $active, true ) && ! empty( $ga4['useSnippet'] );
    foreach ( array( 'measurementID' => __( 'GA4 measurement ID', 'hiperlink-consent' ), 'googleTagID' => __( 'Google tag ID', 'hiperlink-consent' ) ) as $key => $label ) {
        $id = clean_id( $ga4[ $key ] ?? '' );
        if ( '' !== $id && ! isset( $ids[ $id ] ) ) {
            $ids[ $id ] = array( $label, $places );
        }
    }
    $id = clean_id( $gtm['containerID'] ?? '' );
    if ( '' !== $id && is_gtm( $id ) ) {
        $ids[ $id ] = array( __( 'Tag Manager container', 'hiperlink-consent' ), in_array( 'tagmanager', $active, true ) && ! empty( $gtm['useSnippet'] ) );
    }
    $ads = (array) get_option( 'googlesitekit_ads_settings', array() );
    foreach ( array( 'paxConversionID', 'conversionID' ) as $key ) {
        $raw = trim( (string) ( $ads[ $key ] ?? '' ) );
        $id  = clean_id( ctype_digit( $raw ) ? 'AW-' . $raw : $raw );
        if ( 0 === strpos( $id, 'AW-' ) && ! isset( $ids[ $id ] ) ) {
            $ids[ $id ] = array( __( 'Google Ads conversion ID', 'hiperlink-consent' ), in_array( 'ads', $active, true ) );
            break;
        }
    }
    return $ids;
}

/** The GA4 ID Rank Math's Analytics module has stored: id => array( label, whether Rank Math prints it ). */
function rank_math_ids() {
    if ( ! defined( 'RANK_MATH_VERSION' ) ) {
        return array();
    }
    $o  = (array) get_option( 'rank_math_google_analytic_options', array() );
    $id = clean_id( $o['measurement_id'] ?? '' );
    if ( '' === $id || is_gtm( $id ) ) {
        return array();
    }
    $on     = in_array( $o['install_code'] ?? false, array( true, 1, '1', 'on', 'true' ), true );
    // Rank Math prints nothing without a stored GA4 property either (GTag::get( 'property_id' )).
    $places = $on && ! empty( $o['property_id'] ) && in_array( 'analytics', (array) get_option( 'rank_math_modules', array() ), true );
    return array( $id => array( __( 'GA4 measurement ID', 'hiperlink-consent' ), $places ) );
}

/** Whether an ID is one of those stored by Site Kit or Rank Math (the only ones the buttons accept). */
function known_id( $id ) {
    return isset( site_kit_ids()[ $id ] ) || isset( rank_math_ids()[ $id ] );
}

/**
 * Settings after taking one more ID: the main ID when there is none or it is a container (a container takes the
 * main place and a gtag ID moves to the extra ones); otherwise one more extra ID.
 */
function with_id( $s, $id ) {
    $main  = clean_id( $s['id'] );
    $extra = parse_extra( $s['extra'] );
    if ( '' === $main ) {
        $main = $id;
    } elseif ( is_gtm( $id ) ) {
        if ( ! is_gtm( $main ) ) {
            array_unshift( $extra, $main );
        }
        $main = $id;
    } elseif ( $id !== $main ) {
        $extra[] = $id;
    }
    $extra = array_diff( parse_extra( implode( ' ', $extra ) ), array( $main ) );
    return array_merge( $s, array( 'id' => $main, 'extra' => implode( ' ', $extra ) ) );
}

/** One row per ID found elsewhere, with a button to use it here. */
function render_found_ids( $ids, $places_text, $not_places_text ) {
    $main  = tag_id();
    $extra = extra_ids();
    echo '<ul>';
    foreach ( $ids as $id => $info ) {
        echo '<li><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'hiperlink_consent_site_kit' );
        echo '<input type="hidden" name="action" value="hiperlink_consent_site_kit"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
        echo esc_html( $info[0] ) . ': <code>' . esc_html( $id ) . '</code> ';
        echo esc_html( $info[1] ? $places_text : $not_places_text ) . ' ';
        if ( $main === $id || in_array( $id, $extra, true ) ) {
            echo '<strong>' . esc_html__( 'In use here.', 'hiperlink-consent' ) . '</strong>';
        } elseif ( '' === $main || is_gtm( $id ) ) {
            echo '<button type="submit" class="button button-small">' . esc_html__( 'Use this ID', 'hiperlink-consent' ) . '</button>';
        } else {
            echo '<button type="submit" class="button button-small">' . esc_html__( 'Add this ID', 'hiperlink-consent' ) . '</button>';
        }
        echo '</form></li>';
    }
    echo '</ul>';
}

/** Rank Math's Analytics module prints its own GA4 tag, which does not wait for consent. */
function render_rank_math() {
    $ids = rank_math_ids();
    if ( ! $ids ) {
        return;
    }
    $places = (bool) array_filter( array_column( $ids, 1 ) );
    echo '<div class="notice ' . ( $places ? 'notice-warning' : 'notice-info' ) . ' inline is-dismissible"><p><strong>' . esc_html__( 'Moving from Rank Math Analytics', 'hiperlink-consent' ) . '</strong></p>';
    render_found_ids( $ids, __( '(Rank Math places this tag, without waiting for consent)', 'hiperlink-consent' ), __( '(Rank Math does not place this tag)', 'hiperlink-consent' ) );
    if ( $places ) {
        echo '<p>' . esc_html__( 'Then, in Rank Math, turn off Install analytics code under General Settings > Analytics, so the tag is not printed twice and nothing reaches Google before consent. Your Rank Math reports keep working.', 'hiperlink-consent' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=rank-math-options-general' ) ) . '">' . esc_html__( 'Rank Math settings', 'hiperlink-consent' ) . '</a></p>';
    }
    echo '</div>';
}

/** The IDs found in Site Kit, a button to use each, and what to switch off there so the tag is not printed twice. */
function render_site_kit() {
    if ( ! defined( 'GOOGLESITEKIT_VERSION' ) ) {
        return;
    }
    $ids = site_kit_ids();
    echo '<div class="notice notice-warning inline is-dismissible"><p><strong>' . esc_html__( 'Moving from Site Kit by Google', 'hiperlink-consent' ) . '</strong></p>';
    if ( ! $ids ) {
        echo '<p>' . esc_html__( 'Site Kit is active, but it has no Google Analytics or Tag Manager ID stored.', 'hiperlink-consent' ) . '</p>';
    } else {
        render_found_ids( $ids, __( '(Site Kit places this tag)', 'hiperlink-consent' ), __( '(Site Kit does not place this tag)', 'hiperlink-consent' ) );
    }
    echo '<p>' . esc_html__( 'So the tag is not printed twice, then do one of these in Site Kit (this plugin does not change Site Kit):', 'hiperlink-consent' ) . '</p><ol>';
    echo '<li>' . esc_html__( 'Deactivate Site Kit, if you used it only to add the tag. Your reports stay in Google Analytics.', 'hiperlink-consent' ) . ' <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Plugins', 'hiperlink-consent' ) . '</a></li>';
    echo '<li>' . esc_html__( 'Or keep it for its dashboard: in its settings, edit Analytics, Tag Manager and Ads and turn off placing the code, and turn off its consent mode.', 'hiperlink-consent' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=googlesitekit-settings' ) ) . '">' . esc_html__( 'Site Kit settings', 'hiperlink-consent' ) . '</a></li>';
    echo '</ol><p>' . esc_html__( 'Then open your site in a private window and check that the page source has the Google tag only once.', 'hiperlink-consent' ) . '</p></div>';
}

/** One click copies an ID from Site Kit or Rank Math into this module; only IDs one of them has stored are accepted. */
function use_site_kit_id() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-consent' ), '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'hiperlink_consent_site_kit' );
    $id = isset( $_POST['id'] ) ? clean_id( sanitize_text_field( wp_unslash( $_POST['id'] ) ) ) : '';
    if ( '' !== $id && known_id( $id ) ) {
        update_option( OPTION, with_id( settings(), $id ) );
    }
    wp_safe_redirect( \Hiperlink\Consent\tab_url( 'google-tag' ) );
    exit;
}
add_action( 'admin_post_hiperlink_consent_site_kit', __NAMESPACE__ . '\use_site_kit_id' );

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $s  = settings();
    $id = tag_id();
    if ( is_universal_analytics( $s['id'] ) ) {
        echo '<div class="notice notice-warning inline is-dismissible"><p>' . esc_html( ua_notice() ) . '</p></div>';
    }
    if ( '' === $id ) {
        echo '<p>' . esc_html__( 'No tag ID yet, so nothing is added to your pages.', 'hiperlink-consent' ) . '</p>';
    } elseif ( is_gtm( $id ) ) {
        /* translators: %s: Google Tag Manager container ID */
        echo '<p>' . esc_html( sprintf( __( 'Google Tag Manager container %s is added to every page, after the consent defaults.', 'hiperlink-consent' ), $id ) ) . '</p>';
    } else {
        /* translators: %s: Google tag ID */
        echo '<p>' . esc_html( sprintf( __( 'Google tag %s is added to every page, after the consent defaults.', 'hiperlink-consent' ), $id ) ) . '</p>';
    }
    $extra = extra_ids();
    if ( '' !== $id && $extra ) {
        /* translators: %s: Google tag IDs separated by commas */
        echo '<p>' . esc_html( sprintf( __( 'Also sent with the same Google tag: %s.', 'hiperlink-consent' ), implode( ', ', $extra ) ) ) . '</p>';
    }
    render_site_kit();
    render_rank_math();
    if ( ! \Hiperlink\Consent\module_enabled( 'banner' ) ) {
        echo '<div class="notice notice-info inline is-dismissible"><p>' . esc_html__( 'The Banner module is off, so visitors cannot change the denied defaults here. Another consent tool must send the update, and basic mode never loads the tag.', 'hiperlink-consent' ) . ' <a href="' . esc_url( \Hiperlink\Consent\tab_url() ) . '">' . esc_html__( 'Modules', 'hiperlink-consent' ) . '</a></p></div>';
    }
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_consent_google-tag' );
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row"><label for="hiperlink-consent-id">' . esc_html__( 'Tag ID', 'hiperlink-consent' ) . '</label></th><td>';
    echo '<input type="text" class="regular-text code" id="hiperlink-consent-id" name="' . esc_attr( OPTION ) . '[id]" value="' . esc_attr( $s['id'] ) . '" placeholder="G-XXXXXXXXXX" aria-describedby="hiperlink-consent-id-desc">';
    echo '<p class="description" id="hiperlink-consent-id-desc">' . esc_html__( 'Your GA4 measurement ID (G-…, under Admin > Data streams in Google Analytics) or your Tag Manager container ID (GTM-…). Leave it empty to add no tag.', 'hiperlink-consent' ) . '</p>';
    echo '</td></tr>';
    echo '<tr><th scope="row"><label for="hiperlink-consent-extra">' . esc_html__( 'More Google tag IDs', 'hiperlink-consent' ) . '</label></th><td>';
    echo '<input type="text" class="regular-text code" id="hiperlink-consent-extra" name="' . esc_attr( OPTION ) . '[extra]" value="' . esc_attr( $s['extra'] ) . '" placeholder="AW-123456789" aria-describedby="hiperlink-consent-extra-desc">';
    echo '<p class="description" id="hiperlink-consent-extra-desc">' . esc_html__( 'Optional: a Google Ads conversion ID (AW-…) or another GA4 stream (G-…), separated by spaces. They load with the same Google tag and wait for the same consent. Leave out IDs your Tag Manager container already loads.', 'hiperlink-consent' ) . '</p>';
    echo '</td></tr>';
    echo '<tr><th scope="row" id="hiperlink-consent-mode-label">' . esc_html__( 'Consent mode', 'hiperlink-consent' ) . '</th><td><fieldset aria-labelledby="hiperlink-consent-mode-label">';
    $modes = array(
        'basic'    => array( __( 'Basic (stricter, default: nothing reaches Google before consent)', 'hiperlink-consent' ), __( 'The Google tag does not load at all until the visitor allows analytics or marketing, so nothing reaches Google before that, and visitors who reject are not counted.', 'hiperlink-consent' ) ),
        'advanced' => array( __( 'Advanced (keeps Google\'s modelling of visits from people who said no)', 'hiperlink-consent' ), __( 'The Google tag loads on every page and, until the visitor agrees, sends only cookieless pings that Google uses to model the missing visits.', 'hiperlink-consent' ) ),
    );
    foreach ( $modes as $mode => $text ) {
        echo '<p><label><input type="radio" name="' . esc_attr( OPTION ) . '[mode]" value="' . esc_attr( $mode ) . '"' . checked( $s['mode'], $mode, false ) . '> <strong>' . esc_html( $text[0] ) . '</strong></label><br><span class="description">' . esc_html( $text[1] ) . '</span></p>';
    }
    echo '</fieldset></td></tr>';
    echo '<tr><th scope="row">' . esc_html__( 'Administrators', 'hiperlink-consent' ) . '</th><td>';
    echo '<label><input type="checkbox" name="' . esc_attr( OPTION ) . '[skip_admins]" value="1"' . checked( ! empty( $s['skip_admins'] ), true, false ) . ' aria-describedby="hiperlink-consent-admins-desc"> ' . esc_html__( 'No tag for logged-in administrators', 'hiperlink-consent' ) . '</label>';
    echo '<p class="description" id="hiperlink-consent-admins-desc">' . esc_html__( 'Your own visits are not measured. To see the tag, open the site in a private window; to see the banner, use Preview banner on the Banner tab.', 'hiperlink-consent' ) . '</p>';
    echo '</td></tr>';
    echo '</tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-consent' ) );
    echo '</form>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\Consent\register_tab( 'google-tag', __( 'Google tag', 'hiperlink-consent' ), __NAMESPACE__ . '\render_tab' );
} );
