<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Sync_Drift {

	const FULL_REVIEW_OPTION = 'neuroon_full_review_state';

	public static function update_wc_modified_timestamp($product_id, $timestamp_utc = null) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		if ($timestamp_utc === null) {
			$timestamp_utc = gmdate('Y-m-d H:i:s');
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table_name,
			array('last_wc_modified_at' => $timestamp_utc),
			array('product_id' => $product_id),
			array('%s'),
			array('%d')
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public static function update_api_modified_timestamp($product_id, $timestamp_utc) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table_name,
			array(
				'last_api_modified_at' => $timestamp_utc,
				'drift_checked_at' => gmdate('Y-m-d H:i:s')
			),
			array('product_id' => $product_id),
			array('%s', '%s'),
			array('%d')
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public static function update_drift_checked($product_id) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table_name,
			array('drift_checked_at' => gmdate('Y-m-d H:i:s')),
			array('product_id' => $product_id),
			array('%s'),
			array('%d')
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public static function update_pre_sync_validated($product_id) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table_name,
			array('pre_sync_validated_at' => gmdate('Y-m-d H:i:s')),
			array('product_id' => $product_id),
			array('%s'),
			array('%d')
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public static function get_products_for_drift_check($limit = 1000) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results($wpdb->prepare(
			"SELECT product_id, last_api_modified_at
			 FROM {$wpdb->prefix}neuroon_product_sync
			 WHERE status IN ('SYNCED', 'DRIFT')
			 ORDER BY (drift_checked_at IS NULL) DESC, drift_checked_at ASC, product_id ASC
			 LIMIT %d",
			$limit
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function mark_as_drift($product_id, $api_timestamp_utc = null) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		$data = array(
			'status' => 'DRIFT',
			'drift_checked_at' => gmdate('Y-m-d H:i:s')
		);

		$formats = array('%s', '%s');

		if ($api_timestamp_utc !== null) {
			$data['last_api_modified_at'] = $api_timestamp_utc;
			$formats[] = '%s';
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table_name,
			$data,
			array('product_id' => $product_id),
			$formats,
			array('%d')
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public static function get_last_successful_sync_date() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$result = $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"SELECT MAX(last_synced_at) FROM {$wpdb->prefix}neuroon_product_sync WHERE status = 'SYNCED'"
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if (!$result) {
			return null;
		}

		$dt = DateTime::createFromFormat('Y-m-d H:i:s', $result, new DateTimeZone('UTC'));
		if (!$dt) {
			return null;
		}
		return $dt->format('Y-m-d\TH:i:s\Z');
	}

	public static function set_last_drift_detection_date($date_utc = null) {
		if ($date_utc === null) {
			$date_utc = gmdate('Y-m-d H:i:s');
		}
		update_option('neuroon_last_drift_detection', $date_utc);
	}

	public static function request_full_drift_check() {
		if (!get_option('neuroon_last_drift_detection')) {
			return;
		}
		update_option(self::FULL_REVIEW_OPTION, array('after_id' => 0, 'checked' => 0), false);
	}

	public static function get_full_review() {
		$review = get_option(self::FULL_REVIEW_OPTION, null);
		return is_array($review) && isset($review['after_id']) ? $review : null;
	}

	public static function save_full_review_cursor($after_id, array $counters) {
		$review = self::get_full_review();
		if (null === $review) {
			return;
		}
		$review['after_id'] = (int) $after_id;
		foreach ($counters as $name => $value) {
			$review[$name] = (int) $value;
		}
		update_option(self::FULL_REVIEW_OPTION, $review, false);
	}

	public static function finish_full_review() {
		delete_option(self::FULL_REVIEW_OPTION);
	}

	public static function get_last_drift_detection_date() {
		$date = get_option('neuroon_last_drift_detection', null);
		if (!$date) {
			return null;
		}
		$dt = DateTime::createFromFormat('Y-m-d H:i:s', $date, new DateTimeZone('UTC'));
		if (!$dt) {
			return null;
		}
		return $dt->format('Y-m-d\TH:i:s\Z');
	}
}
