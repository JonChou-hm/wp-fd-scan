<?php
/**
 * Scan & Pay Webhook Controller
 *
 * Handles incoming payment confirmation webhooks from the Scan & Pay service.
 *
 * @package ScanAndPayWoo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Webhook REST API controller.
 */
class ScanPay_Webhook_Controller {

	/**
	 * Maximum allowed timestamp skew in seconds (5 minutes).
	 */
	const MAX_TIMESTAMP_SKEW = 300;

	/**
	 * Maximum allowed amount variance (1% or $0.01, whichever is greater).
	 */
	const AMOUNT_VARIANCE_PERCENT = 0.01;
	const AMOUNT_VARIANCE_MIN = 0.01;

	/**
	 * Register REST API routes.
	 */
	public static function register_routes() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
	}

	/**
	 * Register REST routes callback.
	 */
	public static function register_rest_routes() {
		register_rest_route(
			'scanpay/v1',
			'/payment-confirmed',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_payment_confirmed' ),
				'permission_callback' => '__return_true', // Validation done via signature.
			)
		);
	}

	/**
	 * Handle payment confirmation webhook.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response Response object.
	 */
	public static function handle_payment_confirmed( WP_REST_Request $request ) {
		$raw_body = $request->get_body();
		$signature = $request->get_header( 'x-scanpay-signature' );

		if ( empty( $raw_body ) || empty( $signature ) ) {
			ScanPay_Logger::webhook( 'payment_confirmed_rejected', array( 'reason' => 'missing_body_or_signature' ) );
			return new WP_REST_Response( array( 'error' => 'Missing body or signature' ), 400 );
		}

		$secret = self::get_webhook_secret();
		if ( empty( $secret ) ) {
			ScanPay_Logger::error( 'Webhook secret not configured' );
			return new WP_REST_Response( array( 'error' => 'Webhook secret not configured' ), 500 );
		}

		try {
			// Use SDK to verify webhook.
			$verifier = new \ScanAndPay\WebhookVerifier( $secret );
			$event    = $verifier->verify( $signature, $raw_body );
		} catch ( \ScanAndPay\Exceptions\WebhookSignatureException $e ) {
			ScanPay_Logger::warning( 'Webhook verification failed: ' . $e->getMessage(), array( 'ip' => self::get_client_ip() ) );
			return new WP_REST_Response( array( 'error' => $e->getMessage() ), 401 );
		} catch ( \Exception $e ) {
			ScanPay_Logger::error( 'Webhook processing error: ' . $e->getMessage() );
			return new WP_REST_Response( array( 'error' => 'Internal server error' ), 500 );
		}

		$order_id = absint( $event->orderId );
		$order    = wc_get_order( $order_id );

		if ( ! $order ) {
			ScanPay_Logger::webhook( 'payment_confirmed_rejected', array( 'reason' => 'order_not_found', 'order_id' => $order_id ) );
			return new WP_REST_Response( array( 'error' => 'Order not found' ), 404 );
		}

		// Verify payment method.
		if ( 'scanpay' !== $order->get_payment_method() ) {
			ScanPay_Logger::warning( 'Webhook rejected: wrong payment method', array( 'order_id' => $order_id ) );
			return new WP_REST_Response( array( 'error' => 'Invalid payment method' ), 400 );
		}

		// Verify session ID matches.
		$expected_session = $order->get_meta( '_scanpay_session_id', true );
		if ( $expected_session && $expected_session !== $event->paymentSessionId ) {
			ScanPay_Logger::warning( 'Webhook session mismatch', array( 'order_id' => $order_id, 'expected' => $expected_session, 'received' => $event->paymentSessionId ) );
			return new WP_REST_Response( array( 'error' => 'Session ID mismatch' ), 409 );
		}

		// Handle FAILED / EXPIRED status.
		if ( $event->isFailed() || $event->isExpired() ) {
			$canonical_status = $event->status;

			// Idempotency check.
			if ( in_array( $order->get_status(), array( 'failed', 'cancelled', 'processing', 'completed' ), true ) ) {
				return new WP_REST_Response( array( 'message' => 'Order already in terminal state' ), 200 );
			}

			$order->update_status( 'failed', sprintf( __( 'Scan & Pay payment %s via webhook.', 'scan-and-pay-woo' ), $canonical_status ) );
			$order->update_meta_data( '_scanpay_status', $canonical_status );
			$order->update_meta_data( '_scanpay_failed_at', time() );
			$order->save();

			ScanPay_Logger::webhook( 'payment_failed_success', array( 'order_id' => $order_id, 'status' => $canonical_status ) );
			return new WP_REST_Response( array( 'message' => 'Order marked as ' . $canonical_status ), 200 );
		}

		// Handle PAID status.
		if ( $order->is_paid() ) {
			return new WP_REST_Response( array( 'message' => 'Order already paid' ), 200 );
		}

		// Verify amount and currency for PAID webhooks.
		if ( $order->get_currency() !== $event->currency ) {
			return new WP_REST_Response( array( 'error' => 'Currency mismatch' ), 400 );
		}

		$amount_diff = abs( (float) $order->get_total() - $event->amount );
		$variance    = max( (float) $order->get_total() * 0.01, 0.01 );

		if ( $amount_diff > $variance ) {
			ScanPay_Logger::error( 'Webhook amount validation failed', array( 'order_id' => $order_id, 'expected' => $order->get_total(), 'received' => $event->amount ) );
			return new WP_REST_Response( array( 'error' => 'Amount mismatch' ), 400 );
		}

		// Complete payment.
		$order->payment_complete( $event->txId );
		$order->add_order_note( sprintf( __( 'Scan & Pay payment confirmed via webhook. Session: %1$s, Transaction: %2$s', 'scan-and-pay-woo' ), $event->paymentSessionId, $event->txId ) );

		if ( $event->txId ) {
			$order->update_meta_data( '_scanpay_tx_id', $event->txId );
		}

		$order->update_meta_data( '_scanpay_status', 'PAID' );
		$order->update_meta_data( '_scanpay_confirmed_at', time() );
		$order->save();

		ScanPay_Logger::webhook( 'payment_confirmed_success', array( 'order_id' => $order_id, 'session_id' => $event->paymentSessionId ) );

		return new WP_REST_Response( array( 'message' => 'Payment confirmed successfully' ), 200 );
	}

	/**
	 * Get webhook secret from settings.
	 *
	 * @return string Webhook secret.
	 */
	private static function get_webhook_secret() {
		$settings = get_option( 'woocommerce_scanpay_settings', array() );
		return isset( $settings['webhook_secret'] ) ? $settings['webhook_secret'] : '';
	}

	/**
	 * Get client IP address.
	 *
	 * @return string IP address.
	 */
	private static function get_client_ip() {
		if ( isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
			return explode( ',', $ip )[0];
		}

		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		return 'unknown';
	}
}
