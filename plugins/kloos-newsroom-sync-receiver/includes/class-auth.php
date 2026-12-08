<?php
/**
 * Request authentication (HMAC signature, timestamp window, replay protection, rate limiting).
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Authenticates requests coming from the Publisher.
 *
 * Headers (all required):
 *  - X-WNS-Key-Id      public identifier of the Receiver key (the secret itself never travels);
 *  - X-WNS-Timestamp   Unix time in seconds when the request was signed;
 *  - X-WNS-Request-ID  UUID, unique per HTTP attempt;
 *  - X-WNS-Signature   lowercase hex HMAC-SHA256 of the canonical string, keyed with the secret.
 *
 * Canonical string (lines joined with "\n"):
 *   WNS1, timestamp, request ID, HTTP method (upper case), REST route, SHA-256 hex of the raw body.
 *
 * Binding the method and route stops a valid signature for one endpoint from being replayed on another.
 */
final class Auth {

	public const HEADER_KEY_ID    = 'X-WNS-Key-Id';
	public const HEADER_TIMESTAMP = 'X-WNS-Timestamp';
	public const HEADER_REQUEST   = 'X-WNS-Request-ID';
	public const HEADER_SIGNATURE = 'X-WNS-Signature';

	/**
	 * Failed attempts per client IP within FAIL_WINDOW before further requests get 429.
	 * Filterable through `knsrcv_failed_auth_limit`; 0 disables the throttle.
	 */
	private const FAIL_LIMIT  = 10;
	private const FAIL_WINDOW = 300;

	/**
	 * Builds the canonical string that is signed.
	 *
	 * @param string $timestamp  Unix timestamp as sent in the header.
	 * @param string $request_id Request UUID.
	 * @param string $method     HTTP method.
	 * @param string $route      REST route, for example /wp-news-sync-receiver/v1/import.
	 * @param string $body       Raw request body.
	 * @return string
	 */
	public static function canonical_string( string $timestamp, string $request_id, string $method, string $route, string $body ): string {
		return implode( "\n", array( 'WNS1', $timestamp, $request_id, strtoupper( $method ), $route, hash( 'sha256', $body ) ) );
	}

	/**
	 * Computes the signature for a request. Also used by the Publisher and by tests.
	 *
	 * @param string $secret     Signing secret.
	 * @param string $timestamp  Unix timestamp.
	 * @param string $request_id Request UUID.
	 * @param string $method     HTTP method.
	 * @param string $route      REST route.
	 * @param string $body       Raw body.
	 * @return string Lowercase hex.
	 */
	public static function sign( string $secret, string $timestamp, string $request_id, string $method, string $route, string $body ): string {
		return hash_hmac( 'sha256', self::canonical_string( $timestamp, $request_id, $method, $route, $body ), $secret );
	}

	/**
	 * Whether the request carries any of the authentication headers.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function has_credentials( WP_REST_Request $request ): bool {
		foreach ( array( self::HEADER_KEY_ID, self::HEADER_TIMESTAMP, self::HEADER_REQUEST, self::HEADER_SIGNATURE ) as $header ) {
			if ( null !== $request->get_header( $header ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Authenticates a request.
	 *
	 * Failed attempts per client IP are counted (see FAIL_LIMIT); beyond the limit invalid requests get 429.
	 * Requests with a valid signature are unaffected by that counter.
	 *
	 * @param WP_REST_Request $request      Request.
	 * @param bool            $check_replay Whether to reject an already seen request ID (use false for read-only calls).
	 * @return array{request_id: string, source_site: string}|WP_Error
	 */
	public static function authenticate( WP_REST_Request $request, bool $check_replay = true ) {
		$result = self::verify( $request, $check_replay );

		if ( is_wp_error( $result ) ) {
			$ip = self::client_ip();

			// A valid signature is never throttled, so an attacker sharing the publisher's IP cannot lock it out.
			// Only invalid attempts are counted, and once the limit is reached they are answered with 429.
			if ( self::is_throttled( $ip ) ) {
				return new WP_Error( 'RATE_LIMITED', __( 'Too many failed authentication attempts. Try again later.', 'kloos-newsroom-sync-receiver' ), array( 'status' => 429 ) );
			}

			self::record_failure( $ip );
			self::log_failure( $result );

			return $result;
		}

		$limited = self::enforce_rate_limit( $result['source_site'] );

		return is_wp_error( $limited ) ? $limited : $result;
	}

