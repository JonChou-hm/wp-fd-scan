<?php
/**
 * Authentication helper for Batimo REST endpoints.
 *
 * @package Batimo_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Batimo_Auth
 */
class Batimo_Auth {

	/**
	 * Validate the incoming Bearer token against the stored generated key.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return bool True if valid, false otherwise.
	 */
	public static function validate_token( WP_REST_Request $request ) {
		$auth_header = self::get_authorization_header( $request );

		if ( empty( $auth_header ) ) {
			return false;
		}

		// Expect "Bearer <token>".
		if ( 0 !== strpos( $auth_header, 'Bearer ' ) ) {
			return false;
		}

		$token = substr( $auth_header, 7 );

		if ( empty( $token ) ) {
			return false;
		}

		$stored_key = get_option( 'batimo_api_key', '' );

		if ( empty( $stored_key ) ) {
			return false;
		}

		return hash_equals( $stored_key, $token );
	}

	/**
	 * Get the Authorization header from multiple sources.
	 *
	 * Apache often strips the Authorization header. This method checks
	 * the request header, then falls back to server variables that are
	 * set via .htaccess RewriteRule or CGI/FastCGI environments.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return string|null The Authorization header value or null.
	 */
	private static function get_authorization_header( WP_REST_Request $request ) {
		// 1. Standard WordPress method.
		$header = $request->get_header( 'Authorization' );
		if ( ! empty( $header ) ) {
			return $header;
		}

		// 2. Apache mod_rewrite passthrough via .htaccess.
		if ( ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) );
		}

		// 3. Apache with CGI/FastCGI — REDIRECT_HTTP_AUTHORIZATION.
		if ( ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) );
		}

		// 4. getallheaders() fallback (Apache module mode).
		if ( function_exists( 'getallheaders' ) ) {
			$headers = getallheaders();
			if ( is_array( $headers ) ) {
				// Headers can be mixed-case.
				foreach ( $headers as $name => $value ) {
					if ( 'authorization' === strtolower( $name ) ) {
						return sanitize_text_field( $value );
					}
				}
			}
		}

		return null;
	}

	/**
	 * Permission callback for REST routes that require Batimo auth.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return bool|WP_Error
	 */
	public static function permission_check( WP_REST_Request $request ) {
		if ( ! self::validate_token( $request ) ) {
			Batimo_Logger::warning( 'AUTH', 'Permission denied — invalid or missing token', array(
				'route'  => $request->get_route(),
				'method' => $request->get_method(),
				'ip'     => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown',
			) );
			return new WP_Error(
				'batimo_unauthorized',
				__( 'Invalid or missing authorization token.', 'batimo-ai' ),
				array( 'status' => 401 )
			);
		}
		Batimo_Logger::info( 'AUTH', 'Token validated successfully', array(
			'route' => $request->get_route(),
		) );
		return true;
	}
}
