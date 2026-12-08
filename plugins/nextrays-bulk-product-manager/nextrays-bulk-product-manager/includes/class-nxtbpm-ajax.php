<?php
/**
 * AJAX handlers for Nextrays Bulk Product Manager.
 *
 * FREE VERSION (wordpress.org): three actions — nxtbpm_bulk_apply (chunked
 * bulk runs), nxtbpm_csv_export (stream a CSV download for an
 * explicit ID list) and nxtbpm_get_all_ids (helper for "Export all
 * products" — returns every product ID so the CLIENT holds the explicit
 * list; the server never re-derives a product set from filters). Bulk
 * delete, duplication, CSV import, undo and history are Pro features
 * and are not present in this code at all.
 *
 * Every handler requires a valid nxtbpm_nonce nonce and the
 * manage_woocommerce capability.
 *
 * @package Bulk_Product_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX endpoints for bulk operations and CSV export.
 */
class NXTBPM_Ajax {

	/**
	 * Guard against double registration.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Register all AJAX actions.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		$actions = array(
			'nxtbpm_bulk_apply',
			'nxtbpm_csv_export',
			'nxtbpm_get_all_ids',
		);
		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $action ) );
		}
	}

	/**
	 * Shared guard: nonce + capability. Dies with a JSON error on failure.
	 *
	 * @return void
	 */
	private static function check_access() {
		check_ajax_referer( 'nxtbpm_nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to manage products.', 'nextrays-bulk-product-manager' ),
				),
				403
			);
		}
	}

	/**
	 * Read an explicit list of product IDs from the request.
	 *
	 * @param string $key Request key (default 'ids').
	 * @return int[]
	 */
	private static function request_ids( $key = 'ids' ) {
		$raw = isset( $_REQUEST[ $key ] ) ? wp_unslash( $_REQUEST[ $key ] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended — nonce verified in check_access().
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) );
	}

	// ------------------------------------------------------------------
	// Bulk apply (chunked)
	// ------------------------------------------------------------------

	/**
	 * Apply one chunk (25 products) of a bulk edit run.
	 *
	 * Request: ids[] (full explicit list), operations (JSON), offset,
	 * run_id (client-generated run key), total.
	 * Response: {done (processed count), total, updated (count),
	 * errors[], notices[], run_id}.
	 *
	 * Partial results are accumulated in a transient keyed by run_id so
	 * the final chunk reports the whole run's totals.
	 *
	 * @return void
	 */
	public static function nxtbpm_bulk_apply() {
		self::check_access();

		if ( ! class_exists( 'NXTBPM_Bulk' ) ) {
			wp_send_json_error( array( 'message' => __( 'The bulk engine is not available.', 'nextrays-bulk-product-manager' ) ) );
		}

		$ids        = self::request_ids();
		$operations = isset( $_POST['operations'] ) ? wp_unslash( $_POST['operations'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing — nonce verified in check_access().
		$offset     = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing — nonce verified in check_access().
		$total      = isset( $_POST['total'] ) ? absint( $_POST['total'] ) : count( $ids ); // phpcs:ignore WordPress.Security.NonceVerification.Missing — nonce verified in check_access().
		$run_id     = isset( $_POST['run_id'] ) ? sanitize_key( wp_unslash( $_POST['run_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing — nonce verified in check_access().

		if ( empty( $ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No products selected.', 'nextrays-bulk-product-manager' ) ) );
		}

		if ( '' === $run_id ) {
			$run_id = 'run_' . wp_generate_password( 10, false );
		}

		if ( is_string( $operations ) ) {
			$operations = json_decode( $operations, true );
		}
		$operations = NXTBPM_Bulk::sanitize_operations( $operations );
		if ( is_wp_error( $operations ) ) {
			wp_send_json_error( array( 'message' => $operations->get_error_message() ) );
		}

		$chunk_size = NXTBPM_Bulk::CHUNK_SIZE;
		$chunk      = array_slice( $ids, $offset, $chunk_size );
		$is_final   = ( $offset + count( $chunk ) ) >= $total;

		$result = NXTBPM_Bulk::apply_bulk( $chunk, $operations );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// Accumulate this chunk's results in the run transient.
		$transient_key = 'nxtbpm_run_' . $run_id;
		$accumulated   = get_transient( $transient_key );
		if ( ! is_array( $accumulated ) ) {
			$accumulated = array(
				'updated' => array(),
				'errors'  => array(),
				'notices' => array(),
			);
		}
		$accumulated['updated'] = array_values( array_unique( array_merge( $accumulated['updated'], $result['updated'] ) ) );
		$accumulated['errors']  = array_merge( $accumulated['errors'], $result['errors'] );
		if ( ! empty( $result['notices'] ) ) {
			$accumulated['notices'] = array_merge( $accumulated['notices'], $result['notices'] );
		}
		if ( $is_final ) {
			delete_transient( $transient_key );
		} else {
			set_transient( $transient_key, $accumulated, HOUR_IN_SECONDS );
		}

		wp_send_json_success(
			array(
				'done'    => min( $total, $offset + count( $chunk ) ),
				'total'   => $total,
				'updated' => count( $accumulated['updated'] ),
				'errors'  => $accumulated['errors'],
				'notices' => $accumulated['notices'],
				'run_id'  => $run_id,
			)
		);
	}

	// ------------------------------------------------------------------
	// CSV export
	// ------------------------------------------------------------------

	/**
	 * Stream a CSV export for an explicit list of product IDs.
	 *
	 * 'all' is NOT resolved server-side: the client must send the explicit
	 * ids (it resolves "all products" via nxtbpm_get_all_ids first).
	 *
	 * @return void
	 */
	public static function nxtbpm_csv_export() {
		self::check_access();

		$raw_ids = isset( $_REQUEST['ids'] ) ? wp_unslash( $_REQUEST['ids'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended — nonce verified in check_access().
		if ( is_string( $raw_ids ) && 'all' === strtolower( trim( $raw_ids ) ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Export needs an explicit list of product IDs. Resolve "all products" in the browser first.', 'nextrays-bulk-product-manager' ),
				)
			);
		}

		$ids = self::request_ids();

		if ( empty( $ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No products selected for export.', 'nextrays-bulk-product-manager' ) ) );
		}

		if ( ! class_exists( 'NXTBPM_CSV' ) ) {
			wp_send_json_error( array( 'message' => __( 'The CSV engine is not available.', 'nextrays-bulk-product-manager' ) ) );
		}

		$csv = NXTBPM_CSV::export( $ids );
		if ( is_wp_error( $csv ) ) {
			wp_send_json_error( array( 'message' => $csv->get_error_message() ) );
		}

		$filename = 'bulk-products-' . gmdate( 'Ymd-His' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $csv ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — CSV download, already formatted.
		echo $csv;
		exit;
	}

	// ------------------------------------------------------------------
	// ID helper (client-side "all products" resolution)
	// ------------------------------------------------------------------

	/**
	 * Return every product ID in the store (all statuses except trash).
	 * Used by the client to resolve "Export all products" into an explicit
	 * id list — the server never applies filters here.
	 *
	 * @return void
	 */
	public static function nxtbpm_get_all_ids() {
		self::check_access();

		$ids = wc_get_products(
			array(
				'limit'   => -1,
				'status'  => array( 'publish', 'draft', 'pending', 'private' ),
				'return'  => 'ids',
				'orderby' => 'id',
				'order'   => 'ASC',
			)
		);

		wp_send_json_success(
			array(
				'ids'   => array_map( 'absint', (array) $ids ),
				'count' => count( (array) $ids ),
			)
		);
	}
}

// Self-register when the file is loaded (guarded against double registration).
NXTBPM_Ajax::init();
