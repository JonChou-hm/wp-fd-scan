<?php
/**
 * REST Response Trait
 *
 * @package WPBitsBlockStudio\Traits
 */

namespace WPBitsBlockStudio\Traits;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trait for standardized REST API responses
 */
trait RestResponse {

	/**
	 * Success response
	 *
	 * @param mixed  $data    Response data.
	 * @param string $message Success message.
	 * @param int    $status  HTTP status code.
	 * @return \WP_REST_Response
	 */
	protected function success_response( $data = null, $message = '', $status = 200 ) {
		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => $message,
				'data'    => $data,
			),
			$status
		);
	}

	/**
	 * Error response
	 *
	 * @param string $message Error message.
	 * @param int    $status  HTTP status code.
	 * @param mixed  $data    Additional error data.
	 * @return \WP_REST_Response
	 */
	protected function error_response( $message = '', $status = 400, $data = null ) {
		return new \WP_REST_Response(
			array(
				'success' => false,
				'message' => $message,
				'data'    => $data,
			),
			$status
		);
	}

	/**
	 * Validation error response
	 *
	 * @param array $errors Validation errors.
	 * @return \WP_REST_Response
	 */
	protected function validation_error_response( $errors = array() ) {
		return $this->error_response(
			__( 'Validation failed.', 'wpbits-block-studio' ),
			422,
			array( 'errors' => $errors )
		);
	}
}
