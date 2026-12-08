<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function digages_dp_display_enabled_payment_methods() {
    $options = get_option( 'digages_direct_payments_settings' );

    if ( is_array( $options ) && ! empty( $options ) ) {
        include_once plugin_dir_path( __FILE__ ) . 'step1.php';
        include_once plugin_dir_path( __FILE__ ) . 'step2.php';
        include_once plugin_dir_path( __FILE__ ) . 'step3.php';
        include_once plugin_dir_path( __FILE__ ) . 'step4.php';
    } else {
        echo '<h3>Direct WP Payments is disabled.</h3>';
    }
}

function digages_enqueue_scriptsdp() {
    global $post;

    if (
        ! is_a( $post, 'WP_Post' ) ||
        ! has_shortcode( $post->post_content, 'digagesdp_form' )
    ) {
        return;
    }

    $popconvertoptiondb         = get_option( 'digages_dp_crypto_transfer_convert' );
    $digagespopcyp              = ( 'yes' === $popconvertoptiondb ) ? 'yes' : 'no';
    $total_amount               = digages_wp_payment_session( 'amount' );
    $currency                   = digages_wp_payment_session( 'currency' );
    $popup_js                   = plugin_dir_path( __FILE__ ) . 'pop.js';
    $country_js                 = plugin_dir_path( __FILE__ ) . 'country.js';
    $countrya_js                = plugin_dir_path( __FILE__ ) . 'countrya.js';
    $qrcode_js                  = plugin_dir_path( __FILE__ ) . 'qrcode.js';
    $qrcode2_js                 = plugin_dir_path( __FILE__ ) . 'qrcode2.js';
    $use_dynamic_country_script = ( '1' === (string) get_option( 'digages_dp_currency_conversion' ) );
    $country_script_path        = $use_dynamic_country_script ? 'country.js' : 'countrya.js';
    $country_script_file        = $use_dynamic_country_script ? $country_js : $countrya_js;

    wp_enqueue_script(
        'digages-qrcode-script',
        plugin_dir_url( __FILE__ ) . 'qrcode.js',
        array( 'jquery' ),
        file_exists( $qrcode_js ) ? filemtime( $qrcode_js ) : time(),
        true
    );

    wp_enqueue_script(
        'digages-qrcode-scripte',
        plugin_dir_url( __FILE__ ) . 'qrcode2.js',
        array( 'jquery' ),
        file_exists( $qrcode2_js ) ? filemtime( $qrcode2_js ) : time(),
        true
    );

    wp_enqueue_script(
        'digages-pop-script-dp',
        plugin_dir_url( __FILE__ ) . 'pop.js',
        array( 'jquery' ),
        file_exists( $popup_js ) ? filemtime( $popup_js ) : time(),
        true
    );

    wp_localize_script(
        'digages-pop-script-dp',
        'digagesPopupVars',
        array(
            'ajaxurl'       => admin_url( 'admin-ajax.php' ),
            'site_url'      => site_url(),
            'digagespopcyp' => $digagespopcyp,
            'nonce'         => wp_create_nonce( 'digages_dp_send_p2p_confirmation' ),
        )
    );

    wp_enqueue_script(
        'digages-country-script',
        plugin_dir_url( __FILE__ ) . $country_script_path,
        array( 'jquery' ),
        file_exists( $country_script_file ) ? filemtime( $country_script_file ) : time(),
        true
    );

    wp_localize_script(
        'digages-country-script',
        'digagesCountryVars',
        array(
            'ajaxurl'  => admin_url( 'admin-ajax.php' ),
            'site_url' => site_url(),
            'amount'   => $total_amount,
            'currency' => $currency,
            'nonce'    => wp_create_nonce( 'digages_dp_send_p2p_confirmation' ),
        )
    );

    wp_localize_script(
        'digages-pop-script-dp',
        'digagesData',
        array(
            'dtumamount' => $total_amount,
        )
    );

    wp_localize_script(
        'digages-country-script',
        'digagescountryData',
        array(
            'dtumamount' => $total_amount,
        )
    );
}

add_action( 'wp_enqueue_scripts', 'digages_enqueue_scriptsdp' );
