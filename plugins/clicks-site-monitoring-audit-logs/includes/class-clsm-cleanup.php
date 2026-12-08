<?php
/**
 * Daily log retention cleaner.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Includes
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Cleanup
 *
 * Cleans up old database log entries according to retention settings.
 */
class CLSM_Cleanup {

	/**
	 * Run cleanup purge queries.
	 */
	public function run() {
		global $wpdb;

		$now = time();

		// 1. Cron logs
		$retention_cron = CLSM_Settings::get( 'retention_cron' );
		$cron_threshold = gmdate( 'Y-m-d H:i:s', $now - ( $retention_cron * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}clsm_cron_log WHERE created_at < %s",
				$cron_threshold
			)
		);

		// 2. Error logs (using last_seen to ensure active recurring errors aren't deleted early)
		$retention_error = CLSM_Settings::get( 'retention_error' );
		$error_threshold = gmdate( 'Y-m-d H:i:s', $now - ( $retention_error * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}clsm_error_log WHERE last_seen < %s",
				$error_threshold
			)
		);

		// 3. Activity logs
		$retention_activity = CLSM_Settings::get( 'retention_activity' );
		$activity_threshold = gmdate( 'Y-m-d H:i:s', $now - ( $retention_activity * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}clsm_activity_log WHERE created_at < %s",
				$activity_threshold
			)
		);

		// 4. Alert logs
		$retention_alert = CLSM_Settings::get( 'retention_alert' );
		$alert_threshold = gmdate( 'Y-m-d H:i:s', $now - ( $retention_alert * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}clsm_alert_log WHERE created_at < %s",
				$alert_threshold
			)
		);
	}
}



