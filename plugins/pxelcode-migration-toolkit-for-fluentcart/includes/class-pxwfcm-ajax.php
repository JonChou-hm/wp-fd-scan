<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXWFCM_Ajax {

	public function __construct() {
		add_action( 'wp_ajax_pxwfcm_get_counts', array( $this, 'get_counts' ) );
		add_action( 'wp_ajax_pxwfcm_run_batch', array( $this, 'run_batch' ) );
		add_action( 'wp_ajax_pxwfcm_get_logs', array( $this, 'get_logs' ) );
		add_action( 'wp_ajax_pxwfcm_reset', array( $this, 'reset' ) );
		add_action( 'wp_ajax_pxwfcm_save_fulfillment_override', array( $this, 'save_fulfillment_override' ) );
		add_action( 'wp_ajax_pxwfcm_fix_fulfillment', array( $this, 'fix_fulfillment' ) );
		add_action( 'wp_ajax_pxwfcm_fix_external', array( $this, 'fix_external' ) );
		add_action( 'wp_ajax_pxwfcm_reset_products', array( $this, 'reset_products' ) );
		add_action( 'wp_ajax_pxwfcm_delete_customers', array( $this, 'delete_customers' ) );
		add_action( 'wp_ajax_pxwfcm_fix_prices', array( $this, 'fix_prices' ) );
		add_action( 'wp_ajax_pxwfcm_fix_stock', array( $this, 'fix_stock' ) );
		add_action( 'wp_ajax_pxwfcm_delete_all_customers', array( $this, 'delete_all_customers' ) );
		add_action( 'wp_ajax_pxwfcm_preflight', array( $this, 'preflight' ) );
	}

	public function preflight() {
		$this->check();
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Preflight scans the whole catalog/order history in one request and can take a while on large stores; raising the limit (best-effort, suppressed if disabled by the host) avoids a false "failure" on slow hosts without affecting other requests.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 );
		}
		wp_send_json_success( PXWFCM_Preflight::run() );
	}

	/**
	 * Broader than delete_customers(): removes every FluentCart customer
	 * regardless of whether it matches anything currently in WooCommerce
	 * (useful when FluentCart has leftover/orphaned test data from an
	 * earlier run). Still skips any customer with orders attached.
	 */
	public function delete_all_customers() {
		$this->check();
		global $wpdb;

		$customers_table = PXWFCM_Helper::table( 'customers' );
		$addr_table      = PXWFCM_Helper::table( 'customer_addresses' );
		$orders_table    = PXWFCM_Helper::table( 'orders' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input); one-off admin action, not worth caching.
		$all_ids = $wpdb->get_col( "SELECT id FROM {$customers_table}" );

		$deleted = 0;
		$skipped_has_orders = 0;
		$failed  = 0;

		foreach ( $all_ids as $cid ) {
			$cid = (int) $cid;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			$has_orders = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$orders_table} WHERE customer_id = %d", $cid )
			);
			if ( $has_orders ) {
				$skipped_has_orders++;
				continue;
			}

			$wpdb->delete( $addr_table, array( 'customer_id' => $cid ) );
			$wpdb->delete( $customers_table, array( 'id' => $cid ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input); confirms the delete() call above actually removed the row.
			$still_there = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$customers_table} WHERE id = %d", $cid )
			);
			if ( $still_there ) {
				$failed++;
				$this->log( 'customer', "Failed to delete customer #{$cid}: " . ( $wpdb->last_error ?: 'row still present after DELETE, no DB error reported' ), 'error' );
			} else {
				$deleted++;
			}
		}

		PXWFCM_Helper::reset_entities( array( 'customer', 'customer_by_user', 'customer_by_email_hash' ) );
		delete_option( PXWFCM_Customer_Migrator::CACHE_KEY );

		$message = "Deleted {$deleted} customers (all FluentCart customers, regardless of origin)";
		if ( $skipped_has_orders ) {
			$message .= " — skipped {$skipped_has_orders} that have orders attached";
		}
		if ( $failed ) {
			$message .= " — {$failed} FAILED to delete (see log)";
		}
		$message .= '. Run Step 1 to recreate from current WooCommerce data.';

		PXWFCM_Helper::log( 'customer', $message );
		wp_send_json_success( array( 'message' => $message ) );
	}

	public function fix_prices() {
		$this->check();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via $this->check() -> check_ajax_referer( 'pxwfcm_nonce', 'nonce' ).
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$migrator = new PXWFCM_Product_Migrator();
		$total    = $migrator->total_variations_mapped();
		$result   = $migrator->fix_prices_batch( $offset, PXWFCM_BATCH_SIZE );
		$next     = $offset + PXWFCM_BATCH_SIZE;

		wp_send_json_success(
			array(
				'total'       => $total,
				'processed'   => $result['processed'],
				'errors'      => $result['errors'],
				'next_offset' => $next,
				'done'        => $next >= $total,
			)
		);
	}

	public function fix_stock() {
		$this->check();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via $this->check() -> check_ajax_referer( 'pxwfcm_nonce', 'nonce' ).
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$migrator = new PXWFCM_Product_Migrator();
		$total    = $migrator->total_variations_mapped();
		$result   = $migrator->fix_stock_batch( $offset, PXWFCM_BATCH_SIZE );
		$next     = $offset + PXWFCM_BATCH_SIZE;

		wp_send_json_success(
			array(
				'total'       => $total,
				'processed'   => $result['processed'],
				'errors'      => $result['errors'],
				'next_offset' => $next,
				'done'        => $next >= $total,
			)
		);
	}

	/**
	 * Deletes customers this migration created/matched (tracked in the
	 * id-map), plus their addresses, and clears the customer mapping so
	 * Step 1 rebuilds from scratch. Skips any customer that already has
	 * orders attached in FluentCart, to avoid orphaning real order data.
	 */
	public function delete_customers() {
		$this->check();
		global $wpdb;

		$customers_table = PXWFCM_Helper::table( 'customers' );
		$addr_table      = PXWFCM_Helper::table( 'customer_addresses' );
		$orders_table    = PXWFCM_Helper::table( 'orders' );

		// Rebuild the same candidate list Step 1 itself uses, rather than trusting
		// the id-map alone — if "Reset Migration Bookkeeping" was used earlier,
		// the map is empty even though the customers are still sitting in FluentCart.
		delete_option( PXWFCM_Customer_Migrator::CACHE_KEY ); // force a fresh rebuild, not a stale cached list
		$customer_migrator = new PXWFCM_Customer_Migrator();
		$source_list       = $customer_migrator->get_source_list();
		$emails            = array_unique( array_filter( array_column( $source_list, 'email' ) ) );

		$deleted = 0;
		$skipped_has_orders = 0;
		$failed  = 0;

		foreach ( $emails as $email ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			$cid = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$customers_table} WHERE email = %s", $email )
			);
			if ( ! $cid ) {
				continue; // this WooCommerce customer was never actually created in FluentCart
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			$has_orders = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$orders_table} WHERE customer_id = %d", $cid )
			);
			if ( $has_orders ) {
				$skipped_has_orders++;
				continue;
			}

			$wpdb->delete( $addr_table, array( 'customer_id' => $cid ) );
			$wpdb->delete( $customers_table, array( 'id' => $cid ) );

			// Don't trust the delete() call blindly — confirm the row is actually gone.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			$still_there = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$customers_table} WHERE id = %d", $cid )
			);
			if ( $still_there ) {
				$failed++;
				$this->log( 'customer', "Failed to delete customer #{$cid} ({$email}): " . ( $wpdb->last_error ?: 'row still present after DELETE, no DB error reported' ), 'error' );
			} else {
				$deleted++;
			}
		}

		// Clear all three customer-related map entities so Step 1 treats everything as unmigrated.
		PXWFCM_Helper::reset_entities( array( 'customer', 'customer_by_user', 'customer_by_email_hash' ) );
		delete_option( PXWFCM_Customer_Migrator::CACHE_KEY );

		$message = "Deleted {$deleted} customers";
		if ( $skipped_has_orders ) {
			$message .= " — skipped {$skipped_has_orders} that already have orders attached in FluentCart (left alone to avoid orphaning order data)";
		}
		if ( $failed ) {
			$message .= " — {$failed} FAILED to delete (see log for the DB error)";
		}
		$message .= '. Run Step 1 again to recreate them.';

		PXWFCM_Helper::log( 'customer', $message );
		wp_send_json_success( array( 'message' => $message ) );
	}

	/**
	 * Clears only the product/product_variation mapping — for when
	 * products were deleted directly from FluentCart and need to be
	 * recreated on the next Step 2 run, without touching customer,
	 * order, coupon, or subscription mappings.
	 */
	public function reset_products() {
		$this->check();
		$source_ids = PXWFCM_Helper::reset_entities( array( 'product', 'product_variation' ) );
		foreach ( array_unique( $source_ids ) as $sid ) {
			delete_post_meta( $sid, '_fcart_migrated_id' );
		}
		PXWFCM_Helper::log( 'product', 'Product mapping cleared (' . count( array_unique( $source_ids ) ) . ' products) — ready to re-run Step 2.' );
		wp_send_json_success(
			array( 'message' => 'Product mapping cleared for ' . count( array_unique( $source_ids ) ) . ' products. Run Step 2 again to recreate them.' )
		);
	}

	public function fix_external() {
		$this->check();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via $this->check() -> check_ajax_referer( 'pxwfcm_nonce', 'nonce' ).
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$migrator = new PXWFCM_Product_Migrator();
		$total    = $migrator->total_products_mapped();
		$result   = $migrator->fix_external_batch( $offset, PXWFCM_BATCH_SIZE );
		$next     = $offset + PXWFCM_BATCH_SIZE;

		wp_send_json_success(
			array(
				'total'       => $total,
				'processed'   => $result['processed'],
				'errors'      => $result['errors'],
				'next_offset' => $next,
				'done'        => $next >= $total,
			)
		);
	}

	public function fix_fulfillment() {
		$this->check();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via $this->check() -> check_ajax_referer( 'pxwfcm_nonce', 'nonce' ).
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$migrator = new PXWFCM_Product_Migrator();
		$total    = $migrator->total_variations_mapped();
		$result   = $migrator->fix_fulfillment_batch( $offset, PXWFCM_BATCH_SIZE );
		$next     = $offset + PXWFCM_BATCH_SIZE;

		wp_send_json_success(
			array(
				'total'       => $total,
				'processed'   => $result['processed'],
				'errors'      => $result['errors'],
				'next_offset' => $next,
				'done'        => $next >= $total,
			)
		);
	}

	public function save_fulfillment_override() {
		$this->check();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via $this->check() -> check_ajax_referer( 'pxwfcm_nonce', 'nonce' ).
		$value = isset( $_POST['value'] ) ? sanitize_key( $_POST['value'] ) : 'auto';
		PXWFCM_Helper::set_fulfillment_override( $value );
		wp_send_json_success( array( 'value' => PXWFCM_Helper::get_fulfillment_override() ) );
	}

	protected function check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
		}
		check_ajax_referer( 'pxwfcm_nonce', 'nonce' );
	}

	protected function migrators() {
		return array(
			'customer'     => new PXWFCM_Customer_Migrator(),
			'product'      => new PXWFCM_Product_Migrator(),
			'order'        => new PXWFCM_Order_Migrator(),
			'coupon'       => new PXWFCM_Coupon_Migrator(),
			'subscription' => new PXWFCM_Subscription_Migrator(),
			'recount'      => new PXWFCM_Recount_Migrator(),
		);
	}

	public function get_counts() {
		$this->check();
		$out = array();
		foreach ( $this->migrators() as $key => $migrator ) {
			$out[ $key ] = array(
				'total'   => $migrator->total(),
				'done'    => PXWFCM_Helper::count_mapped( $key ),
				'available' => ( 'subscription' === $key ) ? $migrator->is_available() : true,
			);
		}
		wp_send_json_success( $out );
	}

	public function run_batch() {
		$this->check();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via $this->check() -> check_ajax_referer( 'pxwfcm_nonce', 'nonce' ).
		$step   = isset( $_POST['step'] ) ? sanitize_key( $_POST['step'] ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via $this->check() -> check_ajax_referer( 'pxwfcm_nonce', 'nonce' ).
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via $this->check() -> check_ajax_referer( 'pxwfcm_nonce', 'nonce' ).
		$dry_run = ! empty( $_POST['dry_run'] );
		$migrators = $this->migrators();

		if ( ! isset( $migrators[ $step ] ) ) {
			wp_send_json_error( array( 'message' => 'Unknown step: ' . $step ) );
		}

		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Batches run on an admin-only AJAX request and can take a while; raising the limit (best-effort, suppressed if disabled by the host) avoids a false "failure" on slow hosts without affecting other requests.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 );
		}

		PXWFCM_Writer::set_dry_run( $dry_run );

		$migrator = $migrators[ $step ];
		$total    = $migrator->total();
		$result   = $migrator->process_batch( $offset, PXWFCM_BATCH_SIZE );
		$next     = $offset + PXWFCM_BATCH_SIZE;

		// Always leave real writes as the default for any other code running later in this request.
		PXWFCM_Writer::set_dry_run( false );

		wp_send_json_success(
			array(
				'step'      => $step,
				'dry_run'   => $dry_run,
				'total'     => $total,
				'processed' => $result['processed'],
				'skipped'   => $result['skipped'],
				'errors'    => $result['errors'],
				'next_offset' => $next,
				'done'      => $next >= $total,
			)
		);
	}

	public function get_logs() {
		$this->check();
		$logs = PXWFCM_Helper::get_logs( 200 );
		wp_send_json_success( $logs );
	}

	public function reset() {
		$this->check();
		PXWFCM_Helper::reset_map();
		PXWFCM_Helper::clear_logs();
		delete_option( PXWFCM_Customer_Migrator::CACHE_KEY );
		wp_send_json_success( array( 'message' => 'Migration bookkeeping cleared. Note: records already created in FluentCart were NOT deleted.' ) );
	}
}
