<?php
/**
 * Profit report aggregation.
 *
 * All queries read from WooCommerce's analytics lookup tables
 * (wc_order_stats, wc_order_product_lookup) joined against order item meta,
 * which is identical under HPOS and legacy post storage. Refund rows in
 * wc_order_stats carry negative revenue; their item costs are subtracted
 * with ABS() to mirror WC_Order::calculate_cogs_total_value_core().
 */

defined( 'ABSPATH' ) || exit;

class TFML_Reports_Query {

	const CACHE_TTL = 600;

	/**
	 * Order statuses excluded from reports. Matches WooCommerce Analytics defaults.
	 */
	public static function excluded_statuses(): array {
		return apply_filters(
			'tfml_excluded_order_statuses',
			array( 'wc-pending', 'wc-cancelled', 'wc-failed', 'wc-checkout-draft', 'wc-trash', 'auto-draft', 'trash' )
		);
	}

	/**
	 * Full report for a date range (inclusive Y-m-d site-local dates).
	 *
	 * @return array{
	 *   totals: array, series: array, top_products: array, coverage: array
	 * }
	 */
	public static function get_report( string $date_from, string $date_to ): array {
		// A generation number in the key makes flush_cache() effective even when
		// a persistent object cache (or the in-process options cache) still holds
		// the old transient value.
		$generation = (int) get_option( 'tfml_cache_generation', 0 );
		$cache_key  = 'tfml_report_' . md5( $generation . '|' . $date_from . '|' . $date_to . '|' . implode( ',', self::excluded_statuses() ) . '|' . TFML_VERSION );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$series       = self::get_daily_series( $date_from, $date_to );
		$totals       = self::sum_series( $series );
		$top_products = self::get_top_products( $date_from, $date_to );
		$coverage     = self::get_coverage( $date_from, $date_to );

		$report = compact( 'totals', 'series', 'top_products', 'coverage' );

		set_transient( $cache_key, $report, (int) apply_filters( 'tfml_report_cache_ttl', self::CACHE_TTL ) );

		return $report;
	}

	/**
	 * Daily revenue / cost / profit rows for the range.
	 */
	public static function get_daily_series( string $date_from, string $date_to ): array {
		global $wpdb;

		$statuses     = self::excluded_statuses();
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table prefixes and status placeholders.
		$sql = $wpdb->prepare(
			"SELECT DATE(s.date_created) AS day,
			        SUM(CASE WHEN s.parent_id = 0 THEN 1 ELSE 0 END) AS orders_count,
			        SUM(s.net_total) AS revenue,
			        SUM(CASE WHEN s.parent_id = 0
			                 THEN COALESCE(ic.order_cogs, 0)
			                 ELSE -ABS(COALESCE(ic.order_cogs, 0)) END) AS cost
			 FROM {$wpdb->prefix}wc_order_stats s
			 LEFT JOIN (
			     SELECT oi.order_id,
			            SUM(COALESCE(oim.meta_value, 0)) AS order_cogs
			     FROM {$wpdb->prefix}woocommerce_order_items oi
			     INNER JOIN {$wpdb->prefix}wc_order_stats si
			             ON si.order_id = oi.order_id
			            AND si.date_created >= %s
			            AND si.date_created < %s + INTERVAL 1 DAY
			     LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim
			            ON oim.order_item_id = oi.order_item_id
			           AND oim.meta_key = '_cogs_value'
			     WHERE oi.order_item_type = 'line_item'
			     GROUP BY oi.order_id
			 ) ic ON ic.order_id = s.order_id
			 WHERE s.date_created >= %s
			   AND s.date_created < %s + INTERVAL 1 DAY
			   AND s.status NOT IN ( {$placeholders} )
			 GROUP BY DATE(s.date_created)
			 ORDER BY day ASC",
			array_merge( array( $date_from, $date_to, $date_from, $date_to ), $statuses )
		);
		// phpcs:enable

		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- $sql is prepared above; results are cached by get_report().

		// Fill missing days so the chart has a continuous axis.
		$by_day = array();
		foreach ( $rows as $row ) {
			$by_day[ $row['day'] ] = $row;
		}

		$series = array();
		$cursor = strtotime( $date_from );
		$end    = strtotime( $date_to );
		while ( $cursor <= $end ) {
			$day     = gmdate( 'Y-m-d', $cursor );
			$row     = $by_day[ $day ] ?? null;
			$revenue = $row ? (float) $row['revenue'] : 0.0;
			$cost    = $row ? (float) $row['cost'] : 0.0;

			$series[] = array(
				'day'          => $day,
				'orders_count' => $row ? (int) $row['orders_count'] : 0,
				'revenue'      => round( $revenue, 2 ),
				'cost'         => round( $cost, 2 ),
				'profit'       => round( $revenue - $cost, 2 ),
			);
			$cursor += DAY_IN_SECONDS;
		}

		return $series;
	}

