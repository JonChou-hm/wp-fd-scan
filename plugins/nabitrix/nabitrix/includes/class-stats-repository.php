<?php
/**
 * Aggregate read queries for the dashboard.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Read side of the hit tables. All windows are whole days in the site's timezone, counted back from today
 * (today included). Date arithmetic is done on plain dates, so daylight-saving shifts cannot move a day.
 */
final class Stats_Repository {

	/**
	 * Ranges (in days) the dashboard offers.
	 */
	const ALLOWED_RANGES = array( 7, 30, 90, 180, 365 );

	/**
	 * Today as Y-m-d.
	 *
	 * @var string
	 */
	private $today;

	/**
	 * Sets "today" (injectable so tests do not depend on the clock).
	 *
	 * @param string|null $today Y-m-d, or null for the current site date.
	 */
	public function __construct( $today = null ) {
		$this->today = ( is_string( $today ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $today ) ) ? $today : wp_date( 'Y-m-d' );
	}

	/**
	 * First and last day of a window.
	 *
	 * @param int $days   Window length.
	 * @param int $window 0 = the current window, 1 = the one before it, and so on.
	 * @return array { 0: start Y-m-d, 1: end Y-m-d }
	 */
	public function window( $days, $window = 0 ) {
		$end   = $this->shift( $this->today, -$days * $window );
		$start = $this->shift( $end, -( $days - 1 ) );
		return array( $start, $end );
	}

	/**
	 * Totals for the current window and the one before it.
	 *
	 * @param int $days Window length.
	 * @return array { current: totals, previous: totals }
	 */
	public function summary( $days ) {
		list( $start, $end ) = $this->window( $days, 0 );
		list( $pstart, $pend ) = $this->window( $days, 1 );

		return array(
			'current'  => $this->totals( $start, $end ),
			'previous' => $this->totals( $pstart, $pend ),
		);
	}

