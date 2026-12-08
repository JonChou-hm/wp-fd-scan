<?php
/**
 * Analytics Collector - Daily snapshot collection and data aggregation
 *
 * Collects daily analytics snapshots from multiple data sources
 * and stores them in wp_options for historical trend display.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Analytics_Collector {

	/**
	 * Maximum number of daily entries to retain (90 days).
	 */
	const MAX_ENTRIES = 90;

	/**
	 * Option name for stored analytics history.
	 */
	const OPTION_KEY = 'neuroon_analytics_history';

	/**
	 * Collect a daily analytics snapshot.
	 *
	 * Gathers data from all available sources, appends to the
	 * history array, and prunes entries older than 90 days.
	 *
	 * Hooked to: neuroon_collect_analytics_snapshot (daily cron)
	 */
	public static function collect_snapshot() {
		$snapshot = self::empty_snapshot();

		self::apply_shop_info($snapshot);
		self::apply_sync_stats($snapshot);

		$snapshot_date = wp_date('Y-m-d', strtotime('-1 day'));
		self::apply_conversion_stats($snapshot, $snapshot_date);

		self::store_snapshot($snapshot_date, $snapshot);
	}

	private static function empty_snapshot() {
		return array(
			'searches'        => 0,
			'max_searches'    => 0,
			'products_synced' => 0,
			'products_quota'  => 0,
			'conversions'     => 0,
			'revenue'         => 0.0,
			'sync_errors'     => 0,
			'sync_pending'    => 0,
		);
	}

	private static function apply_shop_info(array &$snapshot) {
		if (class_exists('Neuroon_Product_Sync_Manager')) {
			$shop_info = Neuroon_Product_Sync_Manager::get_shop_info();
			if (!is_wp_error($shop_info) && is_array($shop_info)) {
				$snapshot['searches']       = self::int_field_or_fallback($shop_info, 'searchesUsedThisMonth', 'searchesThisMonth');
				$snapshot['max_searches']   = self::int_field($shop_info, 'maxSearchesPerMonth');
				$snapshot['products_quota'] = self::int_field($shop_info, 'maxProducts');
			}
		}
	}

	private static function apply_sync_stats(array &$snapshot) {
		if (class_exists('Neuroon_Product_Sync_DB')) {
			$sync_stats = Neuroon_Product_Sync_DB::get_sync_stats();
			if (is_array($sync_stats)) {
				$snapshot['products_synced'] = self::int_field($sync_stats, 'sent');
				$snapshot['sync_errors']     = self::int_field($sync_stats, 'error');
				$snapshot['sync_pending']    = self::int_field($sync_stats, 'pending');
			}
		}
	}

	private static function apply_conversion_stats(array &$snapshot, $snapshot_date) {
		$conversion_data = self::get_conversion_stats($snapshot_date, $snapshot_date);
		$snapshot['conversions'] = $conversion_data['count'];
		$snapshot['revenue']     = $conversion_data['revenue'];
	}

	private static function store_snapshot($snapshot_date, array $snapshot) {
		$history = get_option(self::OPTION_KEY, array());
		if (!is_array($history)) {
			$history = array();
		}

		$history[$snapshot_date] = $snapshot;
		$history = self::without_entries_older_than_retention($history);

		ksort($history);

		update_option(self::OPTION_KEY, $history, false);
	}

	private static function without_entries_older_than_retention(array $history) {
		$cutoff = wp_date('Y-m-d', strtotime('-' . self::MAX_ENTRIES . ' days'));

		foreach (array_keys($history) as $date) {
			if ($date < $cutoff) {
				unset($history[$date]);
			}
		}

		return $history;
	}

	private static function int_field(array $row, $key) {
		return isset($row[$key]) ? (int) $row[$key] : 0;
	}

	private static function int_field_or_fallback(array $row, $key, $fallback_key) {
		if (isset($row[$key])) {
			return (int) $row[$key];
		}

		return self::int_field($row, $fallback_key);
	}

	/**
	 * Get analytics history filtered by number of days.
	 *
	 * @param int $days Number of days to include (7, 30, or 90).
	 * @return array Associative array keyed by date string.
	 */
	public static function get_history($days = 30) {
		$history = get_option(self::OPTION_KEY, array());
		if (!is_array($history)) {
			return array();
		}

		$cutoff = wp_date('Y-m-d', strtotime('-' . absint($days) . ' days'));
		$filtered = array();

		foreach ($history as $date => $data) {
			if ($date >= $cutoff) {
				$filtered[$date] = $data;
			}
		}

		ksort($filtered);
		return $filtered;
	}

	/**
	 * Query WooCommerce orders with Neuroon attribution for conversion stats.
	 *
	 * @param string $start_date Start date (Y-m-d format).
	 * @param string $end_date   End date (Y-m-d format).
	 * @return array Array with 'count' and 'revenue' keys.
	 */
	public static function get_conversion_stats($start_date, $end_date) {
		$result = array(
			'count'   => 0,
			'revenue' => 0.0,
		);

		if (!function_exists('wc_get_orders')) {
			return $result;
		}

		try {
			$orders = wc_get_orders(array(
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- daily cron snapshot, not a request-path query
				'meta_key'     => '_neuroon_conversion_tracked',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- daily cron snapshot, not a request-path query
				'meta_value'   => '1',
				'status'       => apply_filters('neuroon_conversion_order_statuses', array('processing', 'completed')),
				'date_created' => $start_date . '...' . $end_date . ' 23:59:59',
				'return'       => 'ids',
				'limit'        => -1,
			));

			if (!is_array($orders)) {
				return $result;
			}

			foreach ($orders as $order_id) {
				$order = wc_get_order($order_id);
				if (!$order) {
					continue;
				}
				if (!Neuroon_Conversion_Order_State::counts_as_attributed($order)) {
					continue;
				}
				$result['count']++;
				$result['revenue'] += (float) $order->get_total();
			}
		} catch (\Exception $e) {
			neuroon_log('Neuroon Analytics: Error querying conversions - ' . $e->getMessage());
		}

		return $result;
	}

	/**
	 * Get aggregated stats for a given period, including trend comparison.
	 *
	 * @param int $days Number of days for the current period.
	 * @return array Aggregated stats with trends.
	 */
	public static function get_period_stats($days = 30) {
		$history = self::get_history($days);
		$all_history = get_option(self::OPTION_KEY, array());
		if (!is_array($all_history)) {
			$all_history = array();
		}

		// Current period totals
		$current = array(
			'searches'   => 0,
			'conversions' => 0,
			'revenue'     => 0.0,
		);

		$latest_entry = null;
		foreach ($history as $date => $data) {
			$current['conversions'] += isset($data['conversions']) ? (int) $data['conversions'] : 0;
			$current['revenue']     += isset($data['revenue']) ? (float) $data['revenue'] : 0.0;
			$latest_entry = $data;
		}

		// Use latest entry for searches (cumulative monthly counter from API)
		if ($latest_entry) {
			$current['searches'] = isset($latest_entry['searches']) ? (int) $latest_entry['searches'] : 0;
		}

		// Previous period for trend calculation
		$prev_cutoff_start = wp_date('Y-m-d', strtotime('-' . ($days * 2) . ' days'));
		$prev_cutoff_end   = wp_date('Y-m-d', strtotime('-' . $days . ' days'));

		$previous = array(
			'searches'    => 0,
			'conversions' => 0,
			'revenue'     => 0.0,
		);

		$prev_latest = null;
		foreach ($all_history as $date => $data) {
			if ($date >= $prev_cutoff_start && $date < $prev_cutoff_end) {
				$previous['conversions'] += isset($data['conversions']) ? (int) $data['conversions'] : 0;
				$previous['revenue']     += isset($data['revenue']) ? (float) $data['revenue'] : 0.0;
				$prev_latest = $data;
			}
		}

		if ($prev_latest) {
			$previous['searches'] = isset($prev_latest['searches']) ? (int) $prev_latest['searches'] : 0;
		}

		// Calculate trends (percentage change)
		$trends = array();
		foreach (array('searches', 'conversions', 'revenue') as $metric) {
			if ($previous[$metric] > 0) {
				$trends[$metric] = round((($current[$metric] - $previous[$metric]) / $previous[$metric]) * 100, 1);
			} else {
				$trends[$metric] = null;
			}
		}

		return array(
			'current'  => $current,
			'previous' => $previous,
			'trends'   => $trends,
			'history'  => $history,
			'latest'   => $latest_entry,
		);
	}

	public static function backfill_conversions() {
		$history = get_option(self::OPTION_KEY, array());
		if (!is_array($history) || empty($history) || !function_exists('wc_get_orders')) {
			return;
		}

		$start = wp_date('Y-m-d', strtotime('-' . self::MAX_ENTRIES . ' days'));
		$end   = wp_date('Y-m-d', strtotime('-1 day'));

		$order_ids = wc_get_orders(array(
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-shot upgrade backfill, async via cron
			'meta_key'     => '_neuroon_conversion_tracked',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-shot upgrade backfill, async via cron
			'meta_value'   => '1',
			'status'       => apply_filters('neuroon_conversion_order_statuses', array('processing', 'completed')),
			'date_created' => $start . '...' . $end . ' 23:59:59',
			'return'       => 'ids',
			'limit'        => -1,
		));

		if (!is_array($order_ids)) {
			return;
		}

		$by_day = self::attributed_totals_by_day($order_ids);

		$changed = self::refresh_history_totals($history, $by_day, $start, $end);

		if ($changed) {
			update_option(self::OPTION_KEY, $history, false);
			neuroon_log('Neuroon Analytics: history conversions backfilled from order data');
		}
	}

	private static function attributed_totals_by_day($order_ids) {
		$by_day = array();
		foreach ($order_ids as $order_id) {
			$order = wc_get_order($order_id);
			$created = $order ? $order->get_date_created() : null;
			if (!$created) {
				continue;
			}
			if (!Neuroon_Conversion_Order_State::counts_as_attributed($order)) {
				continue;
			}
			$day = wp_date('Y-m-d', $created->getTimestamp());
			if (!isset($by_day[$day])) {
				$by_day[$day] = array('count' => 0, 'revenue' => 0.0);
			}
			$by_day[$day]['count']++;
			$by_day[$day]['revenue'] += (float) $order->get_total();
		}
		return $by_day;
	}

	private static function refresh_history_totals(&$history, $by_day, $start, $end) {
		$changed = false;
		foreach ($history as $day => $entry) {
			if ($day < $start || $day > $end || !is_array($entry)) {
				continue;
			}
			$derived_count   = isset($by_day[$day]) ? $by_day[$day]['count'] : 0;
			$derived_revenue = isset($by_day[$day]) ? $by_day[$day]['revenue'] : 0.0;
			if ($entry['conversions'] !== $derived_count || (float) $entry['revenue'] !== $derived_revenue) {
				$history[$day]['conversions'] = $derived_count;
				$history[$day]['revenue']     = $derived_revenue;
				$changed = true;
			}
		}
		return $changed;
	}
}
