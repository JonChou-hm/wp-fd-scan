<?php
/**
 * HTTP client for the Kairopop API.
 *
 * @package Kairopop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends (signed) requests to {KAIROPOP_API_URL}/api/v1/*.
 */
class Kairopop_Api_Client {

	/**
	 * Calls the API.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Path under /api/v1/, e.g. "discounts".
	 * @param array  $args   {
	 *     @type array|string|null $body      JSON body (array) or raw body (string).
	 *     @type string            $query     Raw query string, without "?".
	 *     @type bool              $signed    Sign with the site secret (default true).
	 *     @type string            $user      "wp:<id>" for admin requests.
	 *     @type string            $client_ip Shopper IP for storefront requests.
	 *     @type int               $timeout   Seconds (default 15).
	 * }
	 * @return array{status:int,data:mixed}|WP_Error
	 */
	public static function request( $method, $route, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'body'      => null,
				'query'     => '',
				'signed'    => true,
				'user'      => '',
				'client_ip' => '',
				'timeout'   => 15,
			)
		);

		$url = untrailingslashit( KAIROPOP_API_URL ) . '/api/v1/' . ltrim( $route, '/' );
		if ( '' !== $args['query'] ) {
			$url .= '?' . $args['query'];
		}

		$body = $args['body'];
		if ( is_array( $body ) ) {
			$body = wp_json_encode( $body );
		}
		$body = null === $body ? '' : (string) $body;

		$headers = array(
			'Accept'                  => 'application/json',
			'Content-Type'            => 'application/json',
			'Accept-Language'         => str_replace( '_', '-', get_user_locale() ),
			'X-Kairopop-Plugin-Version' => KAIROPOP_VERSION,
		);

		if ( $args['signed'] ) {
			$store  = Kairopop_Connection::store_id();
			$secret = Kairopop_Connection::site_secret();
			if ( ! $store || ! $secret ) {
				return new WP_Error( 'kairopop_not_connected', __( 'The store is not connected to Kairopop.', 'kairopop' ) );
			}
			$headers += Kairopop_Signer::headers(
				$secret,
				array(
					'method'    => $method,
					'path'      => (string) wp_parse_url( $url, PHP_URL_PATH ),
					'query'     => $args['query'],
					'store'     => $store,
					'body'      => $body,
					'user'      => $args['user'],
					'client_ip' => $args['client_ip'],
				)
			);
		}

		$response = wp_remote_request(
			$url,
			array(
				'method'  => strtoupper( $method ),
				'headers' => $headers,
				'body'    => '' === $body ? null : $body,
				'timeout' => $args['timeout'],
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'kairopop_api_unreachable',
				__( 'Kairopop could not be reached. Try again in a moment.', 'kairopop' ),
				array( 'reason' => $response->get_error_message() )
			);
		}

		$raw  = wp_remote_retrieve_body( $response );
		$type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		$json = '' === $type || false !== stripos( $type, 'json' );
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'data'   => '' === $raw || ! $json ? null : json_decode( $raw, true ),
			// Files (the leads export) pass through as they came.
			'file'   => $json ? null : array(
				'body'        => $raw,
				'type'        => $type,
				'disposition' => (string) wp_remote_retrieve_header( $response, 'content-disposition' ),
			),
		);
	}

	/**
	 * Same as request(), but a non-2xx answer becomes a WP_Error carrying the API error code.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Path under /api/v1/.
	 * @param array  $args   See request().
	 * @return mixed|WP_Error Decoded body.
	 */
	public static function call( $method, $route, array $args = array() ) {
		$result = self::request( $method, $route, $args );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['status'] >= 200 && $result['status'] < 300 ) {
			return $result['data'];
		}
		$error = isset( $result['data']['error'] ) && is_array( $result['data']['error'] ) ? $result['data']['error'] : array();
		return new WP_Error(
			isset( $error['code'] ) ? (string) $error['code'] : 'kairopop_api_error',
			isset( $error['message'] ) ? (string) $error['message'] : __( 'Kairopop returned an error.', 'kairopop' ),
			array( 'status' => $result['status'] )
		);
	}
}