	/**
	 * One value per day for the window, days without data as 0.
	 *
	 * @param int    $days   Window length.
	 * @param string $series 'bots' or 'referrals'.
	 * @return array List of { date, value }.
	 */
	public function timeseries( $days, $series ) {
		global $wpdb;

		list( $start, $end ) = $this->window( $days );
		$table               = 'referrals' === $series ? Schema::referrals_table() : Schema::bot_hits_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT hit_date, SUM(hits) AS total FROM {$table} WHERE hit_date BETWEEN %s AND %s GROUP BY hit_date",
				$start,
				$end
			),
			ARRAY_A
		);
		// phpcs:enable

		$by_date = array();
		foreach ( (array) $rows as $row ) {
			$by_date[ $row['hit_date'] ] = (int) $row['total'];
		}

		$points = array();
		for ( $date = $start; $date <= $end; $date = $this->shift( $date, 1 ) ) {
			$points[] = array(
				'date'  => $date,
				'value' => $by_date[ $date ] ?? 0,
			);
		}

		return $points;
	}

	/**
	 * Pages with the most AI activity (bot hits plus AI referrals).
	 *
	 * @param int $days  Window length.
	 * @param int $limit Maximum pages.
	 * @return array List of { path, bot_hits, referral_hits }.
	 */
	public function top_pages( $days, $limit ) {
		global $wpdb;

		list( $start, $end ) = $this->window( $days );
		$bots                = Schema::bot_hits_table();
		$refs                = Schema::referrals_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT MAX(path) AS path, SUM(bot_hits) AS bot_hits, SUM(referral_hits) AS referral_hits
				FROM (
					SELECT url_hash, MAX(path) AS path, SUM(hits) AS bot_hits, 0 AS referral_hits
					FROM {$bots} WHERE hit_date BETWEEN %s AND %s GROUP BY url_hash
					UNION ALL
					SELECT url_hash, MAX(path) AS path, 0 AS bot_hits, SUM(hits) AS referral_hits
					FROM {$refs} WHERE hit_date BETWEEN %s AND %s GROUP BY url_hash
				) AS combined
				GROUP BY url_hash
				ORDER BY SUM(bot_hits) + SUM(referral_hits) DESC, path ASC
				LIMIT %d",
				$start,
				$end,
				$start,
				$end,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		$pages = array();
		foreach ( (array) $rows as $row ) {
			$pages[] = array(
				'path'          => $row['path'],
				'bot_hits'      => (int) $row['bot_hits'],
				'referral_hits' => (int) $row['referral_hits'],
			);
		}

		return $pages;
	}

	/**
	 * Hits per bot in the window.
	 *
	 * @param int $days Window length.
	 * @return array List of { bot_id, hits, last_seen }, most hits first.
	 */
	public function bots( $days ) {
		global $wpdb;

		list( $start, $end ) = $this->window( $days );
		$table               = Schema::bot_hits_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT bot_id, SUM(hits) AS hits, MAX(hit_date) AS last_seen FROM {$table} WHERE hit_date BETWEEN %s AND %s GROUP BY bot_id ORDER BY hits DESC, bot_id ASC",
				$start,
				$end
			),
			ARRAY_A
		);
		// phpcs:enable

		$bots = array();
		foreach ( (array) $rows as $row ) {
			$bots[] = array(
				'bot_id'    => $row['bot_id'],
				'hits'      => (int) $row['hits'],
				'last_seen' => $row['last_seen'],
			);
		}

		return $bots;
	}

	/**
	 * Referral hits per source in the window, split by how they were detected.
	 *
	 * @param int $days Window length.
	 * @return array List of { source_id, referrer, utm, beacon, total }, most hits first.
	 */
	public function referrals( $days ) {
		global $wpdb;

		list( $start, $end ) = $this->window( $days );
		$table               = Schema::referrals_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT source_id, match_type, SUM(hits) AS hits FROM {$table} WHERE hit_date BETWEEN %s AND %s GROUP BY source_id, match_type",
				$start,
				$end
			),
			ARRAY_A
		);
		// phpcs:enable

		$sources = array();
		foreach ( (array) $rows as $row ) {
			$id = $row['source_id'];
			if ( ! isset( $sources[ $id ] ) ) {
				$sources[ $id ] = array(
					'source_id' => $id,
					'referrer'  => 0,
					'utm'       => 0,
					'beacon'    => 0,
					'total'     => 0,
				);
			}
			if ( isset( $sources[ $id ][ $row['match_type'] ] ) ) {
				$sources[ $id ][ $row['match_type'] ] += (int) $row['hits'];
			}
			$sources[ $id ]['total'] += (int) $row['hits'];
		}

		$sources = array_values( $sources );
		usort(
			$sources,
			static function ( $a, $b ) {
				return array( $b['total'], $a['source_id'] ) <=> array( $a['total'], $b['source_id'] );
			}
		);

		return $sources;
	}

	/**
	 * Whether anything has been recorded yet (drives the empty state).
	 *
	 * @return bool
	 */
	public function has_data() {
		global $wpdb;

		$bots = Schema::bot_hits_table();
		$refs = Schema::referrals_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (bool) $wpdb->get_var( "SELECT EXISTS (SELECT 1 FROM {$bots} LIMIT 1) OR EXISTS (SELECT 1 FROM {$refs} LIMIT 1)" );
		// phpcs:enable
	}

	/**
	 * Totals for one window.
	 *
	 * @param string $start First day.
	 * @param string $end   Last day.
	 * @return array { bot_hits, bots, pages, referral_hits }
	 */
	private function totals( $start, $end ) {
		global $wpdb;

		$bots = Schema::bot_hits_table();
		$refs = Schema::referrals_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$bot_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(hits), 0) AS hits, COUNT(DISTINCT bot_id) AS bots, COUNT(DISTINCT url_hash) AS pages FROM {$bots} WHERE hit_date BETWEEN %s AND %s",
				$start,
				$end
			),
			ARRAY_A
		);
		$referrals = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(hits), 0) FROM {$refs} WHERE hit_date BETWEEN %s AND %s",
				$start,
				$end
			)
		);
		// phpcs:enable

		return array(
			'bot_hits'      => (int) ( $bot_row['hits'] ?? 0 ),
			'bots'          => (int) ( $bot_row['bots'] ?? 0 ),
			'pages'         => (int) ( $bot_row['pages'] ?? 0 ),
			'referral_hits' => (int) $referrals,
		);
	}

	/**
	 * Moves a Y-m-d date by whole days.
	 *
	 * @param string $date Y-m-d.
	 * @param int    $days Days to add (may be negative).
	 * @return string Y-m-d.
	 */
	private function shift( $date, $days ) {
		$moved = new \DateTimeImmutable( $date . ' 00:00:00', new \DateTimeZone( 'UTC' ) );
		return $moved->modify( sprintf( '%+d days', $days ) )->format( 'Y-m-d' );
	}
}
