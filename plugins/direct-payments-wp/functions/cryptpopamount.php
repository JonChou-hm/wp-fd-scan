<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
/**
 * Digages Crypto Calculator - Simple PHP Handler
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Enqueue scripts
 */
function digages_dp_crypto_enqueue_scripts() {
    wp_enqueue_script('jquery');
    
    // wp_enqueue_script(
    //     'digages_dp-crypto-calculator',
    //     plugin_dir_url(__FILE__) . '../frontend/cryptpopamounts.js',
    //     array('jquery'),
    //     time(),
    //     true
    // );
    
$convertoptiondb = get_option( 'digages_dp_crypto_transfer_convert' );

if ($convertoptiondb =='yes' ) {
    wp_enqueue_script(
        'digages-crypto-calculatorr',
        plugin_dir_url(__FILE__) . '../frontend/popup/cryptpopamountt.js',
        array('jquery'),
        time(),
        true
    );
    // Value exists
} else {
}


    

    // Get site currency 
    $site_currency = get_option('digages_direct_payments_currencies', 'usd'); // Ensure default is 'usd'

    wp_localize_script('digages-crypto-calculatorr', 'digages_crypto_ajax', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('digages_crypto_nonce'),
        'site_currency' => $site_currency
    ));
}
add_action('wp_enqueue_scripts', 'digages_dp_crypto_enqueue_scripts');

/**
 * AJAX handler
 */
function digages_dp_crypto_get_price_ajax() {
    error_log('Digages Crypto AJAX called');
 
    check_ajax_referer( 'digages_crypto_nonce', 'nonce' );
    
    // Get and sanitize data
    $cryptocurrency = isset($_POST['cryptocurrency']) ? sanitize_text_field(wp_unslash($_POST['cryptocurrency'])) : '';
    $currency = isset($_POST['currency']) ? sanitize_text_field(wp_unslash($_POST['currency'])) : 'usd';
    $amount = isset($_POST['amount']) ? floatval(wp_unslash($_POST['amount'])) : 0;

    error_log('Crypto: ' . $cryptocurrency . ', Currency: ' . $currency . ', Amount: ' . $amount); 
    
    // Validate inputs
    if (empty($cryptocurrency) || $amount <= 0) {
        //error_log('Invalid input data');
        wp_send_json_error('Invalid input');
        return;
    }

    // Call your existing function
    $result = digages_dp_crypto_get_price($cryptocurrency, $currency, $amount);
    error_log('Function result: ' . $result);

    if ($result !== false) {
        wp_send_json_success(array('result' => $result));
    } else {
        wp_send_json_error('Unable to get price');
    }
}
add_action('wp_ajax_digages_dp_crypto_get_price_ajax', 'digages_dp_crypto_get_price_ajax');
add_action('wp_ajax_nopriv_digages_dp_crypto_get_price_ajax', 'digages_dp_crypto_get_price_ajax');
?>