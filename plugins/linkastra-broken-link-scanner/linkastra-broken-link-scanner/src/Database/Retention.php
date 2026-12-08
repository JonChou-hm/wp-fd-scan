<?php
/**
 * Retention: purge old scan results and URLs nothing refers to any more.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Database;

use Linkastra\BrokenLinkScanner\Keys;
use Linkastra\BrokenLinkScanner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bounded, resumable clean-up run by a daily cron event.
 *
 * Rules:
 * - Finished jobs (completed/cancelled/failed) older than the retention
 *   period are deleted with their link rows — except the latest completed
 *   job, whose results are always kept so the report is never empty.
 * - Running, queued and paused jobs are never touched.
 * - URL rows with no link rows left are deleted once they are older than a
 *   grace period, so a URL inserted by a scan that has not yet written its
 *   link row cannot be removed underneath it.
 * - Work stops at a time budget; if anything remains, a follow-up run is
 *   scheduled a few minutes later.
 */
final class Retention {

	/** Seconds per day (literal, so the class works without WordPress constants). */
	const DAY = 86400;

	/** Orphan URLs younger than this (seconds) are kept. */
	const ORPHAN_GRACE = 86400;

	/** Rows deleted per statement. */
	const CHUNK = 1000;

	/** Delay before a follow-up run when the budget ran out (seconds). */
	const FOLLOW_UP_DELAY = 300;

	/**
	 * Database object.
	 *
	 * @var \wpdb|object
	 */
	private $wpdb;

	/**
	 * Jobs repository.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * Links repository.
	 *
	 * @var LinkRepository
	 */
	private $links;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|object|null $wpdb Database object; defaults to the global $wpdb.
	 */
	public function __construct( $wpdb = null ) {
		$this->wpdb  = null === $wpdb ? $GLOBALS['wpdb'] : $wpdb;
		$this->jobs  = new JobRepository( $this->wpdb );
		$this->links = new LinkRepository( $this->wpdb );
	}

	/**
	 * Cron callback.
	 *
	 * @return void
	 */
	public static function cron() {
		$result = ( new self() )->run();

		if ( ! $result['complete'] && ! wp_next_scheduled( Keys::CRON_RETENTION_FOLLOW_UP ) ) {
			wp_schedule_single_event( time() + self::FOLLOW_UP_DELAY, Keys::CRON_RETENTION_FOLLOW_UP );
		}
	}

	/**
	 * Run one bounded clean-up pass.
	 *
	 * @param int|null $now_ts         Current Unix time (tests); defaults to time().
	 * @param float    $budget_seconds Wall-clock budget.
	 * @param int|null $days           Retention days; defaults to the setting.
	 * @return array{jobs:int, links:int, urls:int, complete:bool}
	 */
	public function run( $now_ts = null, $budget_seconds = 10.0, $days = null ) {
		$now_ts   = null === $now_ts ? time() : (int) $now_ts;
		$days     = null === $days ? Settings::retention_days() : max( 1, (int) $days );
		$deadline = microtime( true ) + (float) $budget_seconds;
		$cutoff   = gmdate( 'Y-m-d H:i:s', $now_ts - $days * self::DAY );
		$stats    = array(
			'jobs'     => 0,
			'links'    => 0,
			'urls'     => 0,
			'complete' => false,
		);

		$keep = $this->jobs->latest_completed_id();

		foreach ( $this->jobs->expired_ids( $cutoff, $keep ) as $job_id ) {
			do {
				if ( microtime( true ) >= $deadline ) {
					return $stats;
				}

				$deleted         = $this->links->delete_for_job( $job_id, self::CHUNK );
				$stats['links'] += $deleted;
			} while ( $deleted >= self::CHUNK );

			if ( $this->jobs->delete( $job_id ) ) {
				++$stats['jobs'];
			}
		}

		if ( array() !== $this->jobs->expired_ids( $cutoff, $keep, 1 ) ) {
			return $stats;
			// More expired jobs than one page; continue next run.
		}

		$grace_cutoff = gmdate( 'Y-m-d H:i:s', $now_ts - self::ORPHAN_GRACE );

		do {
			if ( microtime( true ) >= $deadline ) {
				return $stats;
			}

			$deleted        = $this->delete_orphan_urls( $grace_cutoff, self::CHUNK );
			$stats['urls'] += $deleted;
		} while ( $deleted >= self::CHUNK );

		$stats['complete'] = true;

		return $stats;
	}

	/**
	 * Delete up to $limit URL rows that no link row references.
	 *
	 * @param string $created_before UTC datetime; only older rows are deleted.
	 * @param int    $limit          Max rows.
	 * @return int Rows deleted.
	 */
	private function delete_orphan_urls( $created_before, $limit ) {
		$wpdb  = $this->wpdb;
		$urls  = esc_sql( $wpdb->prefix . 'linkastra_bls_urls' );
		$links = esc_sql( $wpdb->prefix . 'linkastra_bls_links' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table names; values prepared.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT u.id FROM `{$urls}` u LEFT JOIN `{$links}` l ON l.url_id = u.id WHERE l.id IS NULL AND u.created_at < %s LIMIT %d", $created_before, (int) $limit ) );
		$ids = array_map( 'intval', (array) $ids );

		if ( array() === $ids ) {
			return 0;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; one %d placeholder per ID.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$urls}` WHERE id IN ({$placeholders})", $ids ) );
	}
}
