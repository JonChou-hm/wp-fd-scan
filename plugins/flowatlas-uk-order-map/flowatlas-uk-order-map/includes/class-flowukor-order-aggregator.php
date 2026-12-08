<?php
/**
 * HPOS-compatible batched UK order aggregator (Zero PII).
 *
 * Reads WooCommerce orders in batches using wc_get_orders(),
 * hashes customer identifiers in memory with wp_salt() solely for
 * deduplicated district counts, and persists ONLY anonymous outward
 * postcode district statistics.
 *
 * @package FlowAtlas_UK_Order_Map
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aggregates UK WooCommerce orders into wp_flowukor_district_stats with zero PII.
 */
class Flowukor_Order_Aggregator {

	/**
	 * Orders processed per AJAX batch to avoid PHP max_execution_time timeouts.
	 */
	const BATCH_SIZE = 250;

	/**
	 * Transient key for in-progress sync state.
	 */
	const SYNC_STATE_TRANSIENT = 'flowukor_sync_state';

	/**
	 * Allowed lookback windows in days.
	 */
	const ALLOWED_PERIODS = array( 90, 365 );

	/**
	 * Allowed order statuses for sales aggregation.
	 *
	 * @return array<string>
	 */
	public static function get_order_statuses() {
		return array( 'wc-completed', 'wc-processing' );
	}

	/**
	 * Normalize a requested lookback window to an allowed value.
	 *
	 * @param mixed $period_days Requested lookback window.
	 * @return int
	 */
	public static function normalize_period( $period_days ) {
		$period_days = (int) $period_days;
		return in_array( $period_days, self::ALLOWED_PERIODS, true ) ? $period_days : 90;
	}

	/**
	 * Process a single batch of UK orders and return progress metadata.
	 *
	 * @param int $period_days Lookback window in days (90 or 365).
	 * @param int $page        1-based batch page number.
	 * @return array<string, mixed>
	 */
	public function process_batch( $period_days = 90, $page = 1 ) {
		if ( ! flowukor_is_woocommerce_active() ) {
			return array(
				'done'            => true,
				'woocommerce'     => false,
				'processed'       => 0,
				'uk_orders'       => 0,
				'districts_count' => 0,
			);
		}

		$period_days = self::normalize_period( $period_days );
		$page        = max( 1, (int) $page );

		if ( 1 === $page ) {
			$state = array(
				'period_days' => $period_days,
				'processed'   => 0,
				'uk_orders'   => 0,
				'districts'   => array(),
			);
		} else {
			$state = get_transient( self::SYNC_STATE_TRANSIENT );
			if ( ! is_array( $state ) || (int) $state['period_days'] !== $period_days ) {
				$state = array(
					'period_days' => $period_days,
					'processed'   => 0,
					'uk_orders'   => 0,
					'districts'   => array(),
				);
			}
		}

		$after_ts = gmdate( 'Y-m-d H:i:s', time() - ( $period_days * DAY_IN_SECONDS ) );

		$orders = wc_get_orders(
			array(
				'status'       => self::get_order_statuses(),
				'limit'        => self::BATCH_SIZE,
				'page'         => $page,
				'orderby'      => 'date',
				'order'        => 'DESC',
				'date_created' => '>=' . $after_ts,
				'return'       => 'objects',
			)
		);

		$salt  = wp_salt( 'auth' );
		$count = is_array( $orders ) ? count( $orders ) : 0;

		if ( $count > 0 ) {
			foreach ( $orders as $order ) {
				$state['processed']++;

				if ( ! is_object( $order ) || ! method_exists( $order, 'get_shipping_country' ) ) {
					continue;
				}

				$country = strtoupper( (string) $order->get_shipping_country() );
				if ( '' === $country ) {
					$country = strtoupper( (string) $order->get_billing_country() );
				}
				if ( 'GB' !== $country && 'UK' !== $country ) {
					continue;
				}

				$raw_postcode = (string) $order->get_shipping_postcode();
				if ( '' === trim( $raw_postcode ) ) {
					$raw_postcode = (string) $order->get_billing_postcode();
				}

				$district = Flowukor_Uk_Postcode::extract_outward_district( $raw_postcode );
				if ( null === $district ) {
					continue;
				}

				$total_gbp = (float) $order->get_total();

				// Hash customer identifier in memory using wp_salt(); never stored as PII.
				$customer_id = method_exists( $order, 'get_customer_id' ) ? (int) $order->get_customer_id() : 0;
				$raw_key     = $customer_id > 0 ? 'cid:' . $customer_id : 'oid:' . $order->get_id();
				$anon_hash   = substr( hash_hmac( 'sha256', $raw_key, $salt ), 0, 16 );

				if ( ! isset( $state['districts'][ $district ] ) ) {
					$state['districts'][ $district ] = array(
						'order_count' => 0,
						'revenue_gbp' => 0.0,
						'cust_hashes' => array(),
					);
				}

				$state['districts'][ $district ]['order_count']++;
				$state['districts'][ $district ]['revenue_gbp']              += $total_gbp;
				$state['districts'][ $district ]['cust_hashes'][ $anon_hash ] = true;
				$state['uk_orders']++;
			}
		}

		$done = $count < self::BATCH_SIZE;

		if ( $done ) {
			$this->persist_aggregated_stats( $period_days, $state['districts'] );
			delete_transient( self::SYNC_STATE_TRANSIENT );
			update_option( 'flowukor_last_synced_at', current_time( 'mysql', true ), false );
			update_option( 'flowukor_last_sync_period', $period_days, false );
		} else {
			set_transient( self::SYNC_STATE_TRANSIENT, $state, 15 * MINUTE_IN_SECONDS );
		}

		return array(
			'done'            => $done,
			'woocommerce'     => true,
			'next_page'       => $done ? null : ( $page + 1 ),
			'processed'       => (int) $state['processed'],
			'uk_orders'       => (int) $state['uk_orders'],
			'districts_count' => count( $state['districts'] ),
			'period_days'     => $period_days,
		);
	}