	/**
	 * Verifies headers, timestamp, signature and replay.
	 *
	 * @param WP_REST_Request $request      Request.
	 * @param bool            $check_replay Whether to enforce replay protection.
	 * @return array{request_id: string, source_site: string}|WP_Error
	 */
	private static function verify( WP_REST_Request $request, bool $check_replay ) {
		$key_id     = (string) $request->get_header( self::HEADER_KEY_ID );
		$timestamp  = (string) $request->get_header( self::HEADER_TIMESTAMP );
		$request_id = (string) $request->get_header( self::HEADER_REQUEST );
		$signature  = strtolower( (string) $request->get_header( self::HEADER_SIGNATURE ) );

		$source_site = (string) Settings::get( 'central_site_id' );
		$secret      = Credentials::secret();

		// One generic message for "not configured", "unknown key" and "missing headers": do not help an attacker map the setup.
		$auth_failed = new WP_Error( 'AUTH_FAILED', __( 'Authentication failed.', 'kloos-newsroom-sync-receiver' ), array( 'status' => 401 ) );

		if ( '' === $key_id || '' === $timestamp || '' === $request_id || '' === $signature ) {
			return $auth_failed;
		}

		if ( '' === $source_site || null === $secret || ! hash_equals( Credentials::key_id(), $key_id ) ) {
			return $auth_failed;
		}

		if ( 1 !== preg_match( '/^\d{9,12}$/', $timestamp ) || ! Utils::is_uuid( $request_id ) ) {
			return $auth_failed;
		}

		$max_age = (int) Settings::get( 'max_request_age' );

		if ( abs( time() - (int) $timestamp ) > $max_age ) {
			return new WP_Error(
				'AUTH_FAILED',
				__( 'Request timestamp is outside the allowed window. Check the clocks of both sites.', 'kloos-newsroom-sync-receiver' ),
				array( 'status' => 401 )
			);
		}

		$expected = self::sign( $secret, $timestamp, $request_id, $request->get_method(), $request->get_route(), $request->get_body() );

		if ( ! hash_equals( $expected, $signature ) ) {
			return new WP_Error( 'INVALID_SIGNATURE', __( 'Invalid request signature.', 'kloos-newsroom-sync-receiver' ), array( 'status' => 401 ) );
		}

		// Only a request with a valid signature may consume a request ID, so an attacker cannot burn IDs.
		if ( $check_replay && Settings::get( 'replay_protection' ) && ! self::remember_request_id( $request_id, $max_age ) ) {
			return new WP_Error( 'REPLAY_DETECTED', __( 'This request ID was already processed.', 'kloos-newsroom-sync-receiver' ), array( 'status' => 401 ) );
		}

		return array(
			'request_id'  => $request_id,
			'source_site' => $source_site,
		);
	}

	/**
	 * Marks a request ID as used. A signed request is only acceptable within +/- max_age seconds,
	 * so the ID has to be remembered for twice that.
	 *
	 * @param string $request_id Request UUID.
	 * @param int    $max_age    Allowed request age in seconds.
	 * @return bool False when the ID was already used.
	 */
	private static function remember_request_id( string $request_id, int $max_age ): bool {
		$key = 'knsrcv_rid_' . md5( strtolower( $request_id ) );

		if ( false !== get_transient( $key ) ) {
			return false;
		}

		set_transient( $key, 1, 2 * $max_age );

		return true;
	}

	/**
	 * Per source site requests-per-minute limit (Settings: rate_limit_per_minute, 0 = off).
	 *
	 * @param string $source_site Source site ID.
	 * @return true|WP_Error
	 */
	private static function enforce_rate_limit( string $source_site ) {
		$limit = (int) Settings::get( 'rate_limit_per_minute' );

		if ( $limit <= 0 ) {
			return true;
		}

		$key   = 'knsrcv_rl_' . md5( $source_site ) . '_' . (int) floor( time() / 60 );
		$count = (int) get_transient( $key ) + 1;

		set_transient( $key, $count, 2 * MINUTE_IN_SECONDS );

		if ( $count > $limit ) {
			return new WP_Error( 'RATE_LIMITED', __( 'Rate limit exceeded.', 'kloos-newsroom-sync-receiver' ), array( 'status' => 429 ) );
		}

		return true;
	}

	/**
	 * Client IP for failure throttling. Only REMOTE_ADDR is trusted: forwarding headers can be forged.
	 * Sites behind a reverse proxy should restore REMOTE_ADDR at the web server level.
	 *
	 * @return string
	 */
	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : 'unknown';
	}

	/**
	 * Transient key for the failure counter of an IP.
	 *
	 * @param string $ip Client IP.
	 * @return string
	 */
	private static function fail_key( string $ip ): string {
		return 'knsrcv_fail_' . md5( $ip );
	}

	/**
	 * Whether this IP exceeded the failed-attempt limit.
	 *
	 * @param string $ip Client IP.
	 * @return bool
	 */
	private static function is_throttled( string $ip ): bool {
		/**
		 * Filters the number of failed authentications per IP (5 minutes) before requests get HTTP 429. 0 disables.
		 *
		 * @param int $limit Limit.
		 */
		$limit = (int) apply_filters( 'knsrcv_failed_auth_limit', self::FAIL_LIMIT );

		return $limit > 0 && (int) get_transient( self::fail_key( $ip ) ) >= $limit;
	}

	/**
	 * Increments the failure counter.
	 *
	 * @param string $ip Client IP.
	 * @return void
	 */
	private static function record_failure( string $ip ): void {
		$key = self::fail_key( $ip );

		set_transient( $key, (int) get_transient( $key ) + 1, self::FAIL_WINDOW );
	}

	/**
	 * Logs an authentication failure, at most once per minute so an attacker cannot flood the log table.
	 * The message never includes header values.
	 *
	 * @param WP_Error $error The failure.
	 * @return void
	 */
	private static function log_failure( WP_Error $error ): void {
		$key = 'knsrcv_authlog_' . (int) floor( time() / 60 );

		if ( false !== get_transient( $key ) ) {
			return;
		}

		set_transient( $key, 1, 2 * MINUTE_IN_SECONDS );

		Logger::log(
			'warning',
			sprintf( 'Authentication failed: %s', $error->get_error_code() ),
			array(
				'http_status' => 401,
				'status'      => 'rejected',
			)
		);
	}
}
