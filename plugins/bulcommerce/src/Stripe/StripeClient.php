<?php
/**
 * A thin client for the Stripe REST API, over the plugin's own HttpTransport so
 * it can be tested without the network (no Stripe PHP SDK is bundled).
 *
 * Stripe wants form-encoded bodies with bracketed nested keys
 * (metadata[order_id]=7), a secret key as a Bearer token, and a pinned API
 * version. Every write may carry an Idempotency-Key so a retried checkout does
 * not charge twice. Failures are turned into a typed StripeError: a declined
 * card, a configuration problem, an unreachable network, or anything else.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe;

use BulCommerce\Shipping\Transport\HttpTransport;
use BulCommerce\Shipping\Transport\WpHttpTransport;

final class StripeClient {

	/** Where the API lives; overridable with a BULC_STRIPE_BASE constant for testing. */
	public static function base(): string {
		return untrailingslashit( defined( 'BULC_STRIPE_BASE' ) ? (string) BULC_STRIPE_BASE : 'https://api.stripe.com' );
	}

	/** The API version this integration is written against; pinned so Stripe never changes shapes under us. */
	public const API_VERSION = '2024-06-20';

	private const TIMEOUT = 30;

	public function __construct(
		private HttpTransport $transport,
		private string $secret_key
	) {}

	/** The gateway's configured client, or one with a given key (for the settings "Test" button). */
	public static function for_key( string $secret_key ): self {
		return new self( new WpHttpTransport(), $secret_key );
	}

	/** The Stripe account, used to check the keys work. @throws StripeError */
	public function account(): array {
		return $this->request( 'GET', '/v1/account' );
	}

	/** @param array<string,mixed> $params @throws StripeError */
	public function create_customer( array $params, string $idempotency_key = '' ): array {
		return $this->request( 'POST', '/v1/customers', $params, $idempotency_key );
	}

	/** @param array<string,mixed> $params @throws StripeError */
	public function create_payment_intent( array $params, string $idempotency_key = '' ): array {
		return $this->request( 'POST', '/v1/payment_intents', $params, $idempotency_key );
	}

	/** @throws StripeError */
	public function retrieve_payment_intent( string $id ): array {
		return $this->request( 'GET', '/v1/payment_intents/' . rawurlencode( $id ) );
	}

	/** Capture an authorised intent (manual capture), optionally a smaller amount. @throws StripeError */
	public function capture_payment_intent( string $id, ?int $amount_to_capture = null, string $idempotency_key = '' ): array {
		$params = null !== $amount_to_capture ? array( 'amount_to_capture' => $amount_to_capture ) : array();
		return $this->request( 'POST', '/v1/payment_intents/' . rawurlencode( $id ) . '/capture', $params, $idempotency_key );
	}

	/** Release an authorisation that will not be captured. @throws StripeError */
	public function cancel_payment_intent( string $id ): array {
		return $this->request( 'POST', '/v1/payment_intents/' . rawurlencode( $id ) . '/cancel' );
	}

	/** @param array<string,mixed> $params @throws StripeError */
	public function update_payment_intent( string $id, array $params ): array {
		return $this->request( 'POST', '/v1/payment_intents/' . rawurlencode( $id ), $params );
	}

	/** @param array<string,mixed> $params @throws StripeError */
	public function create_refund( array $params, string $idempotency_key = '' ): array {
		return $this->request( 'POST', '/v1/refunds', $params, $idempotency_key );
	}

	/** The saved cards of a customer. @return array<int,array<string,mixed>> @throws StripeError */
	public function list_payment_methods( string $customer, string $type = 'card' ): array {
		$answer = $this->request( 'GET', '/v1/payment_methods?' . http_build_query( array( 'customer' => $customer, 'type' => $type, 'limit' => 100 ) ) );
		return is_array( $answer['data'] ?? null ) ? $answer['data'] : array();
	}

	/** @throws StripeError */
	public function retrieve_payment_method( string $payment_method ): array {
		return $this->request( 'GET', '/v1/payment_methods/' . rawurlencode( $payment_method ) );
	}

	/** @throws StripeError */
	public function attach_payment_method( string $payment_method, string $customer ): array {
		return $this->request( 'POST', '/v1/payment_methods/' . rawurlencode( $payment_method ) . '/attach', array( 'customer' => $customer ) );
	}

	/** @throws StripeError */
	public function detach_payment_method( string $payment_method ): array {
		return $this->request( 'POST', '/v1/payment_methods/' . rawurlencode( $payment_method ) . '/detach' );
	}

	/**
	 * One request, form in and JSON out.
	 *
	 * @param array<string,mixed> $params
	 * @return array<string,mixed>
	 * @throws StripeError
	 */
	private function request( string $method, string $path, array $params = array(), string $idempotency_key = '' ): array {
		if ( '' === trim( $this->secret_key ) ) {
			throw StripeError::config( __( 'No Stripe secret key is configured.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$headers = array(
			'Authorization' => 'Bearer ' . $this->secret_key,
			'Stripe-Version' => self::API_VERSION,
			'Content-Type'  => 'application/x-www-form-urlencoded',
			'Accept'        => 'application/json',
		);
		if ( '' !== $idempotency_key ) {
			$headers['Idempotency-Key'] = $idempotency_key;
		}
		$body     = $params ? self::encode( $params ) : null;
		$response = $this->transport->send( $method, self::base() . $path, $body, $headers, self::TIMEOUT );

		if ( null === $response['status'] ) {
			throw StripeError::transport( '' !== $response['error'] ? $response['error'] : __( 'Stripe could not be reached.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$decoded = json_decode( (string) $response['body'], true );
		if ( ! is_array( $decoded ) ) {
			throw StripeError::transport( sprintf( /* translators: %d: HTTP status */ __( 'Stripe answered unexpectedly (HTTP %d).', 'bulcommerce' ), (int) $response['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( $response['status'] >= 200 && $response['status'] < 300 ) {
			return $decoded;
		}
		throw self::error_from( $decoded, (int) $response['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
	}

	/** Turn Stripe's error object into a typed StripeError. @param array<string,mixed> $decoded */
	private static function error_from( array $decoded, int $status ): StripeError {
		$error   = is_array( $decoded['error'] ?? null ) ? $decoded['error'] : array();
		$type    = (string) ( $error['type'] ?? '' );
		$code    = (string) ( $error['code'] ?? $error['decline_code'] ?? '' );
		$message = (string) ( $error['message'] ?? sprintf( 'HTTP %d', $status ) );
		if ( 'card_error' === $type ) {
			return StripeError::card( $message, $code );
		}
		if ( 'authentication_error' === $type || 401 === $status ) {
			return StripeError::config( $message );
		}
		if ( 'invalid_request_error' === $type ) {
			// A bad parameter is on us, not the buyer's card; treat it as unexpected so it is logged, not shown raw.
			return StripeError::unexpected( $message, $code );
		}
		return StripeError::unexpected( $message, $code );
	}

	/**
	 * Verify a webhook payload against the `Stripe-Signature` header, the way Stripe's
	 * own libraries do: HMAC-SHA256 of "<timestamp>.<payload>" with the endpoint secret,
	 * compared to the v1 signatures, within a five-minute tolerance to stop replays.
	 */
	public static function verify_signature( string $payload, string $signature_header, string $secret, int $tolerance = 300 ): bool {
		if ( '' === $secret || '' === $signature_header ) {
			return false;
		}
		$timestamp  = 0;
		$signatures = array();
		foreach ( explode( ',', $signature_header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 't' === $pair[0] ) {
				$timestamp = (int) ( $pair[1] ?? 0 );
			} elseif ( 'v1' === $pair[0] && isset( $pair[1] ) ) {
				$signatures[] = $pair[1];
			}
		}
		if ( $timestamp <= 0 || ! $signatures ) {
			return false;
		}
		if ( $tolerance > 0 && abs( time() - $timestamp ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
		foreach ( $signatures as $candidate ) {
			if ( hash_equals( $expected, $candidate ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Form-encode nested params the way Stripe expects (metadata[order_id]=7,
	 * automatic_payment_methods[enabled]=true). Booleans become "true"/"false".
	 *
	 * @param array<string,mixed> $params
	 */
	public static function encode( array $params ): string {
		$flat = array();
		self::flatten( $params, '', $flat );
		return implode( '&', $flat );
	}

	/**
	 * @param array<string,mixed> $params
	 * @param array<int,string>   $out
	 */
	private static function flatten( array $params, string $prefix, array &$out ): void {
		foreach ( $params as $key => $value ) {
			$name = '' === $prefix ? (string) $key : $prefix . '[' . $key . ']';
			if ( is_array( $value ) ) {
				self::flatten( $value, $name, $out );
			} elseif ( is_bool( $value ) ) {
				$out[] = rawurlencode( $name ) . '=' . ( $value ? 'true' : 'false' );
			} elseif ( null !== $value ) {
				$out[] = rawurlencode( $name ) . '=' . rawurlencode( (string) $value );
			}
		}
	}
}
