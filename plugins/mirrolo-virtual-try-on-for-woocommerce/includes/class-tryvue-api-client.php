<?php
/**
 * HMAC-signed HTTP client for the TryVue licensing/AI server.
 * The license secret NEVER leaves the WordPress server (never sent to browsers).
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_API_Client {

	/** Perform a signed POST request to the TryVue API. */
	public function post( string $path, array $body = array(), int $timeout = 65 ) {
		return $this->request( 'POST', $path, $body, $timeout );
	}

	/** Perform a signed GET request to the TryVue API. */
	public function get( string $path, int $timeout = 30 ) {
		return $this->request( 'GET', $path, null, $timeout );
	}

	/** Unsigned request (only for /license/activate — before a secret exists). */
	public function post_public( string $path, array $body ) {
		$response = wp_remote_post( TRYVUE_API_BASE . $path, array(
			'timeout' => 30,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $body ),
		) );
		return $this->parse( $response );
	}

	private function request( string $method, string $path, ?array $body, int $timeout ) {
		$license_key = get_option( 'tryvue_license_key', '' );
		$secret      = get_option( 'tryvue_license_secret', '' );

		if ( empty( $license_key ) || empty( $secret ) ) {
			return new WP_Error( 'tryvue_not_activated', __( 'TryVue license is not activated.', 'mirrolo-virtual-try-on-for-woocommerce' ) );
		}

		$domain    = $this->get_domain();
		$timestamp = (string) time();
		$nonce     = wp_generate_uuid4();
		$raw_body  = null === $body ? '' : wp_json_encode( $body );

		// Signature: METHOD \n /v1{path} \n TS \n NONCE \n sha256(body)
		$api_path  = wp_parse_url( TRYVUE_API_BASE . $path, PHP_URL_PATH );
		$payload   = implode( "\n", array( $method, $api_path, $timestamp, $nonce, hash( 'sha256', $raw_body ) ) );
		$signature = hash_hmac( 'sha256', $payload, $secret );

		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => array(
				'Content-Type'       => 'application/json',
				'X-TryVue-License'   => $license_key,
				'X-TryVue-Domain'    => $domain,
				'X-TryVue-Timestamp' => $timestamp,
				'X-TryVue-Nonce'     => $nonce,
				'X-TryVue-Signature' => $signature,
			),
		);
		if ( null !== $body ) {
			$args['body'] = $raw_body;
		}

		$response = wp_remote_request( TRYVUE_API_BASE . $path, $args );
		return $this->parse( $response );
	}

	/** Normalized domain (host only, no www). */
	public function get_domain(): string {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return preg_replace( '/^www\./', '', strtolower( (string) $host ) );
	}

	/** @return array|WP_Error decoded body or error */
	private function parse( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 400 ) {
			$message = is_array( $data ) && isset( $data['message'] )
				? ( is_array( $data['message'] ) ? implode( ', ', $data['message'] ) : $data['message'] )
				: sprintf( 'API error (HTTP %d)', $code );
			return new WP_Error( 'tryvue_api_error', $message, array( 'status' => $code, 'data' => $data ) );
		}
		return is_array( $data ) ? $data : array();
	}
}