<?php

/**
 * Native Lightweight PayPal REST API Client (Orders v2)
 *
 * Implements direct HTTP calls using WordPress HTTP API (wp_remote_post).
 * Zero external Composer SDK dependencies required.
 *
 * @package Shotgun_Pro_Golf
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class WP_Charity_Golf_PayPal {
    /**
     * Get Base API URL depending on Sandbox / Live mode
     */
    public static function get_api_base_url() : string {
        $settings = get_option( 'shotgun_pro_golf_settings', [] );
        $is_sandbox = !empty( $settings['paypal_sandbox_mode'] ) || !empty( $settings['test_mode'] );
        return ( $is_sandbox ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com' );
    }

    /**
     * Get configured PayPal credentials
     */
    public static function get_credentials() : array {
        $settings = get_option( 'shotgun_pro_golf_settings', [] );
        $is_sandbox = !empty( $settings['paypal_sandbox_mode'] ) || !empty( $settings['test_mode'] );
        $client_id = ( $is_sandbox ? $settings['paypal_sandbox_client_id'] ?? '' : $settings['paypal_live_client_id'] ?? '' );
        $client_secret = ( $is_sandbox ? $settings['paypal_sandbox_secret'] ?? '' : $settings['paypal_live_secret'] ?? '' );
        return [
            'client_id'     => trim( $client_id ),
            'client_secret' => trim( $client_secret ),
            'is_sandbox'    => $is_sandbox,
        ];
    }

    /**
     * Check if PayPal is configured and enabled
     */
    public static function is_enabled() : bool {
        if ( !class_exists( 'Shotgun_Pro_Gate' ) || !Shotgun_Pro_Gate::can_accept_online_payments() ) {
            return false;
        }
        $settings = get_option( 'shotgun_pro_golf_settings', [] );
        if ( empty( $settings['enable_paypal'] ) ) {
            return false;
        }
        $creds = self::get_credentials();
        return !empty( $creds['client_id'] ) && !empty( $creds['client_secret'] );
    }

    /**
     * Obtain OAuth2 Access Token (Cached in WordPress Transient)
     */
    public static function get_access_token() : ?string {
        return null;
    }

    /**
     * Create PayPal Order (Orders v2 API)
     *
     * @param float  $amount      Total price in dollars
     * @param string $currency    3-letter ISO currency (e.g. USD)
     * @param array  $metadata    Registration metadata
     * @return array Response payload with order ID or error
     */
    public static function create_order( float $amount, string $currency, array $metadata = [] ) : array {
        if ( !class_exists( 'Shotgun_Pro_Gate' ) || !Shotgun_Pro_Gate::can_accept_online_payments() ) {
            return [
                'error' => __( 'Online PayPal processing requires Shotgun Golf Pro.', 'shotgun-golf-pro' ),
            ];
        }
        return [
            'error' => __( 'Online PayPal processing requires Shotgun Golf Pro.', 'shotgun-golf-pro' ),
        ];
    }

    /**
     * Capture PayPal Order (Orders v2 API)
     *
     * @param string $order_id PayPal Order ID returned by create_order
     * @return array
     */
    public static function capture_order( string $order_id ) : array {
        if ( !class_exists( 'Shotgun_Pro_Gate' ) || !Shotgun_Pro_Gate::can_accept_online_payments() ) {
            return [
                'error' => __( 'Online PayPal processing requires Shotgun Golf Pro.', 'shotgun-golf-pro' ),
            ];
        }
        return [
            'error' => __( 'Online PayPal processing requires Shotgun Golf Pro.', 'shotgun-golf-pro' ),
        ];
    }

}
