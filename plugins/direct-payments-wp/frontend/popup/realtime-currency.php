<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
// Simple AJAX handler to check currency availability
function digages_dp_check_currency_availability() {
 
   // check_ajax_referer( 'digages_dp_send_p2p_confirmation', 'nonce' );

$selected_currency = '';
if ( isset( $_POST['currency'] ) ) {
    $selected_currency = sanitize_text_field( wp_unslash( $_POST['currency'] ) );
} 

    // Get data from WordPress options
    $bankTransfers = get_option('digages_dp_direct_bank_accounts', []);
    $mobileMoney = get_option('digages_dp_direct_mobile_accounts', []);
    $cryptoMoney = get_option('digages_dp_direct_crypto_accounts', []);
    $p2pPayments = get_option('digages_dp_direct_p2p_accounts', []);
    
    // Get currency rates and calculate exchange rate
    $currency_rates = get_option('digages_dp_currency_rates', []); 
    $exchange_rate = digages_dp_get_currency_exchange_rate($selected_currency, $currency_rates);
    $decimals = digages_dp_get_currency_decimals($selected_currency, $currency_rates); 
    
    // Check each payment method separately
    $availability = array(
        'bank' => digages_dp_check_currency_in_method($selected_currency, $bankTransfers, 'bank_currency'),
        'mobile' => digages_dp_check_currency_in_method($selected_currency, $mobileMoney, 'mobile_currency'),
        'crypto' => digages_dp_check_currency_in_method($selected_currency, $cryptoMoney, 'crypto_currency'),
        'p2p' => digages_dp_check_currency_in_method($selected_currency, $p2pPayments, 'p2p_currency'),
        'selected_currency' => $selected_currency,
        'exchange_rate' => $exchange_rate,
        'decimals' => $decimals, 
    );
    
    // Return the response
    wp_send_json_success($availability);
}

// Helper function to get exchange rate for selected currency
function digages_dp_get_currency_exchange_rate($selected_currency, $currency_rates) {
    // Default rate if currency not found
    $default_rate = 1.0;
    
    if (!is_array($currency_rates) || empty($currency_rates)) {
        return $default_rate;
    }
    
    if (isset($currency_rates[$selected_currency]['rate'])) {
        return floatval($currency_rates[$selected_currency]['rate']);
    }
    
    return $default_rate;
}

// Helper function to get currency decimals
function digages_dp_get_currency_decimals($selected_currency, $currency_rates) {
    // Default decimals
    $default_decimals = 2;
    
    if (!is_array($currency_rates) || empty($currency_rates)) {
        return $default_decimals;
    }
    
    if (isset($currency_rates[$selected_currency]['decimals'])) {
        return intval($currency_rates[$selected_currency]['decimals']);
    }
    
    return $default_decimals;
}

// Helper function to check if currency exists in a specific payment method
function digages_dp_check_currency_in_method($currency, $paymentMethods, $currencyField) {
    if (!is_array($paymentMethods) || empty($paymentMethods)) {
        return false;
    }
    
    foreach ($paymentMethods as $method) {
        if (isset($method[$currencyField]) && $method[$currencyField] === $currency) {
            return true;
        }
    }
    return false;
}

// Hook the AJAX actions
add_action('wp_ajax_digages_dp_check_currency_availability', 'digages_dp_check_currency_availability');
add_action('wp_ajax_nopriv_digages_dp_check_currency_availability', 'digages_dp_check_currency_availability');
?>