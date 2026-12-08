<?php
/**
 * Calls the ADAComply connect API once, with the admin's API key.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * POST {API_BASE}/api/v1/wordpress/connect. The API key is used once and never stored.
 */
final class ADAComply_Connect_Client {

	/**
	 * Connect this site.
	 *
	 * @param string $api_key ADAComply API key.
	 * @return array|WP_Error array( client_id, secret, dashboard_url, crawl ).
	 */
	public static function connect( $api_key ) {
		$endpoint = ADAComply_Settings::api_base() . '/api/v1/wordpress/connect';
		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'connector_url'  => ADAComply_Settings::connector_url(),
						'site_url'       => home_url(),
						'plugin_version' => ADACOMPLY_PLUGIN_VERSION,
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			ADAComply_Logger::error( 'Connect: could not reach ' . $endpoint . ': ' . $response->get_error_message() );
			return new WP_Error(
				'connect_unreachable',
				/* translators: %s: error message. */
				sprintf( __( 'Could not reach ADAComply: %s', 'adacomply-pdf-connector' ), $response->get_error_message() )
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data = is_array( $data ) ? $data : array();
		if ( 201 !== $code && 200 !== $code ) {
			ADAComply_Logger::warning( sprintf( 'Connect refused: HTTP %d %s', $code, isset( $data['code'] ) ? (string) $data['code'] : '' ) );
			return new WP_Error( 'connect_refused', self::error_message( $data, $code ) );
		}
		return self::parse_success( $data );
	}

	/**
	 * Human error text from the API body.
	 *
	 * @param array $data Decoded body.
	 * @param int   $code HTTP status.
	 * @return string
	 */
	private static function error_message( array $data, $code ) {
		foreach ( array( 'error', 'message' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
				return $data[ $key ];
			}
		}
		/* translators: %d: HTTP status code. */
		return sprintf( __( 'ADAComply refused the connection (HTTP %d).', 'adacomply-pdf-connector' ), $code );
	}

	/**
	 * Check the success body.
	 *
	 * @param array $data Decoded body.
	 * @return array|WP_Error
	 */
	private static function parse_success( array $data ) {
		$client_id = isset( $data['client_id'] ) ? (int) $data['client_id'] : 0;
		$secret    = ( isset( $data['secret'] ) && is_string( $data['secret'] ) ) ? $data['secret'] : '';
		$dashboard = ( isset( $data['dashboard_url'] ) && is_string( $data['dashboard_url'] ) ) ? esc_url_raw( $data['dashboard_url'], array( 'http', 'https' ) ) : '';
		if ( $client_id <= 0 || '' === $secret ) {
			ADAComply_Logger::error( 'Connect: success answer had no client_id or secret' );
			return new WP_Error( 'connect_bad_response', __( 'ADAComply sent an answer this plugin cannot read. Please try again or contact support.', 'adacomply-pdf-connector' ) );
		}
		return array(
			'client_id'     => $client_id,
			'secret'        => $secret,
			'dashboard_url' => $dashboard,
			'crawl'         => isset( $data['crawl'] ) ? sanitize_key( (string) $data['crawl'] ) : '',
		);
	}
}
