<?php
/**
 * Stripe webhook handler.
 *
 * @package PrintIntegrator
 */

defined( 'ABSPATH' ) || exit;

class StoreCanvas_Stripe_Webhook {

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			'storecanvas-sync/v1',
			'/stripe-webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_webhook' ),
				'permission_callback' => array( __CLASS__, 'permission_check' ),
			)
		);
	}

	/**
	 * Stripe servers are unauthenticated WordPress users. Authorize via webhook signature.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function permission_check( WP_REST_Request $request ) {
		$gateway = self::get_gateway();
		if ( ! $gateway ) {
			return new WP_Error(
				'storecanvas_webhook_unavailable',
				'Stripe webhook is not available.',
				array( 'status' => 403 )
			);
		}

		$secret = $gateway->get_webhook_secret();
		$sig    = (string) $request->get_header( 'stripe-signature' );
		if ( ! $secret || ! $sig ) {
			return new WP_Error(
				'storecanvas_webhook_unauthorized',
				'Missing Stripe webhook secret or signature.',
				array( 'status' => 401 )
			);
		}

		$event = self::construct_event( $request->get_body(), $sig, $secret );
		if ( is_wp_error( $event ) ) {
			$event->add_data( array( 'status' => 401 ) );
			return $event;
		}

		return true;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_webhook( WP_REST_Request $request ) {
		$gateway = self::get_gateway();
		if ( ! $gateway ) {
			return new WP_REST_Response( array( 'error' => 'gateway_unavailable' ), 400 );
		}

		$payload = $request->get_body();
		$sig     = (string) $request->get_header( 'stripe-signature' );
		$secret  = $gateway->get_webhook_secret();
		$event   = self::construct_event( $payload, $sig, $secret );
		if ( is_wp_error( $event ) ) {
			return new WP_REST_Response( array( 'error' => $event->get_error_message() ), 401 );
		}

		if ( empty( $event['type'] ) ) {
			return new WP_REST_Response( array( 'error' => 'invalid_event' ), 400 );
		}

		if ( 'checkout.session.completed' === $event['type'] ) {
			$session  = $event['data']['object'] ?? array();
			$order_id = absint( $session['metadata']['order_id'] ?? $session['client_reference_id'] ?? 0 );
			$order    = $order_id ? wc_get_order( $order_id ) : false;
			if ( $order ) {
				$gateway->complete_order_from_session( $order, (string) ( $session['id'] ?? '' ) );
			}
		}

		return new WP_REST_Response( array( 'received' => true ), 200 );
	}

	/**
	 * @return StoreCanvas_Gateway_Stripe|null
	 */
	private static function get_gateway() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return null;
		}
		$gateways = WC()->payment_gateways()->payment_gateways();
		$gateway  = $gateways['storecanvas_stripe'] ?? null;
		return $gateway instanceof StoreCanvas_Gateway_Stripe ? $gateway : null;
	}

	/**
	 * Verify Stripe signature without the Stripe PHP SDK.
	 *
	 * @param string $payload Raw body.
	 * @param string $sig_header Stripe-Signature header.
	 * @param string $secret Webhook secret.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function construct_event( string $payload, string $sig_header, string $secret ) {
		$parts = array();
		foreach ( explode( ',', $sig_header ) as $item ) {
			$pair = explode( '=', trim( $item ), 2 );
			if ( count( $pair ) === 2 ) {
				$parts[ $pair[0] ][] = $pair[1];
			}
		}

		$timestamp = isset( $parts['t'][0] ) ? (int) $parts['t'][0] : 0;
		$signatures = $parts['v1'] ?? array();
		if ( ! $timestamp || empty( $signatures ) ) {
			return new WP_Error( 'stripe_signature', 'Invalid Stripe signature header.' );
		}

		if ( abs( time() - $timestamp ) > 300 ) {
			return new WP_Error( 'stripe_signature', 'Stripe webhook timestamp outside tolerance.' );
		}

		$signed_payload = $timestamp . '.' . $payload;
		$expected       = hash_hmac( 'sha256', $signed_payload, $secret );
		$valid          = false;
		foreach ( $signatures as $signature ) {
			if ( hash_equals( $expected, $signature ) ) {
				$valid = true;
				break;
			}
		}

		if ( ! $valid ) {
			return new WP_Error( 'stripe_signature', 'Stripe webhook signature verification failed.' );
		}

		$event = json_decode( $payload, true );
		return is_array( $event ) ? $event : new WP_Error( 'stripe_signature', 'Invalid webhook payload.' );
	}
}

StoreCanvas_Stripe_Webhook::init();
