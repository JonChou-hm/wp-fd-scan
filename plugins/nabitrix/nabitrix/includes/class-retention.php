<?php
/**
 * Data retention.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Daily WP-Cron job that deletes rows older than the retention period, in small batches so a large table
 * never causes one long-running delete. To run it by hand: `wp cron event run nabitrix_purge_data`.
 */
final class Retention {

	/**
	 * Rows deleted per query.
	 */
	const BATCH_SIZE = 5000;

	/**
	 * Upper bound of queries per table per run; anything left is taken on the next daily run.
	 */
	const MAX_BATCHES = 20;

	/**
	 * Schedules the daily job if it is not scheduled yet.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( Plugin::PURGE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Plugin::PURGE_HOOK );
		}
	}

	/**
	 * First day that is kept: with 90 days of retention, today and the 89 days before it.
	 *
	 * @param string $today Y-m-d.
	 * @param int    $days  Retention in days.
	 * @return string Y-m-d. Rows dated before it are deleted.
	 */
	public static function cutoff( $today, $days ) {
		$date = new \DateTimeImmutable( $today . ' 00:00:00', new \DateTimeZone( 'UTC' ) );
		return $date->modify( sprintf( '-%d days', max( 1, (int) $days ) - 1 ) )->format( 'Y-m-d' );
	}

	/**
	 * Deletes expired rows from both tables.
	 *
	 * @param string|null $today Y-m-d, or null for the current site date.
	 * @return int Rows deleted.
	 */
	public static function purge( $today = null ) {
		global $wpdb;

		$today   = ( is_string( $today ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $today ) ) ? $today : wp_date( 'Y-m-d' );
		$cutoff  = self::cutoff( $today, Settings::get()['retention_days'] );
		$deleted = 0;

		foreach ( array( Schema::bot_hits_table(), Schema::referrals_table() ) as $table ) {
			for ( $batch = 0; $batch < self::MAX_BATCHES; $batch++ ) {
				// Table name comes from $wpdb->prefix plus a constant; the values go through prepare().
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$rows = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE hit_date < %s LIMIT %d", $cutoff, self::BATCH_SIZE ) );
				if ( ! $rows ) {
					break;
				}
				$deleted += (int) $rows;
				if ( $rows < self::BATCH_SIZE ) {
					break;
				}
			}
		}

		return $deleted;
	}
}
