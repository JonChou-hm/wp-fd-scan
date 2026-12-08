<?php
/**
 * Request guard for authentication and authorization.
 *
 * @package   Skydropx\Routes\Utils
 * @since     1.0.0
 */

namespace Skydropx\Routes\Utils;

use Skydropx\Includes\Skydropx_Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Authentication guard for WC API endpoints.
 *
 * Validates WooCommerce API key credentials (key created for this plugin,
 * allowed permissions, owner with manage_woocommerce) sent as a Basic
 * Authorization header, as PHP_AUTH_USER/PHP_AUTH_PW or as the
 * consumer_key/consumer_secret query parameters.
 *
 * Missing credentials never authorize a request: there is no fallback that
 * lets a request through when the header does not reach PHP. HTTPS is not
 * required (is_ssl() is false behind TLS terminating proxies and the platform
 * always calls over HTTPS).
 *
 * Also provides the permission callback of the REST routes, which accept
 * Basic (PHP_AUTH_USER/PHP_AUTH_PW) and query string credentials only.
 *
 * @package Skydropx\Routes\Utils
 * @since   1.0.0
 */
class Skydropx_Request_Guard {

	/**
	 * Error code of unauthorized requests.
	 *
	 * @var string
	 */
	private const UNAUTHORIZED_ERROR = 'unauthorized';

	/**
	 * Error message of unauthorized requests.
	 *
	 * @var string
	 */
	private const UNAUTHORIZED_MESSAGE = 'Invalid or missing authentication credentials.';

	/**
	 * Repository for API key lookups.
	 *
	 * @since 1.0.0
	 * @var Skydropx_Repository
	 */
	private $repository;

	/**
	 * JSON responder for error responses; created on first use when not injected.
	 *
	 * @since 1.0.0
	 * @var Skydropx_Json_Responder|null
	 */
	private $responder;

	/**
	 * Source of the credentials that authorized the request, if any.
	 *
	 * @since 2.1.5
	 * @var string|null
	 */
	private $auth_source = null;

	/**
	 * Initialize guard with dependencies.
	 *
	 * @since 1.0.0
	 * @param Skydropx_Repository          $repository Repository for API key validation.
	 * @param Skydropx_Json_Responder|null $responder  Responder for error output (a new one is created when needed).
	 */
	public function __construct(
		Skydropx_Repository $repository,
		?Skydropx_Json_Responder $responder = null
	) {
		$this->repository = $repository;
		$this->responder  = $responder;
	}

	/**
	 * Require authentication for the current request.
	 *
	 * Responds 401 with a Basic challenge and exits unless the request is authorized.
	 *
	 * @since 1.0.0
	 * @param array $allowed_permissions Permissions that grant access (default: ['read_write']).
	 * @return void
	 */
	public function require_auth( array $allowed_permissions = array( 'read_write' ) ): void {
		if ( ! $this->is_authorized( $allowed_permissions ) ) {
			if ( null === $this->responder ) {
				$this->responder = new Skydropx_Json_Responder();
			}

			$this->responder->set_header( 'WWW-Authenticate', 'Basic realm="skydropx"' );
			$this->responder->error( self::UNAUTHORIZED_ERROR, self::UNAUTHORIZED_MESSAGE, 401 );
		}
	}

	/**
	 * Check if current request is authorized.
	 *
	 * Authorized when any complete credential pair of the request is valid.
	 *
	 * @since 1.0.0
	 * @param array $allowed_permissions Permissions that grant access.
	 * @return bool
	 */
	public function is_authorized( array $allowed_permissions = array( 'read_write' ) ): bool {
		$this->auth_source = null;

		foreach ( $this->collect_credential_pairs() as $source => $pair ) {
			if ( $this->get_valid_key_owner( $pair[0], $pair[1], $allowed_permissions ) > 0 ) {
				$this->auth_source = $source;
				return true;
			}
		}

		return false;
	}

	/**
	 * Credential source that authorized the last checked request.
	 *
	 * @since 2.1.5
	 * @return string|null 'header', 'php_auth', 'query', or null when not authorized.
	 */
	public function get_auth_source(): ?string {
		return $this->auth_source;
	}

	/**
	 * Permission callback of the REST routes.
	 *
	 * Proves the key instead of trusting that WooCommerce authenticated it: the
	 * request must carry a complete credential pair (consumer_key/consumer_secret
	 * query pair, else PHP_AUTH_USER/PHP_AUTH_PW, WooCommerce's precedence) of a
	 * read_write key of this plugin owned by the current user, who must
	 * manage_woocommerce. OAuth 1.0a is not supported. Fails closed.
	 *
	 * @since 2.1.5
	 * @return true|\WP_Error True when allowed; a 401 error otherwise.
	 */
	public function check_rest_permission() {
		$this->auth_source = null;

		if ( $this->is_request_to_wc_rest_api() && is_user_logged_in() && current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Capability registered by WooCommerce.
			$pairs = $this->collect_credential_pairs();

			foreach ( array( 'query', 'php_auth' ) as $source ) {
				if ( ! isset( $pairs[ $source ] ) ) {
					continue;
				}

				$owner = $this->get_valid_key_owner( $pairs[ $source ][0], $pairs[ $source ][1], array( 'read_write' ) );

				if ( $owner > 0 && get_current_user_id() === $owner ) {
					$this->auth_source = $source;
					return true;
				}

				break; // Only the first pair counts, as in WooCommerce.
			}
		}

		return new \WP_Error( self::UNAUTHORIZED_ERROR, self::UNAUTHORIZED_MESSAGE, array( 'status' => 401 ) );
	}

