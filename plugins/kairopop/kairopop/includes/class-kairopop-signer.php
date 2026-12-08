<?php
/**
 * Request signatures between the plugin and the Kairopop API.
 *
 * See docs/baglanti-sozlesmesi.md §4. The API side is
 * app/modules/platforms/wordpress/signing.py; both check the same test vector.
 *
 * @package Kairopop
 */

defined( 'ABSPATH' ) || exit;

/**
 * HMAC-SHA256 signer for Kairopop requests.
 */
class Kairopop_Signer {

	const VERSION = 'KAIROPOP1';

	const MAX_CLOCK_SKEW = 300;
	const NONCE_TTL      = 600;

	/**
	 * Text the signature covers.
	 *
	 * @param array $fields timestamp, nonce, method, path, query, store, user, client_ip, body.
	 * @return string
	 */
	public static function canonical( array $fields ) {
		return implode(
			"\n",
			array(
				self::VERSION,
				(string) $fields['timestamp'],
				(string) $fields['nonce'],
				strtoupper( (string) $fields['method'] ),
				(string) $fields['path'],
				(string) $fields['query'],
				(string) $fields['store'],
				isset( $fields['user'] ) ? (string) $fields['user'] : '',
				isset( $fields['client_ip'] ) ? (string) $fields['client_ip'] : '',
				hash( 'sha256', (string) $fields['body'] ),
			)
		);
	}

	/**
	 * Signature of a request.
	 *
	 * @param string $secret Site secret.
	 * @param array  $fields See canonical().
	 * @return string Lowercase hex.
	 */
	public static function sign( $secret, array $fields ) {
		return hash_hmac( 'sha256', self::canonical( $fields ), $secret );
	}

	/**
	 * Headers that sign a request to the API.
	 *
	 * @param string $secret Site secret.
	 * @param array  $fields method, path, query, store, body, and optionally user, client_ip.
	 * @return array<string,string>
	 */
	public static function headers( $secret, array $fields ) {
		$fields['timestamp'] = (string) time();
		$fields['nonce']     = bin2hex( random_bytes( 16 ) );

		$headers = array(
			'X-Kairopop-Store'     => (string) $fields['store'],
			'X-Kairopop-Timestamp' => $fields['timestamp'],
			'X-Kairopop-Nonce'     => $fields['nonce'],
			'X-Kairopop-Signature' => self::sign( $secret, $fields ),
		);
		if ( ! empty( $fields['user'] ) ) {
			$headers['X-Kairopop-User'] = (string) $fields['user'];
		}
		if ( ! empty( $fields['client_ip'] ) ) {
			$headers['X-Kairopop-Client-IP'] = (string) $fields['client_ip'];
		}
		return $headers;
	}

	/**
	 * Checks the signature of a request from the API (§4).
	 *
	 * Path and query are read from REQUEST_URI, exactly as sent, so the check
	 * also holds for ?rest_route= URLs without pretty permalinks.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function verify( WP_REST_Request $request ) {
		$store     = (string) $request->get_header( 'x_kairopop_store' );
		$timestamp = (string) $request->get_header( 'x_kairopop_timestamp' );
		$nonce     = (string) $request->get_header( 'x_kairopop_nonce' );
		$signature = strtolower( trim( (string) $request->get_header( 'x_kairopop_signature' ) ) );

		$secret = Kairopop_Connection::site_secret();
		if ( '' === $secret || '' === $store || ! hash_equals( Kairopop_Connection::store_id(), $store ) ) {
			return self::unauthorized( 'wordpress.unknown_store' );
		}
		if ( ! ctype_digit( $timestamp ) || abs( time() - (int) $timestamp ) > self::MAX_CLOCK_SKEW ) {
			return self::unauthorized( 'wordpress.stale_request' );
		}

		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared byte for byte.
		$parts = explode( '?', (string) $uri, 2 );
		$fields = array(
			'timestamp' => $timestamp,
			'nonce'     => $nonce,
			'method'    => $request->get_method(),
			'path'      => $parts[0],
			'query'     => isset( $parts[1] ) ? $parts[1] : '',
			'store'     => $store,
			'body'      => $request->get_body(),
		);
		if ( '' === $signature || ! hash_equals( self::sign( $secret, $fields ), $signature ) ) {
			return self::unauthorized( 'wordpress.bad_signature' );
		}

		if ( ! preg_match( '/^[0-9a-f]{32}$/', $nonce ) ) {
			return self::unauthorized( 'wordpress.bad_signature' );
		}
		$nonce_key = 'kairopop_api_nonce_' . $nonce;
		if ( false !== get_transient( $nonce_key ) ) {
			return self::unauthorized( 'wordpress.replayed_request' );
		}
		set_transient( $nonce_key, 1, self::NONCE_TTL );

		return true;
	}

	/**
	 * 401 with a contract error code.
	 *
	 * @param string $code Error code.
	 * @return WP_Error
	 */
	private static function unauthorized( $code ) {
		return new WP_Error( $code, __( 'The request signature is not valid.', 'kairopop' ), array( 'status' => 401 ) );
	}
}
