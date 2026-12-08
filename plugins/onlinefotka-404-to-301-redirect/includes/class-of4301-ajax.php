<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Ajax {

	public static function init(): void {
		$actions = [
			'of4301_save_redirect',
			'of4301_delete_redirect',
			'of4301_delete_log',
			'of4301_delete_logs_bulk',
			'of4301_clear_logs',
			'of4301_toggle_redirect',
			'of4301_reorder_redirects',
			'of4301_export_logs',
			'of4301_export_redirects',
			'of4301_import_redirects',
			'of4301_bulk_create_redirects',
			'of4301_gsc_fetch',
			'of4301_gsc_import',
			'of4301_gsc_disconnect',
			'of4301_gsc_list_sites',
			'of4301_rebuild_url_index',
			'of4301_check_destinations',
		];
		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_' . $action, [ self::class, str_replace( 'of4301_', 'handle_', $action ) ] );
		}
	}

	// ── Redirects ─────────────────────────────────────────────────────────────

	public static function handle_save_redirect(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();

		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$data = [
			'source'      => sanitize_text_field( wp_unslash( $_POST['source'] ?? '' ) ),
			'destination' => esc_url_raw( wp_unslash( $_POST['destination'] ?? '' ) ),
			'match_type'  => sanitize_key( $_POST['match_type'] ?? 'exact' ),
			'http_code'   => absint( $_POST['http_code'] ?? 301 ),
			'enabled'     => (int) ( ! empty( $_POST['enabled'] ) ),
		];

		if ( ! $data['source'] || ! $data['destination'] ) {
			wp_send_json_error( [ 'message' => __( 'Source and destination are required.', 'onlinefotka-404-to-301-redirect' ) ] );
		}

		if ( $id ) {
			OF4301_Redirects::update( $id, $data );
			wp_send_json_success( [ 'message' => __( 'Redirect updated.', 'onlinefotka-404-to-301-redirect' ) ] );
		} else {
			$new_id = OF4301_Redirects::insert( $data );
			wp_send_json_success( [ 'id' => $new_id, 'message' => __( 'Redirect added.', 'onlinefotka-404-to-301-redirect' ) ] );
		}
	}

	public static function handle_delete_redirect(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();
		$id = absint( $_POST['id'] ?? 0 );
		OF4301_Redirects::delete( $id );
		wp_send_json_success();
	}

	public static function handle_toggle_redirect(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();
		$id      = absint( $_POST['id'] ?? 0 );
		$enabled = (int) ( ! empty( $_POST['enabled'] ) );
		$rule    = OF4301_Redirects::get( $id );
		if ( $rule ) {
			OF4301_Redirects::update( $id, array_merge( $rule, [ 'enabled' => $enabled ] ) );
		}
		wp_send_json_success();
	}

	public static function handle_reorder_redirects(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();
		$order = array_map( 'absint', (array) ( $_POST['order'] ?? [] ) );
		foreach ( $order as $sort => $id ) {
			$rule = OF4301_Redirects::get( $id );
			if ( $rule ) {
				OF4301_Redirects::update( $id, array_merge( $rule, [ 'sort_order' => $sort ] ) );
			}
		}
		wp_send_json_success();
	}

	public static function handle_export_redirects(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();
		$csv = OF4301_Redirects::export_csv();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="of4301-redirects-' . wp_date( 'Y-m-d' ) . '.csv"' );
		echo $csv; // phpcs:ignore
		exit;
	}

	public static function handle_import_redirects(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();
		if ( empty( $_FILES['csv_file']['tmp_name'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No file uploaded.', 'onlinefotka-404-to-301-redirect' ) ] );
		}
		$content = file_get_contents( sanitize_text_field( $_FILES['csv_file']['tmp_name'] ) );
		$count   = OF4301_Redirects::import_csv( $content );
		wp_send_json_success( [
			'message' => sprintf(
				/* translators: %d: number of redirects imported */
				__( '%d redirect(s) imported successfully.', 'onlinefotka-404-to-301-redirect' ),
				$count
			),
		] );
	}

	// ── Logs ──────────────────────────────────────────────────────────────────

	public static function handle_delete_log(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();
		OF4301_Logger::delete( absint( $_POST['id'] ?? 0 ) );
		wp_send_json_success();
	}

	public static function handle_delete_logs_bulk(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();
		$ids = array_map( 'absint', (array) ( $_POST['ids'] ?? [] ) );
		$n   = OF4301_Logger::delete_bulk( $ids );
		wp_send_json_success( [ 'deleted' => $n ] );
	}

	public static function handle_clear_logs(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();
		OF4301_Logger::clear_all();
		wp_send_json_success( [ 'message' => __( 'All logs cleared.', 'onlinefotka-404-to-301-redirect' ) ] );
	}

	public static function handle_export_logs(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();
		$csv = OF4301_Logger::export_csv();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="of4301-logs-' . wp_date( 'Y-m-d' ) . '.csv"' );
		echo $csv; // phpcs:ignore
		exit;
	}

	// ── Feature #2: Bulk create redirects from logs ───────────────────────────

	public static function handle_bulk_create_redirects(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();

		$items = (array) ( $_POST['items'] ?? [] );
		if ( empty( $items ) ) {
			wp_send_json_error( [ 'message' => __( 'No items provided.', 'onlinefotka-404-to-301-redirect' ) ] );
		}

		$created = 0;
		foreach ( $items as $item ) {
			$source = sanitize_text_field( wp_unslash( $item['source'] ?? '' ) );
			$dest   = esc_url_raw( wp_unslash( $item['destination'] ?? '' ) );
			if ( ! $source || ! $dest ) {
				continue;
			}
			OF4301_Redirects::insert( [
				'source'      => $source,
				'destination' => $dest,
				'match_type'  => 'exact',
				'http_code'   => 301,
				'enabled'     => 1,
			] );
			$created++;
		}

		wp_send_json_success( [
			'created' => $created,
			'message' => sprintf(
				/* translators: %d: number of redirects created */
				__( '%d redirect(s) created successfully.', 'onlinefotka-404-to-301-redirect' ),
				$created
			),
		] );
	}

	// ── Feature #11: GSC ──────────────────────────────────────────────────────

	public static function handle_gsc_fetch(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();

		if ( ! OF4301_GSC::is_connected() ) {
			wp_send_json_error( [ 'message' => __( 'Not connected to Google Search Console.', 'onlinefotka-404-to-301-redirect' ) ] );
		}

		$days  = min( 90, absint( $_POST['days'] ?? 90 ) );
		$limit = min( 500, absint( $_POST['limit'] ?? 200 ) );
		$urls  = OF4301_GSC::get_not_found_urls( $days, $limit );

		// Check for a validation error returned from get_not_found_urls().
		if ( isset( $urls['__error'] ) ) {
			wp_send_json_error( [ 'message' => $urls['__error'] ] );
		}

		wp_send_json_success( [ 'urls' => $urls, 'count' => count( $urls ) ] );
	}

	public static function handle_gsc_import(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();

		$urls = (array) ( $_POST['urls'] ?? [] );
		if ( empty( $urls ) ) {
			wp_send_json_error( [ 'message' => __( 'No URLs to import.', 'onlinefotka-404-to-301-redirect' ) ] );
		}

		$imported = 0;
		foreach ( $urls as $url ) {
			$source = sanitize_text_field( wp_unslash( $url ) );
			if ( ! $source ) {
				continue;
			}
			OF4301_Logger::log( $source );
			$imported++;
		}

		wp_send_json_success( [
			'imported' => $imported,
			'message'  => sprintf(
				/* translators: %d: number of URLs imported */
				__( '%d URL(s) imported to logs.', 'onlinefotka-404-to-301-redirect' ),
				$imported
			),
		] );
	}

	public static function handle_gsc_list_sites(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();

		if ( ! OF4301_GSC::is_connected() ) {
			wp_send_json_error( [ 'message' => __( 'Not connected to Google Search Console.', 'onlinefotka-404-to-301-redirect' ) ] );
		}

		$sites = OF4301_GSC::list_sites();
		if ( isset( $sites['__error'] ) ) {
			wp_send_json_error( [ 'message' => $sites['__error'] ] );
		}
		wp_send_json_success( [ 'sites' => $sites ] );
	}

	public static function handle_gsc_disconnect(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();
		OF4301_GSC::disconnect();
		wp_send_json_success( [ 'message' => __( 'Disconnected from Google Search Console.', 'onlinefotka-404-to-301-redirect' ) ] );
	}

	// ── Dead destination check ────────────────────────────────────────────────

	public static function handle_check_destinations(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();

		set_time_limit( 120 );
		$results = OF4301_Dead_Check::run_check();

		$dead  = count( array_filter( $results, fn( $r ) => $r['status'] === 'dead' ) );
		$error = count( array_filter( $results, fn( $r ) => $r['status'] === 'error' ) );
		$ok    = count( $results ) - $dead - $error;

		wp_send_json_success( [
			'results' => $results,
			'summary' => compact( 'ok', 'dead', 'error' ),
		] );
	}

	// ── Feature #1: Rebuild URL index ─────────────────────────────────────────

	public static function handle_rebuild_url_index(): void {
		self::check_nonce( 'of4301_nonce' );
		self::check_cap();
		OF4301_Suggestions::invalidate();
		$count = OF4301_Suggestions::index_count();
		wp_send_json_success( [
			'count'   => $count,
			'message' => sprintf(
				/* translators: %d: number of URLs in index */
				__( 'URL index rebuilt — %d URLs indexed.', 'onlinefotka-404-to-301-redirect' ),
				$count
			),
		] );
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	private static function check_nonce( string $action ): void {
		if ( ! check_ajax_referer( $action, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed.', 'onlinefotka-404-to-301-redirect' ) ], 403 );
		}
	}

	private static function check_cap(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'onlinefotka-404-to-301-redirect' ) ], 403 );
		}
	}
}
