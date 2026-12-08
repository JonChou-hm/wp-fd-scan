<?php
/**
 * HTTP calls to PotatOS (/api/ext/v1).
 *
 * @package PotatOS_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Potatos_Client {

	/**
	 * Call PotatOS. The key is only ever sent in the Authorization header and is never logged.
	 *
	 * @param string     $method GET or POST.
	 * @param string     $path   Path under /api/ext/v1, like "/me".
	 * @param array|null $body   JSON body.
	 * @param string     $key    API key (defaults to the saved one).
	 * @return array {status, code, error, problems, body, retry_after}; a network failure is status 0.
	 */
	public static function request( $method, $path, $body = null, $key = '' ) {
		if ( '' === $key ) {
			$key = Potatos_Settings::api_key();
		}
		$wp = isset( $GLOBALS['wp_version'] ) ? $GLOBALS['wp_version'] : '';
		$wc = defined( 'WC_VERSION' ) ? WC_VERSION : '';
		$args = array(
			'method'  => $method,
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
				'User-Agent'    => 'PotatOS-WooCommerce/' . POTATOS_WC_VERSION . ' (WordPress ' . $wp . '; WooCommerce ' . $wc . ')',
			),
			'sslverify' => true,
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$out = array(
			'status'      => 0,
			'code'        => '',
			'error'       => '',
			'problems'    => array(),
			'body'        => array(),
			'retry_after' => 0,
		);
		$response = wp_remote_request( Potatos_Settings::api_base() . $path, $args );
		if ( is_wp_error( $response ) ) {
			$out['error'] = $response->get_error_message();
			return $out;
		}
		$out['status'] = (int) wp_remote_retrieve_response_code( $response );
		$decoded       = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $decoded ) ) {
			$out['body'] = $decoded;
			if ( isset( $decoded['code'] ) ) {
				$out['code'] = (string) $decoded['code'];
			}
			if ( isset( $decoded['error'] ) ) {
				$out['error'] = (string) $decoded['error'];
			}
			if ( isset( $decoded['problems'] ) && is_array( $decoded['problems'] ) ) {
				$out['problems'] = $decoded['problems'];
			}
		}
		$out['retry_after'] = (int) wp_remote_retrieve_header( $response, 'retry-after' );
		return $out;
	}

	/**
	 * Test the key: GET /me.
	 *
	 * @param string $key Key to test (defaults to the saved one).
	 * @return array See request().
	 */
	public static function me( $key = '' ) {
		return self::request( 'GET', '/me', null, $key );
	}
}