	/**
	 * Persist zero-PII district aggregates into wp_flowukor_district_stats.
	 *
	 * @param int                  $period_days Lookback window.
	 * @param array<string, mixed> $districts   In-memory aggregated map.
	 */
	private function persist_aggregated_stats( $period_days, $districts ) {
		global $wpdb;

		$table     = $wpdb->prefix . 'flowukor_district_stats';
		$synced_at = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'period_days' => (int) $period_days ), array( '%d' ) );

		foreach ( $districts as $outward_district => $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->insert(
				$table,
				array(
					'period_days'      => (int) $period_days,
					'outward_district' => sanitize_text_field( $outward_district ),
					'order_count'      => (int) $row['order_count'],
					'revenue_gbp'      => round( (float) $row['revenue_gbp'], 2 ),
					'unique_customers' => count( $row['cust_hashes'] ),
					'synced_at'        => $synced_at,
				),
				array( '%d', '%s', '%d', '%f', '%d', '%s' )
			);
		}
	}

	/**
	 * Read stored zero-PII district stats for a given period.
	 *
	 * @param int $period_days Lookback window (90 or 365).
	 * @return array<int, array<string, mixed>>
	 */
	public function get_district_stats( $period_days = 90 ) {
		global $wpdb;

		$period_days = self::normalize_period( $period_days );
		$table       = $wpdb->prefix . 'flowukor_district_stats';

		// A table name cannot be a placeholder; it is built from this install's own prefix.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name cannot be a placeholder; this reads the plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT outward_district, order_count, revenue_gbp, unique_customers, synced_at FROM {$table} WHERE period_days = %d ORDER BY revenue_gbp DESC", $period_days ), ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map(
			function ( $row ) {
				return array(
					'outward_district' => (string) $row['outward_district'],
					'order_count'      => (int) $row['order_count'],
					'revenue_gbp'      => round( (float) $row['revenue_gbp'], 2 ),
					'unique_customers' => (int) $row['unique_customers'],
					'synced_at'        => (string) $row['synced_at'],
				);
			},
			$rows
		);
	}
}