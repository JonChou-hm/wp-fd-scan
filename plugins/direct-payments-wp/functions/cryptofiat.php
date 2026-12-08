<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
function digages_dp_crypto_get_price( $crypto_id, $fiat, $fiat_amount ) {
    $time = gmdate("His");
    $url = sprintf(
        'https://app.digages.com/api/cryptofiatrate.php?symbol=%s&vs_currency=%s&v='.$time,
        rawurlencode( $crypto_id ),
        rawurlencode( $fiat )
    );

    //error_log( 'Fetching crypto price from: ' . $url );
    //error_log($crypto_id . ' ' . $fiat . ' ' . $fiat_amount);
    //error_log('Fetching crypto price from: ' . $url);

    $response = wp_remote_get( $url, array( 'timeout' => 10 ) );

    if ( is_wp_error( $response ) ) {
        return false;
    }

    $data = json_decode( wp_remote_retrieve_body( $response ), true );

    //error_log('Response data: ' . print_r($data, true)); 

    if ( ! empty( $data[ strtolower($crypto_id) ][ strtolower( $fiat ) ] ) ) {
    $price = floatval( $data[ strtolower($crypto_id) ][ strtolower( $fiat ) ] );
    //error_log('Looking for key: ' . strtolower($crypto_id));
//error_log('Price found: ' . $data[strtolower($crypto_id)][strtolower($fiat)]);
    //error_log('Price: ' . $price);
    if ( $price > 0 ) {
        return $fiat_amount / $price; // crypto amount
    }
}

    return false;
}
?> 