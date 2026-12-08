<?php
function digages_iplocation_get_country_code() {
    // Get user IP
    $ip = digages_iplocation_get_ip();

    // Skip lookup for local/private IPs
    if ( ! $ip || in_array( $ip, [ '127.0.0.1', '::1' ] ) || digages_iplocation_is_private_ip( $ip ) ) {
        return 'Unknown';
    }

    // Use transient to cache result for 1 hour
    $transient_key = 'digages_country_' . md5( $ip );
    $country_code = get_transient( $transient_key );

    if ( false === $country_code ) {
        // Fetch from ip-api.com
        $response = wp_remote_get( "http://ip-api.com/json/{$ip}?fields=countryCode" );

        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            return 'Unknown';
        }

        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        $country_code = ( ! empty( $data['countryCode'] ) ) ? strtoupper( $data['countryCode'] ) : 'Unknown';

        // Cache for 1 hour
        set_transient( $transient_key, $country_code, HOUR_IN_SECONDS );
    }

    return $country_code;
}

// Helper: Get real user IP (handles proxies, Cloudflare, etc.)
function digages_iplocation_get_ip() {
    $headers = [
        'HTTP_CF_IPCOUNTRY',         // Cloudflare
        'HTTP_X_COUNTRY_CODE',       // Some CDNs
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_FORWARDED',
        'HTTP_FORWARDED_FOR',
        'HTTP_FORWARDED',
        'HTTP_CLIENT_IP',
        'REMOTE_ADDR'
    ];

    foreach ( $headers as $header ) {
        if ( ! empty( $_SERVER[ $header ] ) ) {
            $ip_list = explode( ',', $_SERVER[ $header ] );
            $ip = trim( $ip_list[0] );
            if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
                return $ip;
            }
        }
    }

    return ! empty( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : false;
}

// Helper: Check if IP is private/local
function digages_iplocation_is_private_ip( $ip ) {
    return ! filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    );
}

?>