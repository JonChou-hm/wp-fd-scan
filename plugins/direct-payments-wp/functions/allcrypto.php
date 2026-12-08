<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
/**
 * Get list of all cryptocurrencies from CoinGecko.
 *
 * @return array|WP_Error Array of cryptocurrencies or WP_Error on failure.
 */
function digages_dp_get_all_cryptocurrencies() {
    $transient_key = 'digages_dp_crypto_list';
    $cryptos = get_transient( $transient_key );

    // Return cached data if available
    if ( false !== $cryptos ) {
        return $cryptos;
    }
    
    
    $digages_crypdetails = plugins_url('../assets/json/crypto_details.json', __FILE__);  


    // Fetch from CoinGecko API
    $time = gmdate("His");
    $response = wp_remote_get( $digages_crypdetails.'?v='.$time, array(
        'timeout' => 200,
    ) );

    if ( is_wp_error( $response ) ) {
        return $response;
    }

    $body = wp_remote_retrieve_body( $response );
    $data = json_decode( $body );

    if ( ! is_array( $data ) || empty( $data ) ) {
        return new WP_Error( 'no_data', __( 'No cryptocurrency data found.', 'direct-payments-wp' ) );
    }

    // Cache for 24 hours
    set_transient( $transient_key, $data, DAY_IN_SECONDS );

    return $data;
}
?>