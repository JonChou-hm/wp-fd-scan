<?php
/**
 * Scan job lifecycle: start, pause, resume, cancel, recheck.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Jobs;

use Linkastra\BrokenLinkScanner\Content\PostSource;
use Linkastra\BrokenLinkScanner\Database\JobRepository;
use Linkastra\BrokenLinkScanner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public API for controlling scans (used by the admin screen, cron and WP-CLI).
 *
 * At most one job is active (queued, running or paused) per site.
 */
final class JobManager {

	/**
	 * "Due" time used for manual rechecks: in the past, so they are due on any clock
	 * and are checked before routine rechecks (the queue is ordered by due time).
	 */
	const RECHECK_NOW = '2000-01-01 00:00:00';

	/** Statuses that count as "active". */
	const ACTIVE = array( JobRepository::STATUS_QUEUED, JobRepository::STATUS_RUNNING, JobRepository::STATUS_PAUSED );

	/**
	 * Jobs repository.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * Database object.
	 *
	 * @var \wpdb|object
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|object|null  $wpdb Database object.
	 * @param JobRepository|null $jobs Jobs repository.
	 */
	public function __construct( $wpdb = null, $jobs = null ) {
		$this->wpdb = null === $wpdb ? $GLOBALS['wpdb'] : $wpdb;
		$this->jobs = $jobs ? $jobs : new JobRepository( $this->wpdb );
	}

	/**
	 * The active job, if any.
	 *
	 * @return object|null
	 */
	public function active() {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->jobs->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table; indexed on status.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE status IN (%s, %s, %s) ORDER BY id DESC LIMIT 1", self::ACTIVE[0], self::ACTIVE[1], self::ACTIVE[2] ) );
	}

	/**
	 * Start a scan, or return the job that is already active.
	 *
	 * A scan reads all scannable content, records every link, then checks the links
	 * that are due. (To re-check links without re-reading content, use
	 * recheck_statuses()/recheck_urls(): due links are checked whenever no scan runs.)
	 *
	 * @param string $source manual|cron|cli.
	 * @return array{job_id:int, created:bool}
	 */
	public function start( $source = 'manual' ) {
		$active = $this->active();

		if ( $active ) {
			return array(
				'job_id'  => (int) $active->id,
				'created' => false,
			);
		}

		$settings = array(
			'posts_per_batch'   => (int) Settings::get( 'posts_per_batch' ),
			'urls_per_batch'    => (int) Settings::get( 'urls_per_batch' ),
			'batch_seconds'     => (int) Settings::get( 'batch_seconds' ),
			'requests_per_host' => (int) Settings::get( 'requests_per_host' ),
		);

		$id = $this->jobs->create( $source, $settings );

		if ( $id ) {
			$this->jobs->update_progress( $id, array( 'posts_total' => ( new PostSource( $this->wpdb ) )->count() ) );

			// Links to this site are checked inside WordPress, so every scan re-checks them:
			// a page deleted since the last scan shows up as broken right away.
			( new \Linkastra\BrokenLinkScanner\Database\UrlRepository( $this->wpdb ) )->make_hosts_due( array_keys( \Linkastra\BrokenLinkScanner\Http\UrlSafetyGuard::site_origins() ), self::RECHECK_NOW );
		}

		/**
		 * Fires when a scan job is created.
		 *
		 * @param int    $id     Job ID.
		 * @param string $source manual|cron|cli.
		 */
		do_action( 'linkastra_bls_job_started', $id, $source );

		return array(
			'job_id'  => (int) $id,
			'created' => (bool) $id,
		);
	}

	/**
	 * Pause the active job (takes effect between items).
	 *
	 * @return bool
	 */
	public function pause() {
		$active = $this->active();

		return $active && in_array( $active->status, array( JobRepository::STATUS_QUEUED, JobRepository::STATUS_RUNNING ), true )
			&& $this->jobs->set_status( (int) $active->id, JobRepository::STATUS_PAUSED );
	}

