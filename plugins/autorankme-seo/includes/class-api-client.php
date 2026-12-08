<?php
/**
 * Outbound HTTP client for talking to the AutoRankMe SaaS API.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_API_Client {

	/**
	 * POST a JSON payload to an AutoRankMe API endpoint with the user's token.
	 *
	 * @param string $path  Path beginning with /.
	 * @param array  $body  Associative array → JSON.
	 * @return array|WP_Error Decoded response array, or WP_Error on failure.
	 */
	public static function post( $path, $body = array() ) {
		return self::request( 'POST', $path, $body );
	}

	public static function get( $path, $query = array() ) {
		return self::request( 'GET', $path, $query );
	}

	private static function request( $method, $path, $payload ) {
		$token = Autorankme_Plugin::get_token();
		if ( empty( $token ) ) {
			return new WP_Error( 'autorankme_no_token', __( 'API token not configured.', 'autorankme-seo' ) );
		}

		$url  = AUTORANKME_API_BASE . $path;
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
				'User-Agent'    => 'AutoRankMe-WP-Plugin/' . AUTORANKME_VERSION,
			),
		);

		if ( 'GET' === $method && ! empty( $payload ) ) {
			$url = add_query_arg( $payload, $url );
		} elseif ( ! empty( $payload ) ) {
			$args['body'] = wp_json_encode( $payload );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );
		$data   = json_decode( $body, true );

		if ( $status >= 400 ) {
			$detail = is_array( $data ) && isset( $data['detail'] ) ? $data['detail'] : $body;
			return new WP_Error(
				'autorankme_api_error',
				sprintf( 'AutoRankMe API returned %d: %s', $status, wp_strip_all_tags( $detail ) ),
				array( 'status' => $status )
			);
		}

		return is_array( $data ) ? $data : array();
	}
}
