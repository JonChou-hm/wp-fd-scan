<?php
/**
 * Cron execution log repository.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Cron_Monitor
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Cron_Logger
 *
 * Handles recording cron execution states to the database.
 */
class CLSM_Cron_Logger {

	/**
	 * Log the beginning of a cron event execution.
	 *
	 * @param string $hook_name
	 * @param array  $args
	 * @param int    $scheduled_timestamp
	 * @return int|bool Insert ID or false on failure.
	 */
	public static function log_start( $hook_name, $args, $scheduled_timestamp ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_cron_log';
		$args_hash  = md5( serialize( $args ) );

		// Scheduled time format
		$scheduled_time = gmdate( 'Y-m-d H:i:s', $scheduled_timestamp );
		$now            = current_time( 'mysql', 1 ); // UTC mysql time

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->insert(
			$table_name,
			array(
				'hook_name'      => $hook_name,
				'args_hash'      => $args_hash,
				'scheduled_time' => $scheduled_time,
				'executed_time'  => $now,
				'status'         => 'pending',
				'created_at'     => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( $inserted ) {
			return $wpdb->insert_id;
		}

		return false;
	}

	/**
	 * Log the completion of a cron event execution.
	 *
	 * @param int    $log_id
	 * @param float  $duration_seconds
	 * @param string $status 'success' or 'failed'.
	 * @param string $error_message Optional.
	 * @return bool
	 */
	public static function log_finish( $log_id, $duration_seconds, $status, $error_message = '' ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_cron_log';
		$duration_ms = (int) round( $duration_seconds * 1000 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$table_name,
			array(
				'duration_ms'   => $duration_ms,
				'status'        => $status,
				'error_message' => $error_message ? substr( $error_message, 0, 5000 ) : null,
			),
			array( 'id' => $log_id ),
			array( '%d', '%s', '%s' ),
			array( '%d' )
		);

		return $updated !== false;
	}

	/**
	 * Log a missed cron event schedule.
	 *
	 * @param string $hook_name
	 * @param int    $scheduled_timestamp
	 * @return bool
	 */
	public static function log_missed( $hook_name, $scheduled_timestamp ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_cron_log';
		$scheduled_time = gmdate( 'Y-m-d H:i:s', $scheduled_timestamp );
		$now            = current_time( 'mysql', 1 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT id FROM " . esc_sql( $table_name ) . " WHERE hook_name = %s AND scheduled_time = %s AND status = 'missed'",
				$hook_name,
				$scheduled_time
			)
		);

		if ( $exists ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->insert(
			$table_name,
			array(
				'hook_name'      => $hook_name,
				'args_hash'      => '',
				'scheduled_time' => $scheduled_time,
				'status'         => 'missed',
				'created_at'     => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		return $inserted !== false;
	}
}