	/**
	 * Aggregate a daily series into range totals.
	 */
	public static function sum_series( array $series ): array {
		$revenue = 0.0;
		$cost    = 0.0;
		$orders  = 0;

		foreach ( $series as $row ) {
			$revenue += $row['revenue'];
			$cost    += $row['cost'];
			$orders  += $row['orders_count'];
		}

		$profit = $revenue - $cost;

		return array(
			'orders_count'     => $orders,
			'revenue'          => round( $revenue, 2 ),
			'cost'             => round( $cost, 2 ),
			'profit'           => round( $profit, 2 ),
			'margin'           => $revenue > 0 ? round( $profit / $revenue * 100, 1 ) : null,
			'profit_per_order' => $orders > 0 ? round( $profit / $orders, 2 ) : null,
		);
	}

	/**
	 * Products ranked by gross profit within the range.
	 */
	public static function get_top_products( string $date_from, string $date_to, int $limit = 10 ): array {
		global $wpdb;

		$statuses     = self::excluded_statuses();
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = $wpdb->prepare(
			"SELECT pl.product_id,
			        SUM(pl.product_qty) AS qty,
			        SUM(pl.product_net_revenue) AS revenue,
			        SUM(CASE WHEN s.parent_id = 0
			                 THEN COALESCE(oim.meta_value, 0)
			                 ELSE -ABS(COALESCE(oim.meta_value, 0)) END) AS cost,
			        SUM(CASE WHEN s.parent_id = 0 AND oim.meta_id IS NULL AND ( ppm.meta_id IS NOT NULL OR vpm.meta_id IS NOT NULL ) THEN 1 ELSE 0 END) AS items_missing_cost
			 FROM {$wpdb->prefix}wc_order_product_lookup pl
			 INNER JOIN {$wpdb->prefix}wc_order_stats s ON s.order_id = pl.order_id
			 LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim
			        ON oim.order_item_id = pl.order_item_id
			       AND oim.meta_key = '_cogs_value'
			 LEFT JOIN {$wpdb->postmeta} ppm
			        ON ppm.post_id = pl.product_id
			       AND ppm.meta_key = '_cogs_total_value'
			       AND ppm.meta_value <> ''
			 LEFT JOIN {$wpdb->postmeta} vpm
			        ON vpm.post_id = pl.variation_id
			       AND pl.variation_id > 0
			       AND vpm.meta_key = '_cogs_total_value'
			       AND vpm.meta_value <> ''
			 WHERE s.date_created >= %s
			   AND s.date_created < %s + INTERVAL 1 DAY
			   AND s.status NOT IN ( {$placeholders} )
			 GROUP BY pl.product_id
			 ORDER BY SUM(pl.product_net_revenue) - SUM(CASE WHEN s.parent_id = 0
			                 THEN COALESCE(oim.meta_value, 0)
			                 ELSE -ABS(COALESCE(oim.meta_value, 0)) END) DESC
			 LIMIT %d",
			array_merge( array( $date_from, $date_to ), $statuses, array( $limit ) )
		);
		// phpcs:enable

		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- $sql is prepared above; results are cached by get_report().

		$products = array();
		foreach ( $rows as $row ) {
			$revenue = (float) $row['revenue'];
			$cost    = (float) $row['cost'];
			$profit  = $revenue - $cost;
			$product = wc_get_product( (int) $row['product_id'] );

			$products[] = array(
				'product_id'         => (int) $row['product_id'],
				/* translators: %d: the deleted product's ID */
				'name'               => $product ? $product->get_name() : sprintf( __( 'Product #%d (deleted)', 'tendforge-margin-lens-for-woocommerce' ), (int) $row['product_id'] ),
				'edit_link'          => $product ? get_edit_post_link( (int) $row['product_id'], 'raw' ) : '',
				'qty'                => (int) $row['qty'],
				'revenue'            => round( $revenue, 2 ),
				'cost'               => round( $cost, 2 ),
				'profit'             => round( $profit, 2 ),
				'margin'             => $revenue > 0 ? round( $profit / $revenue * 100, 1 ) : null,
				'items_missing_cost' => (int) $row['items_missing_cost'],
			);
		}

		return $products;
	}

