<?php
/**
 * HTTP client for the Skeduvo API.
 *
 * Every endpoint answers with the same envelope: { status, msg, data }.
 * The client returns the decoded "data" payload and turns non-200 envelopes
 * into WP_Error so callers only deal with one failure channel.
 *
 * @package Skeduvo_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Skeduvo_Api
 */
class Skeduvo_Api {

	const TIMEOUT = 15;

	/**
	 * API root, without a trailing slash.
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Plugin API key (starts with sk_).
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Constructor.
	 *
	 * @param string $base API root URL.
	 * @param string $key  API key.
	 */
	public function __construct( $base, $key ) {
		$this->base = rtrim( (string) $base, '/' );
		$this->key  = (string) $key;
	}

	/**
	 * Build a client from the stored settings.
	 *
	 * @return Skeduvo_Api
	 */
	public static function from_settings() {
		$settings = get_option( SKEDUVO_BOOKING_OPTION, array() );

		$base = isset( $settings['api_base'] ) && '' !== $settings['api_base']
			? $settings['api_base']
			: 'https://app.skeduvo.com';
		$key = isset( $settings['api_key'] ) ? $settings['api_key'] : '';

		return new self( $base, $key );
	}

	/**
	 * Perform a request.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path starting with a slash.
	 * @param array|null $body   Optional JSON body.
	 * @return array|WP_Error Array with data/total/msg, or WP_Error.
	 */
	public function request( $method, $path, $body = null ) {
		if ( '' === $this->base || '' === $this->key ) {
			return new WP_Error(
				'skeduvo_missing_config',
				__( 'API base URL and API key are required.', 'skeduvo-booking' )
			);
		}

		$args = array(
			'method'  => strtoupper( $method ),
			'timeout' => self::TIMEOUT,
			'headers' => array(
				'Accept'            => 'application/json',
				'X-Skeduvo-Api-Key' => $this->key,
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = wp_remote_request( $this->base . $path, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $json ) ) {
			return new WP_Error(
				'skeduvo_bad_response',
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'The server returned an unreadable response (HTTP %d).', 'skeduvo-booking' ),
					$code
				)
			);
		}

		$status = isset( $json['status'] ) ? (int) $json['status'] : $code;
		$msg    = isset( $json['msg'] ) && is_string( $json['msg'] ) ? $json['msg'] : '';

		if ( 200 !== $status ) {
			return new WP_Error( 'skeduvo_api_' . $status, $this->explain( $status, $msg ) );
		}

		return array(
			'data'  => isset( $json['data'] ) ? $json['data'] : null,
			'total' => isset( $json['total'] ) ? (int) $json['total'] : null,
			'msg'   => $msg,
		);
	}

	/**
	 * Turn a status code into a message the site owner can act on.
	 *
	 * @param int    $status API status.
	 * @param string $fallback Message supplied by the API.
	 * @return string
	 */
	private function explain( $status, $fallback ) {
		switch ( $status ) {
			case 401:
				return __( 'The API key was rejected. Generate a new key in Skeduvo and paste it here.', 'skeduvo-booking' );
			case 403:
				return __( 'This API key is not allowed to read the workspace settings.', 'skeduvo-booking' );
			case 404:
				return __( 'Workspace not found. Check that the API key belongs to an existing account.', 'skeduvo-booking' );
			default:
				return '' !== $fallback ? $fallback : __( 'The Skeduvo API returned an error.', 'skeduvo-booking' );
		}
	}

	/**
	 * Read the tenant the API key belongs to.
	 *
	 * @return array|WP_Error
	 */
	public function get_tenant() {
		return $this->request( 'GET', '/api/tenant/settings' );
	}
}
