<?php
/**
 * Scan & Pay API Client Functions
 *
 * Provides a procedural wrapper around the ScanAndPay SDK for WooCommerce.
 *
 * @package ScanAndPayWoo
 */

use ScanAndPay\ScanAndPay;
use ScanAndPay\Exceptions\ScanAndPayException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get an instance of the Scan & Pay API client.
 *
 * @return ScanAndPay|WP_Error
 */
function scanpay_woo_get_api_client() {
	static $client = null;

	if ( null !== $client ) {
		return $client;
	}

	$settings = get_option( 'woocommerce_scanpay_settings', array() );
	$api_base = isset( $settings['api_base'] ) ? untrailingslashit( $settings['api_base'] ) : ScanAndPay::DEFAULT_BASE_URL;
	$api_secret = isset( $settings['api_secret'] ) ? trim( $settings['api_secret'] ) : '';
	$merchant_id = isset( $settings['merchant_id'] ) ? trim( $settings['merchant_id'] ) : '';

	if ( empty( $api_secret ) ) {
		return new WP_Error( 'scanpay_config_error', __( 'API secret is not configured.', 'scan-and-pay-woo' ) );
	}

	if ( empty( $merchant_id ) ) {
		return new WP_Error( 'scanpay_config_error', __( 'Merchant ID is not configured.', 'scan-and-pay-woo' ) );
	}

	try {
		$client = new ScanAndPay( $merchant_id, $api_secret, null, $api_base );
	} catch ( \Exception $e ) {
		ScanPay_Logger::error( 'Failed to initialize API client: ' . $e->getMessage() );
		return new WP_Error( 'scanpay_init_error', $e->getMessage() );
	}

	return $client;
}

/**
 * Call Scan & Pay API (Legacy Wrapper).
 *
 * @deprecated 1.2026.115 Use scanpay_woo_get_api_client() instead.
 *
 * @param string $endpoint API endpoint path.
 * @param array  $body     Request body data.
 * @param string $method   HTTP method.
 * @return array|WP_Error Response data or WP_Error on failure.
 */
function scanpay_woo_call_api( $endpoint, $body = array(), $method = 'POST' ) {
	$client = scanpay_woo_get_api_client();
	if ( is_wp_error( $client ) ) {
		return $client;
	}

	$start_time = microtime( true );

	try {
		if ( 'POST' === strtoupper( $method ) ) {
			// Special handling for known endpoints to use SDK methods if possible
			if ( '/createPaymentSession' === $endpoint ) {
				$amount_float = (float) ( $body['amount'] ?? 0 );
				$amount_cents = isset( $body['amountCents'] )
					? (int) $body['amountCents']
					: (int) round( $amount_float * 100 );
				$session = $client->sessions->create(
					$amount_cents,
					(string) ( $body['platformOrderId'] ?? '' ),
					isset( $body['payId'] ) ? (string) $body['payId'] : null,
					(string) ( $body['merchantName'] ?? '' ),
					(string) ( $body['reference'] ?? null ),
					(string) ( $body['source'] ?? 'woocommerce' ),
					(string) ( $body['currency'] ?? 'AUD' )
				);
				$data = $session->raw;
			} else {
				// Fallback for unknown POST endpoints
				// Note: SDK doesn't expose raw POST yet, but we could add it to HttpClient
				// For now, we'll use the HttpClient directly if we need to.
				// But let's assume we only use known endpoints.
				return new WP_Error( 'scanpay_api_error', 'Unsupported endpoint: ' . $endpoint );
			}
		} else {
			if ( '/getPaymentStatus' === $endpoint || 0 === strpos( $endpoint, '/getPaymentStatus' ) ) {
				$session_id = $body['sessionId'] ?? '';
				if ( empty( $session_id ) && false !== strpos( $endpoint, 'sessionId=' ) ) {
					parse_str( parse_url( $endpoint, PHP_URL_QUERY ), $query );
					$session_id = $query['sessionId'] ?? '';
				}
				$session = $client->sessions->retrieve( $session_id );
				$data = $session->raw;
			} elseif ( '/ping' === $endpoint ) {
				$success = $client->ping();
				$data = array( 'success' => $success );
			} else {
				return new WP_Error( 'scanpay_api_error', 'Unsupported endpoint: ' . $endpoint );
			}
		}

		$elapsed_time = round( ( microtime( true ) - $start_time ) * 1000, 2 );

		// Log API call.
		ScanPay_Logger::api_call(
			$endpoint,
			$method,
			array(
				'status_code' => 200,
				'response'    => $data,
				'elapsed_ms'  => $elapsed_time,
			),
			false
		);

		return $data;

	} catch ( ScanAndPayException $e ) {
		$elapsed_time = round( ( microtime( true ) - $start_time ) * 1000, 2 );
		ScanPay_Logger::error(
			sprintf( 'API %s %s failed: %s', $method, $endpoint, $e->getMessage() ),
			array( 'elapsed_ms' => $elapsed_time )
		);
		return new WP_Error( 'scanpay_api_error', $e->getMessage() );
	} catch ( \Exception $e ) {
		return new WP_Error( 'scanpay_api_error', $e->getMessage() );
	}
}

/**
 * Get payment status.
 *
 * @param string $payment_session_id Payment session ID.
 * @return array|WP_Error Payment status data or WP_Error.
 */
function scanpay_woo_get_payment_status( $payment_session_id ) {
	return scanpay_woo_call_api(
		'/getPaymentStatus',
		array( 'sessionId' => $payment_session_id ),
		'GET'
	);
}

/**
 * Test connection.
 *
 * @return array|WP_Error Ping response or WP_Error.
 */
function scanpay_woo_test_connection() {
	return scanpay_woo_call_api( '/ping', array(), 'GET' );
}
