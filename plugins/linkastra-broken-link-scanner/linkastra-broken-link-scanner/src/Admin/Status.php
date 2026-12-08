<?php
/**
 * Scan status snapshot shared by the dashboard, the AJAX endpoint, the
 * Dashboard widget and the admin-bar counter.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Admin;

use Linkastra\BrokenLinkScanner\Cron\Scheduler;
use Linkastra\BrokenLinkScanner\Database\JobRepository;
use Linkastra\BrokenLinkScanner\Jobs\JobManager;
use Linkastra\BrokenLinkScanner\Reports\ReportRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status snapshot.
 */
final class Status {

	/** Transient holding the report counts (short cache for widget/admin bar). */
	const COUNTS_TRANSIENT = 'linkastra_bls_report_counts';

	/** Cache lifetime for report counts, seconds. */
	const COUNTS_TTL = 300;

	/**
	 * The scan the report shows: the latest completed scan, or (before the first
	 * scan finishes) the active scan's partial results. 0 if there is nothing.
	 *
	 * @param ReportRepository|null $reports Report repository.
	 * @return int
	 */
	public static function report_job_id( $reports = null ) {
		$reports = $reports ? $reports : new ReportRepository();
		$id      = $reports->latest_job_id();

		if ( $id ) {
			return $id;
		}

		$active = ( new JobManager() )->active();

		return $active ? (int) $active->id : 0;
	}

	/**
	 * Report counts per status (cached for COUNTS_TTL; flushed by every action that changes results).
	 *
	 * @return array{job_id:int, counts:array<string,int>}
	 */
	public static function cached_counts() {
		$cached = get_transient( self::COUNTS_TRANSIENT );

		if ( is_array( $cached ) && isset( $cached['job_id'], $cached['counts'] ) ) {
			return $cached;
		}

		$reports = new ReportRepository();
		$job_id  = self::report_job_id( $reports );
		$data    = array(
			'job_id' => $job_id,
			'counts' => $job_id ? $reports->counts( $job_id ) : array(),
		);

		set_transient( self::COUNTS_TRANSIENT, $data, self::COUNTS_TTL );

		return $data;
	}

	/**
	 * Forget cached counts.
	 *
	 * @return void
	 */
	public static function flush() {
		delete_transient( self::COUNTS_TRANSIENT );
	}

	/**
	 * Progress percentage of a job: reading content is the first half, checking links the second.
	 *
	 * @param object|null $job Job row.
	 * @param int         $due URLs still due for a check.
	 * @return int 0–100.
	 */
	public static function percent( $job, $due ) {
		if ( ! $job ) {
			return 0;
		}

		if ( 'extract' === $job->phase ) {
			$total = max( 1, (int) $job->posts_total );

			return (int) min( 50, floor( 50 * (int) $job->posts_scanned / $total ) );
		}

		$checked = (int) $job->urls_checked;
		$all     = $checked + max( 0, (int) $due );

		return (int) min( 99, 50 + ( $all > 0 ? floor( 50 * $checked / $all ) : 49 ) );
	}

	/**
	 * Estimated seconds remaining, or null while there is not enough data.
	 *
	 * @param object|null $job Job row.
	 * @param int         $due URLs still due.
	 * @param int         $now Unix time.
	 * @return int|null
	 */
	public static function eta( $job, $due, $now ) {
		if ( ! $job || empty( $job->started_at ) || JobRepository::STATUS_RUNNING !== $job->status ) {
			return null;
		}

		$elapsed = max( 1, $now - (int) strtotime( $job->started_at . ' UTC' ) );
		$percent = self::percent( $job, $due );

		if ( $percent < 3 || $elapsed < 10 ) {
			return null;
		}

		return (int) round( $elapsed * ( 100 - $percent ) / $percent );
	}

	/**
	 * Full status snapshot (JSON-safe; all strings already translated, not escaped).
	 *
	 * @return array
	 */
	public static function snapshot() {
		$now     = time();
		$manager = new JobManager();
		$active  = $manager->active();
		$reports = new ReportRepository();
		$due     = $reports->due_count();
		$latest  = ( new JobRepository() )->get( $reports->latest_job_id() );
		$health  = Scheduler::health();
		$format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		$state_labels = array(
			'idle'    => __( 'Idle', 'linkastra-broken-link-scanner' ),
			'queued'  => __( 'Queued — starting shortly', 'linkastra-broken-link-scanner' ),
			'running' => __( 'Running', 'linkastra-broken-link-scanner' ),
			'paused'  => __( 'Paused', 'linkastra-broken-link-scanner' ),
		);

		$state   = $active ? (string) $active->status : 'idle';
		$percent = self::percent( $active, $due );
		$eta     = self::eta( $active, $due, $now );
		$started = $active && ! empty( $active->started_at ) ? (int) strtotime( $active->started_at . ' UTC' ) : null;

		$step = '';
		if ( $active ) {
			$step = 'extract' === $active->phase ? __( 'Reading content', 'linkastra-broken-link-scanner' ) : __( 'Checking links', 'linkastra-broken-link-scanner' );
		}

		$label = isset( $state_labels[ $state ] ) ? $state_labels[ $state ] : $state;
		if ( 'running' === $state ) {
			/* translators: %s: percentage. */
			$label = sprintf( __( 'Running (%s%%)', 'linkastra-broken-link-scanner' ), number_format_i18n( $percent ) );
		}

		$last = null;
		if ( $latest ) {
			$start = ! empty( $latest->started_at ) ? (int) strtotime( $latest->started_at . ' UTC' ) : 0;
			$end   = ! empty( $latest->finished_at ) ? (int) strtotime( $latest->finished_at . ' UTC' ) : 0;
			$last  = array(
				'job_id'   => (int) $latest->id,
				'finished' => $end ? wp_date( $format, $end ) : '',
				'duration' => $start && $end ? human_time_diff( $start, max( $end, $start + 1 ) ) : '',
			);
		}

		return array(
			'state'       => $state,
			'state_label' => $label,
			'active'      => (bool) $active,
			'job_id'      => $active ? (int) $active->id : 0,
			'step'        => $step,
			'percent'     => $percent,
			'posts_done'  => $active ? (int) $active->posts_scanned : 0,
			'posts_total' => $active ? (int) $active->posts_total : 0,
			'urls_found'  => $active ? (int) $active->urls_found : 0,
			'urls_done'   => $active ? (int) $active->urls_checked : 0,
			'due'         => $due,
			'started'     => $started ? wp_date( $format, $started ) : '',
			'elapsed'     => $started ? human_time_diff( $started, max( $now, $started + 1 ) ) : '',
			'eta'         => null === $eta ? '' : human_time_diff( $now, $now + max( 60, $eta ) ),
			'last'        => $last,
			'next_scan'   => null !== $health['next_scan'] ? wp_date( $format, $health['next_scan'] ) : '',
			'issues'      => array_values( wp_list_pluck( $health['issues'], 'message' ) ),
			'cron_issue'  => array() !== array_diff( wp_list_pluck( $health['issues'], 'code' ), array( 'own_site_unreachable', 'curl_missing' ) ),
		);
	}
}
