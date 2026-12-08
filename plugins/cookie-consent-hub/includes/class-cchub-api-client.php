<?php
/**
 * HTTP client for the CookieConsentHub API.
 *
 * @package Cookie_Consent_Hub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper over the CookieConsentHub REST endpoints.
 */
class CCHub_Api_Client {

	/**
	 * Base URL every request is built from.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Resolve the API base, allowing a constant to override it.
	 */
	public function __construct() {
		$this->base_url = defined( 'CCHUB_API_BASE' ) ? CCHUB_API_BASE : 'https://cookieconsenthub.com/api/wp';
	}

	/**
	 * Validate an API key and return the connection payload.
	 *
	 * @param string $api_key The raw API key.
	 * @return array|WP_Error Decoded response body on success.
	 */
	public function validate_key( $api_key ) {
		$response = wp_remote_post(
			$this->base_url . '/validate',
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'apiKey' => $api_key ) ),
			)
		);

		return $this->parse_response( $response );
	}

	/**
	 * Push a settings update to the SaaS.
	 *
	 * @param array $data Associative array of field => value.
	 * @return array|WP_Error
	 */
	public function update_settings( $data ) {
		$api_key = get_option( 'cchub_api_key', '' );
		if ( empty( $api_key ) ) {
			return new WP_Error( 'cchub_no_key', __( 'API key not configured.', 'cookie-consent-hub' ) );
		}

		$response = wp_remote_request(
			$this->base_url . '/settings',
			array(
				'method'  => 'PATCH',
				'timeout' => 15,
				'headers' => array(
					'X-Api-Key'    => $api_key,
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode( $data ),
			)
		);

		$result = $this->parse_response( $response );
		if ( ! is_wp_error( $result ) ) {
			delete_transient( 'cchub_settings_cache' );
		}

		return $result;
	}

	/**
	 * Parse a wp_remote_* response into an associative array or WP_Error.
	 *
	 * @param array|WP_Error $response Raw response.
	 * @return array|WP_Error
	 */
	private function parse_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code >= 200 && $code < 300 ) {
			return is_array( $data ) ? $data : array();
		}

		$message = isset( $data['error'] ) ? $data['error'] : __( 'Unknown API error.', 'cookie-consent-hub' );
		return new WP_Error( 'cchub_api_error', $message, array( 'status' => $code ) );
	}
}