	/**
	 * Resume a paused job.
	 *
	 * @return bool
	 */
	public function resume() {
		$active = $this->active();

		return $active && JobRepository::STATUS_PAUSED === $active->status
			&& $this->jobs->set_status( (int) $active->id, JobRepository::STATUS_QUEUED );
	}

	/**
	 * Cancel the active job (takes effect between items). Its partial results are kept
	 * until retention removes them; the report keeps showing the last completed scan.
	 *
	 * @return bool
	 */
	public function cancel() {
		$active = $this->active();

		return $active && $this->jobs->set_status( (int) $active->id, JobRepository::STATUS_CANCELLED );
	}

	/**
	 * Make URLs with the given statuses due now, so the next run re-checks them.
	 *
	 * @param string[] $statuses e.g. array( 'broken' ) or array( 'unverified', 'server_error' ).
	 * @return int Number of URLs queued.
	 */
	public function recheck_statuses( array $statuses ) {
		$allowed  = array( 'ok', 'redirect_ok', 'broken', 'blocked', 'server_error', 'unverified', 'skipped' );
		$statuses = array_values( array_intersect( $statuses, $allowed ) );

		if ( array() === $statuses ) {
			return 0;
		}

		$wpdb  = $this->wpdb;
		$table = esc_sql( $wpdb->prefix . 'linkastra_bls_urls' );
		$in    = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$args  = array_merge( array( self::RECHECK_NOW ), $statuses );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One %s per status; internal table.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET next_check_at = %s WHERE status IN ({$in})", $args ) );
	}

	/**
	 * Make specific URLs due now.
	 *
	 * @param int[] $url_ids URL IDs.
	 * @return int Number queued.
	 */
	public function recheck_urls( array $url_ids ) {
		$ids = \Linkastra\BrokenLinkScanner\Support\Ids::many( $url_ids );

		if ( array() === $ids ) {
			return 0;
		}

		$wpdb  = $this->wpdb;
		$table = esc_sql( $wpdb->prefix . 'linkastra_bls_urls' );
		$in    = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$args  = array_merge( array( self::RECHECK_NOW ), $ids );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One %d per ID; internal table.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET next_check_at = %s WHERE id IN ({$in})", $args ) );
	}

	/**
	 * Ignore URLs (not checked any more; listed under "Ignored") or un-ignore them.
	 *
	 * @param int[] $url_ids URL IDs.
	 * @param bool  $ignore  True to ignore, false to un-ignore (un-ignored links are rechecked).
	 * @return int URLs changed.
	 */
	public function set_ignored( array $url_ids, $ignore ) {
		$changed = ( new \Linkastra\BrokenLinkScanner\Database\UrlRepository( $this->wpdb ) )->set_ignored( $url_ids, (bool) $ignore );

		if ( ! $ignore && $changed ) {
			$this->recheck_urls( $url_ids );
		}

		return $changed;
	}

	/**
	 * Delete all scan results (scans, links, URLs). Settings are kept.
	 * Refused while a scan is active.
	 *
	 * @return bool
	 */
	public function reset_all() {
		if ( $this->active() ) {
			return false;
		}

		$wpdb = $this->wpdb;

		foreach ( \Linkastra\BrokenLinkScanner\Keys::table_names( $wpdb ) as $table ) {
			if ( preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
				$table = esc_sql( $table );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Validated internal identifier.
				$wpdb->query( "DELETE FROM `{$table}`" );
			}
		}

		delete_option( \Linkastra\BrokenLinkScanner\Keys::OPTION_LAST_TICK );
		wp_clear_scheduled_hook( \Linkastra\BrokenLinkScanner\Keys::CRON_RUN_BATCH );

		/**
		 * Fires after all scan results were deleted.
		 */
		do_action( 'linkastra_bls_results_reset' );

		return true;
	}

	/**
	 * Snapshot of a job's settings.
	 *
	 * @param object $job Job row.
	 * @return array<string, mixed>
	 */
	public static function job_settings( $job ) {
		$settings = json_decode( isset( $job->settings ) ? (string) $job->settings : '', true );

		return is_array( $settings ) ? $settings : array();
	}
}