	/**
	 * How much of the range's order items actually carry cost data.
	 *
	 * An item counts as covered when it has a stored cost, or when its product
	 * has no cost defined anyway (nothing a backfill could fix). Zero-cost items
	 * from checkout have no meta row (WooCommerce deletes it), but their product
	 * still has a defined cost, so the product-side check absorbs them too.
	 */
	public static function get_coverage( string $date_from, string $date_to ): array {
		global $wpdb;

		$statuses     = self::excluded_statuses();
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(pl.order_item_id) AS items_total,
				        SUM(CASE WHEN oim.meta_id IS NOT NULL THEN 1 ELSE 0 END) AS items_with_cost,
				        SUM(CASE WHEN oim.meta_id IS NULL AND ( ppm.meta_id IS NOT NULL OR vpm.meta_id IS NOT NULL ) THEN 1 ELSE 0 END) AS items_fixable,
				        COUNT(DISTINCT CASE WHEN oim.meta_id IS NULL AND ( ppm.meta_id IS NOT NULL OR vpm.meta_id IS NOT NULL ) THEN s.order_id END) AS orders_missing_cost
				 FROM {$wpdb->prefix}wc_order_product_lookup pl
				 INNER JOIN {$wpdb->prefix}wc_order_stats s ON s.order_id = pl.order_id
				 LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim
				        ON oim.order_item_id = pl.order_item_id
				       AND oim.meta_key = '_cogs_value'
				 LEFT JOIN {$wpdb->postmeta} ppm
				        ON ppm.post_id = pl.product_id
				       AND ppm.meta_key = '_cogs_total_value'
				       AND ppm.meta_value <> ''
				 LEFT JOIN {$wpdb->postmeta} vpm
				        ON vpm.post_id = pl.variation_id
				       AND pl.variation_id > 0
				       AND vpm.meta_key = '_cogs_total_value'
				       AND vpm.meta_value <> ''
				 WHERE s.parent_id = 0
				   AND s.date_created >= %s
				   AND s.date_created < %s + INTERVAL 1 DAY
				   AND s.status NOT IN ( {$placeholders} )",
				array_merge( array( $date_from, $date_to ), $statuses )
			),
			ARRAY_A
		);
		// phpcs:enable

		$total     = (int) ( $row['items_total'] ?? 0 );
		$fixable   = (int) ( $row['items_fixable'] ?? 0 );
		$with_cost = $total - $fixable;

		return array(
			'items_total'         => $total,
			'items_with_cost'     => $with_cost,
			'orders_missing_cost' => (int) ( $row['orders_missing_cost'] ?? 0 ),
			'percent'             => $total > 0 ? round( $with_cost / $total * 100 ) : null,
		);
	}

	/**
	 * Flush all cached reports (e.g. after a backfill run). Old transients are
	 * orphaned by bumping the generation and expire via their TTL.
	 */
	public static function flush_cache(): void {
		update_option( 'tfml_cache_generation', (int) get_option( 'tfml_cache_generation', 0 ) + 1, false );
	}
}
