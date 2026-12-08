<?php
/**
 * EzyshopAI connector REST client (server-side only).
 *
 * All calls are made from the WordPress server with wp_remote_* — the connector
 * token is never exposed to the browser.
 *
 * @package EzyshopAI_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin wrapper around the EzyshopAI /api/connector-code/* endpoints.
 */
class EzyshopAI_Connector_API {

	/**
	 * Redeem a one-time connection code and bind the store.
	 *
	 * @param string $api_base    EzyshopAI base URL (e.g. https://ezyshopai.com).
	 * @param string $code        Connection code.
	 * @param string $platform    woocommerce|opencart.
	 * @param string $shop_domain Store domain.
	 * @param string $store_name  Store display name.
	 * @return array
	 */
	public static function redeem( $api_base, $code, $platform, $shop_domain, $store_name ) {
		return self::post(
			$api_base,
			'/api/connector-code/redeem',
			array(
				'code'        => $code,
				'platform'    => $platform,
				'shop_domain' => $shop_domain,
				'store_name'  => $store_name,
			)
		);
	}

	/**
	 * Query the connection status for a connector token.
	 *
	 * @param string $api_base EzyshopAI base URL.
	 * @param string $token    Connector token.
	 * @return array
	 */
	public static function status( $api_base, $token ) {
		return self::get( $api_base, '/api/connector-code/status', array( 'token' => $token ) );
	}

	/**
	 * Disconnect the store (delegates to the existing EzyshopAI unbind rules).
	 *
	 * @param string $api_base EzyshopAI base URL.
	 * @param string $token    Connector token.
	 * @param string $reason   Optional reason.
	 * @return array
	 */
	public static function unbind( $api_base, $token, $reason = '' ) {
		return self::post(
			$api_base,
			'/api/connector-code/unbind',
			array(
				'token'  => $token,
				'reason' => $reason,
			)
		);
	}

	/**
	 * POST JSON helper.
	 *
	 * @param string $api_base Base URL.
	 * @param string $path     Path.
	 * @param array  $body     Body.
	 * @return array
	 */
	private static function post( $api_base, $path, $body ) {
		$url = rtrim( $api_base, '/' ) . $path;
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		return self::parse( $res );
	}

	/**
	 * GET JSON helper.
	 *
	 * @param string $api_base Base URL.
	 * @param string $path     Path.
	 * @param array  $query    Query args.
	 * @return array
	 */
	private static function get( $api_base, $path, $query ) {
		$url = add_query_arg( $query, rtrim( $api_base, '/' ) . $path );
		$res = wp_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		return self::parse( $res );
	}

	/**
	 * Normalise a wp_remote_* response into a plain array.
	 *
	 * @param array|WP_Error $res Response.
	 * @return array
	 */
	private static function parse( $res ) {
		if ( is_wp_error( $res ) ) {
			return array(
				'ok'      => false,
				'status'  => 0,
				'code'    => 'NETWORK_ERROR',
				'message' => $res->get_error_message(),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $res );
		$raw    = wp_remote_retrieve_body( $res );
		$data   = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		if ( $status >= 200 && $status < 300 ) {
			return array(
				'ok'     => true,
				'status' => $status,
				'data'   => $data,
			);
		}

		return array(
			'ok'      => false,
			'status'  => $status,
			'code'    => isset( $data['error'] ) ? $data['error'] : 'HTTP_' . $status,
			'message' => isset( $data['message'] ) ? $data['message'] : __( 'The EzyshopAI request failed.', 'ezyshopai-connector' ),
			'data'    => $data,
		);
	}
}