<?php
/**
 * Minute Token.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A utility class providing various static methods for locale handling, asynchronous requests,
 * and access token management.
 */
abstract class Minute_Token {
	/**
	 * Extracts the access token from the authorization header in the received request.
	 *
	 * @param WP_REST_Request $request The REST request object containing the headers.
	 *
	 * @return string|null Returns the access token if present and valid, or null if not found or invalid.
	 */
	private static function get_received_token( WP_REST_Request $request ): ?string {
		$auth_header = $request->get_header( 'authorization' );
		if ( ! $auth_header || strpos( $auth_header, 'Bearer ' ) !== 0 ) {
			return null;
		}

		return substr( $auth_header, 7 );
	}

	/**
	 * Generates the minute-precision datetime for the current or previous minute in GMT.
	 *
	 * @param bool $previous Indicates whether the datetime should be for the previous minute (true) or the current minute (false).
	 *
	 * @return string Returns the GMT datetime string in 'Y-m-d H:i' format.
	 */
	private static function get_minute_datetime( bool $previous ): string {
		$timestamp = $previous ? strtotime( '-1 minute' ) : strtotime( 'now' );

		return gmdate( 'Y-m-d H:i', $timestamp );
	}

	/**
	 * Generates a minute-based access token.
	 *
	 * @param bool $previous Determines whether to generate the token for the current minute (false) or the previous minute (true).
	 *
	 * @return string The generated access token as an MD5 hash.
	 */
	public static function get_token( bool $previous = false ): string {
		$date = self::get_minute_datetime( $previous );

		return hash_hmac( 'sha256', $date, NONCE_KEY ); // @phpstan-ignore constant.notFound
	}

	/**
	 * Verifies if the provided access token matches the expected token for the current or previous minute.
	 *
	 * @param string $access_token The access token to validate.
	 *
	 * @return bool Returns true if the access token is valid for the current or previous minute, false otherwise.
	 */
	public static function verify_token( string $access_token ): bool {
		$expected_token_current_minute  = self::get_token();
		$expected_token_previous_minute = self::get_token( true );

		return hash_equals( $expected_token_current_minute, $access_token ) || hash_equals( $expected_token_previous_minute, $access_token );
	}

	/**
	 * Checks the permission of a minute access token from the provided request.
	 *
	 * @param WP_REST_Request $request The REST request containing the access token to check.
	 *
	 * @return bool Returns true if the minute access token is valid, false otherwise.
	 */
	public static function check_permission( WP_REST_Request $request ): bool {
		$received_token = self::get_received_token( $request );
		if ( ! $received_token ) {
			return false;
		}

		return self::verify_token( $received_token );
	}

	/**
	 * Generates and retrieves a minute-specific access token based on the provided data.
	 *
	 * @param array $data The data used to generate the access token.
	 * @param bool  $previous Optional. Indicates whether to use the previous minute's timestamp for the token generation. Default is false.
	 *
	 * @return string The generated minute-specific access token.
	 */
	public static function get_token_by_data( array $data, bool $previous = false ): string {
		$date = self::get_minute_datetime( $previous );

		return hash_hmac( 'sha256', wp_json_encode( $data ) . $date, NONCE_KEY ); // @phpstan-ignore constant.notFound
	}

	/**
	 * Verifies the validity of a minute-based access token against provided data.
	 *
	 * @param array  $data The input data used to generate the access token.
	 * @param string $access_token The access token to be verified.
	 *
	 * @return bool Returns true if the provided access token matches the expected token for the current or previous minute, false otherwise.
	 */
	public static function verify_by_data( array $data, string $access_token ): bool {
		$expected_token_current_minute  = self::get_token_by_data( $data );
		$expected_token_previous_minute = self::get_token_by_data( $data, true );

		return hash_equals( $expected_token_current_minute, $access_token ) || hash_equals( $expected_token_previous_minute, $access_token );
	}

	/**
	 * Checks permission for a minute access token using JSON data from the request.
	 *
	 * @param WP_REST_Request $request The REST API request object containing the access token and JSON data.
	 *
	 * @return bool Returns true if the access token is verified successfully, otherwise false.
	 */
	public static function check_permission_by_json_data( WP_REST_Request $request ): bool {
		$received_token = self::get_received_token( $request );
		if ( ! $received_token ) {
			return false;
		}

		$data = $request->get_json_params();

		return self::verify_by_data( $data, $received_token );
	}
}
