<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Final pass, mirroring FluentCart's own "Recount & Verify" step:
 * rebuilds customer purchase stats and coupon use counts from the
 * orders actually migrated, rather than trusting WooCommerce's numbers
 * directly (some orders may have been skipped as abandoned/trash).
 * Runs as a single batch since it's aggregate SQL, not a per-row loop.
 */
class PXWFCM_Recount_Migrator extends PXWFCM_Migrator_Base {

	public function key() {
		return 'recount';
	}

	public function total() {
		return 1; // one aggregate pass
	}

	public function process_batch( $offset, $batch_size ) {
		global $wpdb;
		$customers_table = PXWFCM_Helper::table( 'customers' );
		$orders_table    = PXWFCM_Helper::table( 'orders' );
		$coupons_table   = PXWFCM_Helper::table( 'coupons' );
		$applied_table   = PXWFCM_Helper::table( 'applied_coupons' );

		// Recalculate customer purchase stats from paid orders only.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input); single aggregate pass, not per-request data worth caching.
		$rows = $wpdb->get_results(
			"SELECT customer_id,
				COUNT(*) AS purchase_count,
				SUM(total_paid) AS ltv,
				MIN(created_at) AS first_purchase,
				MAX(created_at) AS last_purchase
			 FROM {$orders_table}
			 WHERE payment_status = 'paid'
			 GROUP BY customer_id"
		);

		foreach ( $rows as $row ) {
			$aov = $row->purchase_count ? round( $row->ltv / $row->purchase_count ) / 100 : 0;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			PXWFCM_Writer::db_update(
				$customers_table,
				array(
					'purchase_count'      => (int) $row->purchase_count,
					'ltv'                 => (int) $row->ltv,
					'aov'                 => $aov,
					'first_purchase_date' => $row->first_purchase,
					'last_purchase_date'  => $row->last_purchase,
				),
				array( 'id' => $row->customer_id )
			);
		}

		// Recalculate coupon use counts from applied coupons on paid orders.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- FluentCart's own tables, names built from PXWFCM_Helper::table() (not user input); single aggregate pass, not per-request data worth caching.
		$coupon_rows = $wpdb->get_results(
			"SELECT ac.coupon_id, COUNT(*) AS uses
			 FROM {$applied_table} ac
			 INNER JOIN {$orders_table} o ON o.id = ac.order_id
			 WHERE o.payment_status = 'paid' AND ac.coupon_id IS NOT NULL
			 GROUP BY ac.coupon_id"
		);
		foreach ( $coupon_rows as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			PXWFCM_Writer::db_update(
				$coupons_table,
				array( 'use_count' => (int) $row->uses ),
				array( 'id' => $row->coupon_id )
			);
		}

		// Mark subscriptions completed where they've reached a fixed bill-times limit.
		$subs_table = PXWFCM_Helper::table( 'subscriptions' );
		if ( ! PXWFCM_Writer::is_dry_run() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			$wpdb->query(
				"UPDATE {$subs_table} SET status = 'completed'
				 WHERE bill_times > 0 AND bill_count >= bill_times AND status = 'active'"
			);
		}

		$this->log( ( PXWFCM_Writer::is_dry_run() ? '[DRY RUN] Would recount' : 'Recounted' ) . sprintf( ' %d customers and %d coupons.', count( $rows ), count( $coupon_rows ) ) );

		return array( 'processed' => 1, 'skipped' => 0, 'errors' => 0 );
	}
}
