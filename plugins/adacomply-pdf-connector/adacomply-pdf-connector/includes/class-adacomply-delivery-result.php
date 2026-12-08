<?php
/**
 * Builds delivery answers (contract section 2, Response).
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Each answer is array( 'http' => int, 'body' => array ).
 */
final class ADAComply_Delivery_Result {

	/**
	 * Final success.
	 *
	 * @param int         $file_id   ADAComply file ID.
	 * @param string|null $final_url Where the document lives now.
	 * @return array
	 */
	public static function success( $file_id, $final_url ) {
		return array(
			'http' => 200,
			'body' => array(
				'status'    => 'success',
				'final_url' => $final_url,
				'file_id'   => (int) $file_id,
			),
		);
	}

	/**
	 * Final failure. ADAComply does not retry it.
	 *
	 * @param int    $file_id ADAComply file ID.
	 * @param string $reason  Short token shown to operators.
	 * @return array
	 */
	public static function failure( $file_id, $reason ) {
		ADAComply_Logger::warning( sprintf( 'Delivery file_id=%d failed: %s', (int) $file_id, $reason ) );
		return array(
			'http' => 200,
			'body' => array(
				'status'  => 'failure',
				'reason'  => $reason,
				'file_id' => (int) $file_id,
			),
		);
	}

	/**
	 * Temporary problem. HTTP 503 so ADAComply retries.
	 *
	 * @param int    $file_id ADAComply file ID.
	 * @param string $reason  Short token.
	 * @return array
	 */
	public static function retry( $file_id, $reason ) {
		ADAComply_Logger::warning( sprintf( 'Delivery file_id=%d will be retried: %s', (int) $file_id, $reason ) );
		return array(
			'http' => 503,
			'body' => array(
				'error'   => $reason,
				'file_id' => (int) $file_id,
			),
		);
	}
}
