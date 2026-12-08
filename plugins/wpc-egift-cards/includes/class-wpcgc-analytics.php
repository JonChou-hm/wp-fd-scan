<?php
defined( 'ABSPATH' ) || exit;

/**
 * Analytics aggregation and reporting for gift cards.
 */
class Wpcgc_Analytics {

	const CACHE_KEY = 'wpcgc_analytics';
	const CACHE_TTL = 3600; // 1 hour

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		add_action( 'wpcgc_aggregate_analytics', [ __CLASS__, 'aggregate' ] );
	}

	/**
	 * Get analytics data (cached).
	 *
	 * @param string $period '7d', '30d', '90d', or 'all'.
	 *
	 * @return array
	 */
	public static function get_stats( $period = '30d' ) {
		$cache_key = self::CACHE_KEY . '_' . $period;
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		$stats = self::compute_stats( $period );
		set_transient( $cache_key, $stats, self::CACHE_TTL );

		return $stats;
	}

	public static function get_stats_by_date( $start_date, $end_date ) {
		global $wpdb;

		$cards_table = Wpcgc_Install::cards_table();
		$txn_table   = Wpcgc_Install::transactions_table();

		$start_dt = gmdate( 'Y-m-d 00:00:00', strtotime( $start_date ) );
		$end_dt   = gmdate( 'Y-m-d 23:59:59', strtotime( $end_date ) );

		// Total sold (count + value)
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query for analytics.
		$sold = $wpdb->get_row( $wpdb->prepare(
			"SELECT COUNT(*) as count, COALESCE(SUM(initial_balance), 0) as value FROM {$cards_table} WHERE created_at >= %s AND created_at <= %s",
			$start_dt,
			$end_dt
		) );

		// Total redeemed value
		$redeemed = $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(amount), 0) FROM {$txn_table} WHERE type = 'debit' AND created_at >= %s AND created_at <= %s",
			$start_dt,
			$end_dt
		) );

		// Outstanding liability
		$liability = $wpdb->get_var(
			"SELECT COALESCE(SUM(current_balance), 0) FROM {$cards_table} WHERE status IN ('active') AND current_balance > 0"
		);

		// Cards by status
		$statuses = $wpdb->get_results(
			"SELECT status, COUNT(*) as count FROM {$cards_table} GROUP BY status",
			OBJECT_K
		);

		// Breakage (expired with remaining balance)
		$breakage = $wpdb->get_row(
			"SELECT COUNT(*) as count, COALESCE(SUM(current_balance), 0) as value FROM {$cards_table} WHERE status = 'expired' AND current_balance > 0"
		);

		// Redemption rate
		$total_cards    = $wpdb->get_var( "SELECT COUNT(*) FROM {$cards_table}" );
		$redeemed_cards = $wpdb->get_var(
			"SELECT COUNT(DISTINCT card_id) FROM {$txn_table} WHERE type = 'debit'"
		);
		// phpcs:enable

		$redemption_rate = $total_cards > 0 ? round( ( $redeemed_cards / $total_cards ) * 100, 1 ) : 0;

		return [
			'sold_count'      => (int) ( $sold->count ?? 0 ),
			'sold_value'      => floatval( $sold->value ?? 0 ),
			'redeemed_value'  => floatval( $redeemed ),
			'liability'       => floatval( $liability ),
			'breakage_count'  => (int) ( $breakage->count ?? 0 ),
			'breakage_value'  => floatval( $breakage->value ?? 0 ),
			'redemption_rate' => $redemption_rate,
			'statuses'        => $statuses,
			'total_cards'     => (int) $total_cards,
		];
	}

	/**
	 * Compute analytics statistics (Legacy/Cron).
	 *
	 * @param string $period Period identifier.
	 *
	 * @return array
	 */
	private static function compute_stats( $period = '30d' ) {
		$start_date = self::period_to_date( $period );
		$end_date   = gmdate( 'Y-m-d' );
		if ( 'all' === $period ) {
			$start_date = '1970-01-01';
		}
		return self::get_stats_by_date( $start_date, $end_date );
	}

	/**
	 * Convert period string to date.
	 *
	 * @param string $period Period identifier.
	 *
	 * @return string MySQL datetime.
	 */
	private static function period_to_date( $period ) {
		switch ( $period ) {
			case '7d':
				return gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) );
			case '30d':
				return gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
			case '90d':
				return gmdate( 'Y-m-d H:i:s', strtotime( '-90 days' ) );
			default:
				return '1970-01-01 00:00:00';
		}
	}

	/**
	 * Aggregate analytics (cron job).
	 */
	public static function aggregate() {
		// Refresh caches for all periods
		foreach ( [ '7d', '30d', '90d', 'all' ] as $period ) {
			delete_transient( self::CACHE_KEY . '_' . $period );
			self::get_stats( $period );
		}
	}

	public static function get_daily_sales_by_date( $start_date, $end_date ) {
		global $wpdb;

		$cards_table = Wpcgc_Install::cards_table();
		$start_dt    = gmdate( 'Y-m-d 00:00:00', strtotime( $start_date ) );
		$end_dt      = gmdate( 'Y-m-d 23:59:59', strtotime( $end_date ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query for analytics.
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT DATE(created_at) as date, COUNT(*) as count, SUM(initial_balance) as value FROM {$cards_table} WHERE created_at >= %s AND created_at <= %s GROUP BY DATE(created_at) ORDER BY date ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$start_dt,
			$end_dt
		) );

		// Fill in missing dates
		$data = [];
		$current = new DateTime( gmdate( 'Y-m-d', strtotime( $start_date ) ) );
		$end     = new DateTime( gmdate( 'Y-m-d', strtotime( $end_date ) ) );

		// Limit the loop to prevent massive ranges from freezing
		$limit = 365;
		$i = 0;

		while ( $current <= $end && $i < $limit ) {
			$date_str          = $current->format( 'Y-m-d' );
			$data[ $date_str ] = [ 'date' => $date_str, 'count' => 0, 'value' => 0 ];
			$current->modify( '+1 day' );
			$i++;
		}

		foreach ( $results as $row ) {
			if ( isset( $data[ $row->date ] ) ) {
				$data[ $row->date ]['count'] = (int) $row->count;
				$data[ $row->date ]['value'] = floatval( $row->value );
			}
		}

		return array_values( $data );
	}

	/**
	 * Get daily sales data for chart display (Legacy).
	 *
	 * @param int $days Number of days.
	 *
	 * @return array
	 */
	public static function get_daily_sales( $days = 30 ) {
		$start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );
		$end_date   = gmdate( 'Y-m-d' );
		return self::get_daily_sales_by_date( $start_date, $end_date );
	}

	/**
	 * Invalidate all analytics caches.
	 */
	public static function invalidate() {
		foreach ( [ '7d', '30d', '90d', 'all' ] as $period ) {
			delete_transient( self::CACHE_KEY . '_' . $period );
		}
	}
}
