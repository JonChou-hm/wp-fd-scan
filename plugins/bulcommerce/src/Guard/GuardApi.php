<?php
/**
 * HTTP client for the BulCommerce Guard risk network.
 *
 * Talks to the shared server at BULC_API_BASE (default
 * https://wpsupporting.com/api/wp). Every request carries the shop's licence
 * key and domain; phone numbers are sent as typed and hashed on the server.
 *
 * Every call is fail-open: a network error, a timeout (4 s) or a bad answer
 * returns a neutral result and never blocks the checkout. Nothing is stored
 * locally by this class — caching is the caller's job.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Guard;

final class GuardApi {

	/** Where the network lives; overridable with a BULC_API_BASE constant for testing. */
	public static function base(): string {
		$base = defined( 'BULC_API_BASE' ) ? (string) BULC_API_BASE : 'https://wpsupporting.com/api/wp';
		return untrailingslashit( $base );
	}

	private const TIMEOUT = 4;

	public function __construct(
		private string $license_key,
		private string $domain
	) {}

	/**
	 * Look up a phone in the shared history.
	 *
	 * @return array{found:bool,stats:array<string,mixed>,notes:string[]}|null null on any failure (fail-open).
	 */
	public function check( string $phone ): ?array {
		$answer = $this->post( 'check', array( 'phone' => $phone ) );
		if ( ! is_array( $answer ) || ! isset( $answer['found'] ) ) {
			return null;
		}
		return array(
			'found' => (bool) $answer['found'],
			'stats' => is_array( $answer['stats'] ?? null ) ? $answer['stats'] : array(),
			'notes' => array_map( 'strval', (array) ( $answer['notes'] ?? array() ) ),
		);
	}

	/**
	 * Check the licence key against the network, for the "Test" button.
	 *
	 * Unlike the other calls this does not fail open: it tells apart a key the
	 * network accepts, a key it rejects, and a network it could not reach.
	 *
	 * @return array{status:string,message:string} status is 'ok', 'invalid' or 'unreachable'.
	 */
	public function verify(): array {
		$response = wp_remote_post(
			self::base() . '/verify',
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8', 'Accept' => 'application/json' ),
				'body'        => (string) wp_json_encode( array( 'license_key' => $this->license_key, 'domain' => $this->domain ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'status' => 'unreachable', 'message' => $response->get_error_message() );
		}
		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$decoded = is_array( $decoded ) ? $decoded : array();
		// A server without a /verify route yet: fall back to a read-only probe of /check.
		if ( 404 === $code ) {
			return $this->verify_via_check();
		}
		if ( 200 === $code && ! empty( $decoded['ok'] ) ) {
			return array( 'status' => 'ok', 'message' => (string) ( $decoded['message'] ?? '' ) );
		}
		if ( in_array( $code, array( 401, 403 ), true ) || array_key_exists( 'ok', $decoded ) ) {
			return array( 'status' => 'invalid', 'message' => (string) ( $decoded['error'] ?? $decoded['message'] ?? '' ) );
		}
		return array( 'status' => 'unreachable', 'message' => 'HTTP ' . $code );
	}

	/** Verify by making the ordinary /check call: a valid key + reachable network answers with a body. */
	private function verify_via_check(): array {
		$response = wp_remote_post(
			self::base() . '/check',
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8', 'Accept' => 'application/json' ),
				'body'        => (string) wp_json_encode( array( 'license_key' => $this->license_key, 'domain' => $this->domain, 'phone' => '0888000000' ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'status' => 'unreachable', 'message' => $response->get_error_message() );
		}
		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 === $code && is_array( $decoded ) && isset( $decoded['found'] ) ) {
			return array( 'status' => 'ok', 'message' => '' );
		}
		if ( in_array( $code, array( 401, 403 ), true ) ) {
			return array( 'status' => 'invalid', 'message' => is_array( $decoded ) ? (string) ( $decoded['error'] ?? '' ) : '' );
		}
		return array( 'status' => 'unreachable', 'message' => 'HTTP ' . $code );
	}

	/**
	 * Report the outcome of a cash-on-delivery shipment to the network.
	 *
	 * @param array<string,mixed> $data order_ref, courier, tracking, phone, outcome, note?, source, order_total?, currency?
	 * @return bool whether the server accepted it (false on any failure — the caller may retry later).
	 */
	public function signal( array $data ): bool {
		$answer = $this->post( 'signal', $data );
		return is_array( $answer ) && ! empty( $answer['ok'] );
	}

	/**
	 * Erase a phone from the network (the buyer's GDPR request).
	 *
	 * @return array{ok:bool,deleted:array{signals:int,observations:int}}|null null on failure.
	 */
	public function erase( string $phone ): ?array {
		$answer = $this->post( 'erase', array( 'phone' => $phone ), false );
		if ( ! is_array( $answer ) ) {
			return null;
		}
		$deleted = is_array( $answer['deleted'] ?? null ) ? $answer['deleted'] : array();
		return array(
			'ok'      => ! empty( $answer['ok'] ),
			'deleted' => array(
				'signals'      => (int) ( $deleted['signals'] ?? 0 ),
				'observations' => (int) ( $deleted['observations'] ?? 0 ),
			),
		);
	}

	/**
	 * One POST, JSON in and out. The licence key and domain are added to every
	 * body except erase, which the server keys by phone alone.
	 *
	 * @param array<string,mixed> $body
	 * @return array<string,mixed>|null decoded JSON, or null on any error.
	 */
	private function post( string $endpoint, array $body, bool $with_identity = true ): ?array {
		if ( $with_identity ) {
			$body = array( 'license_key' => $this->license_key, 'domain' => $this->domain ) + $body;
		}
		$response = wp_remote_post(
			self::base() . '/' . $endpoint,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8', 'Accept' => 'application/json' ),
				'body'        => (string) wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) >= 300 ) {
			// Record why, so a rejected key (403) or a server error is not indistinguishable from an
			// unreachable network in the log — the caller only sees a null and its generic message.
			if ( function_exists( 'wc_get_logger' ) ) {
				$cause = is_wp_error( $response )
					? $response->get_error_message()
					: sprintf( 'HTTP %d', (int) wp_remote_retrieve_response_code( $response ) );
				wc_get_logger()->warning(
					sprintf( 'BulCommerce Guard: %s failed (%s).', $endpoint, $cause ),
					array( 'source' => 'bulcommerce-guard' )
				);
			}
			return null;
		}
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $decoded ) ? $decoded : null;
	}
}
