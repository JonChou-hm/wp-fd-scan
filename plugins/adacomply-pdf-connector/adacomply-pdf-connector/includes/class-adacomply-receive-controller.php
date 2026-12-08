<?php
/**
 * REST callbacks for /receive (health check and delivery).
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * GET is the health check. POST is one signed delivery.
 */
final class ADAComply_Receive_Controller {

	/**
	 * Health check (contract section 7). No auth.
	 *
	 * @return WP_REST_Response
	 */
	public static function health() {
		return new WP_REST_Response(
			array(
				'ok'               => true,
				'plugin_version'   => ADACOMPLY_PLUGIN_VERSION,
				'contract_version' => ADACOMPLY_CONTRACT_VERSION,
			),
			200
		);
	}

	/**
	 * One delivery (contract sections 2-6).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function receive( WP_REST_Request $request ) {
		if ( ! ADAComply_Settings::is_connected() ) {
			ADAComply_Logger::warning( 'Delivery refused: site is not connected' );
			return self::reply( array( 'error' => 'not_connected' ), 401 );
		}
		$raw = (string) $request->get_body();
		if ( ! ADAComply_Signature::verify_body( $raw, (string) $request->get_header( 'x_adacomply_signature' ) ) ) {
			ADAComply_Logger::warning( 'Delivery refused: bad signature, delivery ' . self::delivery_id( $request ) );
			return self::reply( array( 'error' => 'invalid_signature' ), 401 );
		}
		$payload = json_decode( $raw, true );
		if ( ! is_array( $payload ) ) {
			ADAComply_Logger::warning( 'Delivery refused: body is not a JSON object' );
			return self::reply( array( 'error' => 'invalid_json' ), 400 );
		}
		if ( ! ADAComply_Signature::is_fresh( isset( $payload['delivered_at'] ) ? $payload['delivered_at'] : null ) ) {
			ADAComply_Logger::warning( 'Delivery refused: delivered_at more than 5 minutes off' );
			return self::reply( array( 'error' => 'stale_delivered_at' ), 401 );
		}
		$first = ADAComply_Replay_Guard::first_time( self::delivery_id( $request ), (string) $request->get_header( 'x_adacomply_signature' ) );
		if ( null === $first ) {
			return self::reply( array( 'error' => 'try_again' ), 503 );
		}
		if ( ! $first ) {
			ADAComply_Logger::warning( 'Delivery refused: already received, delivery ' . self::delivery_id( $request ) );
			return self::reply( array( 'error' => 'replayed_delivery' ), 409 );
		}
		try {
			$result = ADAComply_Delivery_Handler::handle( $payload );
		} catch ( Throwable $e ) {
			ADAComply_Logger::error( 'Delivery crashed: ' . $e->getMessage() );
			$result = ADAComply_Delivery_Result::retry( isset( $payload['file_id'] ) ? (int) $payload['file_id'] : 0, 'internal_error' );
		}
		return self::reply( $result['body'], $result['http'] );
	}

	/**
	 * JSON reply that no cache keeps.
	 *
	 * @param array $body   Body.
	 * @param int   $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function reply( array $body, $status ) {
		$response = new WP_REST_Response( $body, $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Delivery UUID for log lines.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private static function delivery_id( WP_REST_Request $request ) {
		return sanitize_text_field( (string) $request->get_header( 'x_adacomply_delivery' ) );
	}
}