	/**
	 * Collect complete [consumer_key, consumer_secret] pairs, by source, in order:
	 * Basic Authorization header, PHP_AUTH_USER/PHP_AUTH_PW, query string.
	 *
	 * A key and a secret are never combined across sources.
	 *
	 * @since 2.1.5
	 * @return array<string, string[]> Pairs keyed by source.
	 */
	private function collect_credential_pairs(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- API key authentication, not a form submission.
		$pairs = array(
			'header'   => $this->get_basic_auth_credentials(),
			'php_auth' => array( $this->get_string( $_SERVER, 'PHP_AUTH_USER' ), $this->get_string( $_SERVER, 'PHP_AUTH_PW' ) ),
			'query'    => array( $this->get_string( $_GET, 'consumer_key' ), $this->get_string( $_GET, 'consumer_secret' ) ),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return array_filter(
			$pairs,
			function ( array $pair ): bool {
				return '' !== $pair[0] && '' !== $pair[1];
			}
		);
	}

	/**
	 * Check one credential pair against the plugin's WooCommerce API keys.
	 *
	 * @since 2.1.5
	 * @param string $consumer_key        Consumer key.
	 * @param string $consumer_secret     Consumer secret.
	 * @param array  $allowed_permissions Permissions that grant access.
	 * @return int ID of the key owner (who can manage_woocommerce); 0 when the pair is not valid.
	 */
	private function get_valid_key_owner( string $consumer_key, string $consumer_secret, array $allowed_permissions ): int {
		$hashed_key = function_exists( 'wc_api_hash' ) ? wc_api_hash( $consumer_key ) : '';

		if ( '' === $hashed_key ) {
			return 0;
		}

		$row = $this->repository->get_api_key_by_hashed_key( $hashed_key, $allowed_permissions );

		if ( empty( $row ) ) {
			return 0;
		}

		$stored_secret = isset( $row['consumer_secret'] ) ? (string) $row['consumer_secret'] : '';
		$permissions   = isset( $row['permissions'] ) ? (string) $row['permissions'] : '';
		$user_id       = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;

		if ( '' === $stored_secret || $user_id <= 0 ) {
			return 0;
		}

		$is_valid = hash_equals( $stored_secret, $consumer_secret )
			&& in_array( $permissions, $allowed_permissions, true )
			&& user_can( $user_id, 'manage_woocommerce' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Capability registered by WooCommerce.

		return $is_valid ? $user_id : 0;
	}

	/**
	 * Whether the request is under WooCommerce's REST surface: "wp-json/wc-" in
	 * the URI, the same substring check as WC_REST_Authentication. Requests that
	 * pass it still need a valid credential pair.
	 *
	 * @since 2.1.5
	 * @return bool
	 */
	private function is_request_to_wc_rest_api(): bool {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return false !== strpos( $request_uri, trailingslashit( rest_get_url_prefix() ) . 'wc-' );
	}

	/**
	 * Decode the Basic Authorization header into [consumer_key, consumer_secret].
	 *
	 * @since 2.1.5
	 * @return string[] Trimmed pair; empty strings when absent or malformed.
	 */
	private function get_basic_auth_credentials(): array {
		$header = $this->get_authorization_header();

		if ( null === $header || 0 !== stripos( $header, 'Basic ' ) ) {
			return array( '', '' );
		}

		$decoded = base64_decode( trim( substr( $header, 6 ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Basic auth credentials are base64 encoded.

		if ( false === $decoded || false === strpos( $decoded, ':' ) ) {
			return array( '', '' );
		}

		return array_map( 'trim', explode( ':', $decoded, 2 ) );
	}

	/**
	 * Read a request value as a sanitized string.
	 *
	 * @since 2.1.5
	 * @param array  $source Superglobal to read from.
	 * @param string $key    Key to read.
	 * @return string Sanitized value; empty string when missing or not a string (e.g. an array).
	 */
	private function get_string( array $source, string $key ): string {
		if ( ! isset( $source[ $key ] ) ) {
			return '';
		}

		$value = wp_unslash( $source[ $key ] );

		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}

	/**
	 * Get Authorization header with robust fallbacks.
	 *
	 * Handles different server environments Apache, Nginx, FastCGI, proxies
	 * by checking multiple sources for the Authorization header.
	 *
	 * Sources checked in order:
	 * 1. getallheaders() with case insensitive lookup
	 * 2. $_SERVER['HTTP_AUTHORIZATION']
	 * 3. $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
	 *
	 * @since 1.0.0
	 * @return string|null Authorization header value or null if not found.
	 */
	private function get_authorization_header(): ?string {
		$header = null;

		// 1. Try getallheaders() with case insensitive key lookup.
		if ( function_exists( 'getallheaders' ) ) {
			$headers = getallheaders();

			if ( is_array( $headers ) ) {
				// Normalize keys to lowercase for case insensitive matching.
				$headers_lower = array_change_key_case( $headers, CASE_LOWER );

				if ( isset( $headers_lower['authorization'] ) ) {
					$header = $headers_lower['authorization'];
				}
			}
		}

		// 2. Fallback to $_SERVER['HTTP_AUTHORIZATION'] standard CGI FastCGI
		if ( empty( $header ) && ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) );
		}

		// 3. Fallback to $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
		if ( empty( $header ) && ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$header = sanitize_text_field( wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) );
		}

		return is_string( $header ) && '' !== $header ? $header : null;
	}
}
