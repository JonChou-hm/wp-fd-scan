<?php
/**
 * Standardized service responses.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Response
 */
class NXTAF_Response {


	/**
	 * Build a success response.
	 *
	 * @param  string $message Response message.
	 * @param  array  $data    Response payload.
	 * @return array<string, mixed>
	 */
	public static function success( $message = '', $data = array() ) {
		return array(
			'success' => true,
			'message' => $message,
			'data'    => $data,
			'errors'  => array(),
		);
	}

	/**
	 * Build an error response.
	 *
	 * @param  string $message Response message.
	 * @param  array  $errors  Error payload.
	 * @param  array  $data    Optional data payload.
	 * @return array<string, mixed>
	 */
	public static function error( $message = '', $errors = array(), $data = array() ) {
		return array(
			'success' => false,
			'message' => $message,
			'data'    => $data,
			'errors'  => $errors,
		);
	}

	/**
	 * Determine whether a response is successful.
	 *
	 * @param  array $response Response array.
	 * @return bool
	 */
	public static function is_success( $response ) {
		return ! empty( $response['success'] );
	}
}
