<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
/**
 * Get cryptocurrency name from CoinGecko coin ID.
 *
 * @param string $id CoinGecko ID (e.g., bitcoin, ethereum).
 * @return string|WP_Error Cryptocurrency name (e.g., "Bitcoin", "Ethereum") or WP_Error on failure.
 */
function digages_dp_get_crypto_name_by_id( $id ) {
    $id = strtolower( trim( $id ) );

    // Get cached coin list
    $cryptos = digages_dp_get_all_cryptocurrencies();
    if ( is_wp_error( $cryptos ) ) {
        return $cryptos;
    }

    // Find the matching name
    foreach ( $cryptos as $crypto ) {
        if ( strtolower( $crypto->id ) === $id ) {
            return $crypto->name; // e.g., 'Bitcoin'
        }
    }

    return new WP_Error( 'not_found', __( 'Cryptocurrency ID not found.', 'direct-payments-wp' ) );
}
?>