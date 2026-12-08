<?php
/** Script blocker module: settings tab under Settings > Consent. Loaded only in the dashboard. */

namespace Hiperlink\Consent\ScriptBlocker;

defined( 'ABSPATH' ) || exit;

/** One piece per line, optionally starting with "analytics:" or "marketing:" (the default); at most 50 lines. */
function sanitize( $input ) {
    $input = is_array( $input ) ? $input : array();
    $extra = array();
    $lines = preg_split( '/\R/', isset( $input['extra_text'] ) ? (string) $input['extra_text'] : '' );
    // A value that is already clean (WordPress sanitizes twice when it adds the option) comes back as piece => category.
    if ( isset( $input['extra'] ) && is_array( $input['extra'] ) ) {
        $lines = array();
        foreach ( $input['extra'] as $piece => $cat ) {
            $lines[] = ( 'analytics' === $cat ? 'analytics: ' : '' ) . $piece;
        }
    }
    foreach ( $lines as $line ) {
        $line = trim( sanitize_text_field( $line ) );
        $cat  = 'marketing';
        if ( preg_match( '/^(analytics|marketing)\s*:\s*(.*)$/i', $line, $m ) ) {
            $cat  = strtolower( $m[1] );
            $line = trim( $m[2] );
        }
        if ( strlen( $line ) >= 4 && count( $extra ) < 50 ) {
            $extra[ substr( $line, 0, 200 ) ] = $cat;
        }
    }
    return array( 'extra' => $extra );
}

function register_settings() {
    register_setting( 'hiperlink_consent_script-blocker', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\Consent\ScriptBlocker\sanitize', 'default' => array() ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $names = array(
        'Meta Pixel'                => 'marketing',
        'TikTok Pixel'              => 'marketing',
        'LinkedIn Insight Tag'      => 'marketing',
        'Pinterest Tag'             => 'marketing',
        'Microsoft Advertising UET' => 'marketing',
        'X (Twitter) Pixel'         => 'marketing',
        'Snap Pixel'                => 'marketing',
        'Reddit Pixel'              => 'marketing',
        'Hotjar'                    => 'analytics',
        'Microsoft Clarity'         => 'analytics',
        'Yandex Metrica'            => 'analytics',
    );
    $labels = array(
        'analytics' => __( 'Analytics', 'hiperlink-consent' ),
        'marketing' => __( 'Marketing', 'hiperlink-consent' ),
    );
    echo '<p>' . esc_html__( 'Scripts of these tools that other plugins or your theme print in the page head or footer wait until the visitor allows their category. Their no-JavaScript pixels are removed, because a visitor without JavaScript cannot give consent.', 'hiperlink-consent' ) . '</p>';
    if ( ! supported() ) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The Script blocker needs WordPress 6.9 or newer, which lets plugins change the finished page. On this site it holds nothing back until WordPress is updated.', 'hiperlink-consent' ) . '</p></div>';
    }
    echo '<ul class="ul-disc">';
    foreach ( $names as $tool => $cat ) {
        echo '<li>' . esc_html( $tool . ': ' . $labels[ $cat ] ) . '</li>';
    }
    echo '</ul>';
    echo '<p><strong>' . esc_html__( 'Limits', 'hiperlink-consent' ) . '</strong></p><ul class="ul-disc">';
    echo '<li>' . esc_html__( 'Only scripts printed in the page head, right after the opening body tag or in the footer are seen. Scripts inside post content, blocks or theme templates are not.', 'hiperlink-consent' ) . '</li>';
    echo '<li>' . esc_html__( 'A plugin that loads a tracker from its own script file is caught only when you add that file below.', 'hiperlink-consent' ) . '</li>';
    echo '<li>' . esc_html__( 'Tags added inside Google Tag Manager are not changed here: use the consent settings of each tag in Tag Manager.', 'hiperlink-consent' ) . '</li>';
    echo '<li>' . esc_html__( 'Embedded videos, maps and other iframes are not blocked here: turn on the Embeds behind consent module for them.', 'hiperlink-consent' ) . ' <a href="' . esc_url( \Hiperlink\Consent\tab_url() ) . '">' . esc_html__( 'Modules', 'hiperlink-consent' ) . '</a></li>';
    echo '<li>' . esc_html__( 'Check your pages after turning this on, in a private window: a script that other code expects may now wait for consent.', 'hiperlink-consent' ) . '</li>';
    echo '</ul>';
    if ( ! \Hiperlink\Consent\module_enabled( 'banner' ) ) {
        echo '<div class="notice notice-warning inline is-dismissible"><p>' . esc_html__( 'The Banner module is off, so blocked scripts never run. Turn the Banner module on.', 'hiperlink-consent' ) . ' <a href="' . esc_url( \Hiperlink\Consent\tab_url() ) . '">' . esc_html__( 'Modules', 'hiperlink-consent' ) . '</a></p></div>';
    }
    $text = '';
    foreach ( settings()['extra'] as $piece => $cat ) {
        $text .= ( 'analytics' === $cat ? 'analytics: ' : '' ) . $piece . "\n";
    }
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_consent_script-blocker' );
    echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row"><label for="hiperlink-consent-extra">' . esc_html__( 'Also block', 'hiperlink-consent' ) . '</label></th><td>';
    echo '<textarea class="large-text code" rows="5" id="hiperlink-consent-extra" name="' . esc_attr( OPTION ) . '[extra_text]" aria-describedby="hiperlink-consent-extra-desc" placeholder="example.com/tracker.js&#10;analytics: stats.example.com">' . esc_textarea( $text ) . '</textarea>';
    echo '<p class="description" id="hiperlink-consent-extra-desc">' . esc_html__( 'One per line: part of a script address or of its code. Such scripts count as marketing; start the line with "analytics:" for analytics.', 'hiperlink-consent' ) . '</p>';
    echo '</td></tr></tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-consent' ) );
    echo '</form>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\Consent\register_tab( 'script-blocker', __( 'Script blocker', 'hiperlink-consent' ), __NAMESPACE__ . '\render_tab' );
} );
