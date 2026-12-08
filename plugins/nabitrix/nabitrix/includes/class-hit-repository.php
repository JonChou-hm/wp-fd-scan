<?php
/**
 * Aggregate hit storage.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * The only writer to the hit tables. One row per day, bot (or source) and URL; a hit adds 1 to `hits`.
 *
 * To stop a scanner that fakes a bot User-Agent from creating unlimited rows, at most
 * `nabitrix_daily_new_row_cap` new rows are created per day. Once reached, hits on rows that already
 * exist still count, but new rows are dropped.
 */
final class Hit_Repository {

	/**
	 * Default for the `nabitrix_daily_new_row_cap` filter.
	 */
	const DEFAULT_DAILY_NEW_ROW_CAP = 5000;

	/**
	 * Counts one bot hit.
	 *
	 * @param string      $bot_id Registry bot id.
	 * @param string      $path   Normalised path.
	 * @param string|null $date   Site-timezone Y-m-d; today when null.
	 * @return bool Whether the database accepted the write.
	 */
	public function increment_bot( $bot_id, $path, $date = null ) {
		global $wpdb;

		$date  = $this->date( $date );
		$table = Schema::bot_hits_table();
		$hash  = Path_Normalizer::hash( $path );

		// Table name comes from $wpdb->prefix plus a constant; all values go through prepare().
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $this->new_row_cap_reached( $date ) ) {
			$sql = $wpdb->prepare(
				"UPDATE {$table} SET hits = hits + 1 WHERE hit_date = %s AND bot_id = %s AND url_hash = %s",
				$date,
				$bot_id,
				$hash
			);
		} else {
			$sql = $wpdb->prepare(
				"INSERT INTO {$table} (hit_date, bot_id, url_hash, path, hits) VALUES (%s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1",
				$date,
				$bot_id,
				$hash,
				$path
			);
		}
		// phpcs:enable

		return $this->run( $sql, $date );
	}

	/**
	 * Counts one AI referral.
	 *
	 * @param string      $source_id  Referrer registry id.
	 * @param string      $match_type 'referrer', 'utm' or 'beacon'.
	 * @param string      $path       Normalised path.
	 * @param string|null $date       Site-timezone Y-m-d; today when null.
	 * @return bool Whether the database accepted the write.
	 */
	public function increment_referral( $source_id, $match_type, $path, $date = null ) {
		global $wpdb;

		if ( ! in_array( $match_type, array( 'referrer', 'utm', 'beacon' ), true ) ) {
			return false;
		}

		$date  = $this->date( $date );
		$table = Schema::referrals_table();
		$hash  = Path_Normalizer::hash( $path );

		// Table name comes from $wpdb->prefix plus a constant; all values go through prepare().
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $this->new_row_cap_reached( $date ) ) {
			$sql = $wpdb->prepare(
				"UPDATE {$table} SET hits = hits + 1 WHERE hit_date = %s AND source_id = %s AND match_type = %s AND url_hash = %s",
				$date,
				$source_id,
				$match_type,
				$hash
			);
		} else {
			$sql = $wpdb->prepare(
				"INSERT INTO {$table} (hit_date, source_id, match_type, url_hash, path, hits) VALUES (%s, %s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1",
				$date,
				$source_id,
				$match_type,
				$hash,
				$path
			);
		}
		// phpcs:enable

		return $this->run( $sql, $date );
	}

	/**
	 * Whether today's allowance of new rows is used up (the dashboard says so when it is).
	 *
	 * @return bool
	 */
	public function new_row_cap_reached_today() {
		return $this->new_row_cap_reached( $this->date( null ) );
	}

	/**
	 * Runs a prepared write without letting a database error print on the public site.
	 *
	 * MySQL reports 1 affected row for an insert and 2 for an update through ON DUPLICATE KEY, which is how
	 * a new row is told apart from a repeat hit.
	 *
	 * @param string $sql  Prepared SQL.
	 * @param string $date Day the row belongs to.
	 * @return bool
	 */
	private function run( $sql, $date ) {
		global $wpdb;

		$previous = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Already prepared by the caller.
		$result = $wpdb->query( $sql );
		$wpdb->suppress_errors( $previous );

		if ( 1 === $result && 0 === stripos( $sql, 'INSERT' ) ) {
			$this->note_new_row( $date );
		}

		return false !== $result;
	}

	/**
	 * Today in the site's timezone unless a date is given.
	 *
	 * @param string|null $date Y-m-d or null.
	 * @return string
	 */
	private function date( $date ) {
		return ( is_string( $date ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) ? $date : wp_date( 'Y-m-d' );
	}

	/**
	 * Transient key for a day's new-row counter.
	 *
	 * @param string $date Y-m-d.
	 * @return string
	 */
	private function cap_key( $date ) {
		return 'nabitrix_newrows_' . str_replace( '-', '', $date );
	}

	/**
	 * Whether today's new-row allowance is used up.
	 *
	 * @param string $date Y-m-d.
	 * @return bool
	 */
	private function new_row_cap_reached( $date ) {
		/**
		 * Filters how many new rows may be created per day across both tables.
		 *
		 * @param int $cap Default 5000.
		 */
		$cap = (int) apply_filters( 'nabitrix_daily_new_row_cap', self::DEFAULT_DAILY_NEW_ROW_CAP );
		return (int) get_transient( $this->cap_key( $date ) ) >= $cap;
	}

	/**
	 * Adds one to today's new-row counter.
	 *
	 * @param string $date Y-m-d.
	 * @return void
	 */
	private function note_new_row( $date ) {
		$key = $this->cap_key( $date );
		set_transient( $key, (int) get_transient( $key ) + 1, 2 * DAY_IN_SECONDS );
	}
}
