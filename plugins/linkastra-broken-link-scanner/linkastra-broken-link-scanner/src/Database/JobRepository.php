<?php
/**
 * Storage for scan jobs (linkastra_bls_jobs).
 *
 * Phase 2 covers creation, status and retention queries. Leasing, progress
 * cursors and counters are driven by the job engine in Phase 7.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scan job records.
 */
final class JobRepository {

	const STATUS_QUEUED    = 'queued';
	const STATUS_RUNNING   = 'running';
	const STATUS_PAUSED    = 'paused';
	const STATUS_CANCELLED = 'cancelled';
	const STATUS_COMPLETED = 'completed';
	const STATUS_FAILED    = 'failed';

	/** Statuses after which a job never runs again. */
	const FINISHED = array( self::STATUS_COMPLETED, self::STATUS_CANCELLED, self::STATUS_FAILED );

	/** Allowed job sources. */
	const SOURCES = array( 'manual', 'cron', 'cli' );

	/**
	 * Database object.
	 *
	 * @var \wpdb|object
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|object|null $wpdb Database object; defaults to the global $wpdb.
	 */
	public function __construct( $wpdb = null ) {
		$this->wpdb = null === $wpdb ? $GLOBALS['wpdb'] : $wpdb;
	}

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public function table() {
		$wpdb = $this->wpdb;
		return $wpdb->prefix . 'linkastra_bls_jobs';
	}

	/**
	 * Create a queued job.
	 *
	 * @param string               $source   manual|cron|cli.
	 * @param array<string, mixed> $settings Settings snapshot stored as JSON.
	 * @param string|null          $now      UTC datetime; defaults to now.
	 * @return int Job ID (0 on failure).
	 */
	public function create( $source = 'manual', array $settings = array(), $now = null ) {
		$wpdb   = $this->wpdb;
		$now    = null === $now ? gmdate( 'Y-m-d H:i:s' ) : $now;
		$source = in_array( $source, self::SOURCES, true ) ? $source : 'manual';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table; $wpdb->insert() prepares values.
		$ok = $wpdb->insert(
			$this->table(),
			array(
				'status'     => self::STATUS_QUEUED,
				'source'     => $source,
				'created_at' => $now,
				'updated_at' => $now,
				'settings'   => wp_json_encode( $settings ),
			)
		);

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Fetch one job.
	 *
	 * @param int $id Job ID.
	 * @return object|null
	 */
	public function get( $id ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; values prepared.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $id ) );
	}

	/**
	 * Change a job's status. Finished statuses also stamp finished_at.
	 *
	 * @param int         $id     Job ID.
	 * @param string      $status One of the STATUS_* constants.
	 * @param string|null $now    UTC datetime; defaults to now.
	 * @return bool False for unknown statuses or DB errors.
	 */
	public function set_status( $id, $status, $now = null ) {
		$wpdb  = $this->wpdb;
		$valid = array( self::STATUS_QUEUED, self::STATUS_RUNNING, self::STATUS_PAUSED, self::STATUS_CANCELLED, self::STATUS_COMPLETED, self::STATUS_FAILED );

		if ( ! in_array( $status, $valid, true ) ) {
			return false;
		}

		$now  = null === $now ? gmdate( 'Y-m-d H:i:s' ) : $now;
		$data = array(
			'status'     => $status,
			'updated_at' => $now,
		);

		if ( in_array( $status, self::FINISHED, true ) ) {
			$data['finished_at'] = $now;
		}

		if ( self::STATUS_RUNNING === $status ) {
			$job = $this->get( $id );
			if ( $job && null === $job->started_at ) {
				$data['started_at'] = $now;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; $wpdb->update() prepares values.
		return false !== $wpdb->update( $this->table(), $data, array( 'id' => (int) $id ) );
	}

	/** Columns update_progress() may write. */
	const PROGRESS_COLUMNS = array( 'phase', 'posts_total', 'posts_scanned', 'urls_found', 'urls_checked', 'errors', 'cursor_post_id', 'error_code', 'summary' );

	/**
	 * Set progress columns (whitelisted).
	 *
	 * @param int                  $id     Job ID.
	 * @param array<string, mixed> $fields Columns.
	 * @return bool
	 */
	public function update_progress( $id, array $fields ) {
		$wpdb = $this->wpdb;
		$data = array_intersect_key( $fields, array_flip( self::PROGRESS_COLUMNS ) );

		if ( array() === $data ) {
			return false;
		}

		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; $wpdb->update() prepares values.
		return false !== $wpdb->update( $this->table(), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Record one processed post atomically: move the cursor and add to the counters
	 * in a single statement, so a crash can never count a post twice.
	 *
	 * @param int $id         Job ID.
	 * @param int $post_id    Post just processed.
	 * @param int $urls_found Unique URLs found in it.
	 * @param int $errors     1 if the post failed.
	 * @return bool
	 */
	public function advance_post( $id, $post_id, $urls_found, $errors = 0 ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table; values prepared.
		return false !== $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET cursor_post_id = %d, posts_scanned = posts_scanned + 1, urls_found = urls_found + %d, errors = errors + %d, updated_at = %s WHERE id = %d AND cursor_post_id < %d", $post_id, $urls_found, $errors, gmdate( 'Y-m-d H:i:s' ), $id, $post_id ) );
	}

	/**
	 * Add to the checked-URL counter.
	 *
	 * @param int $id Job ID.
	 * @param int $n  Count.
	 * @return void
	 */
	public function add_checked( $id, $n ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table; values prepared.
		$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET urls_checked = urls_checked + %d, updated_at = %s WHERE id = %d", $n, gmdate( 'Y-m-d H:i:s' ), $id ) );
	}

	/**
	 * Current status of a job (fresh from the database).
	 *
	 * @param int $id Job ID.
	 * @return string '' if missing.
	 */
	public function status_of( $id ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table; primary key lookup.
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM `{$table}` WHERE id = %d", $id ) );
	}

	/**
	 * ID of the most recently completed job (its results are what the UI shows).
	 *
	 * @return int 0 if none.
	 */
	public function latest_completed_id() {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; values prepared.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE status = %s ORDER BY id DESC LIMIT 1", self::STATUS_COMPLETED ) );
	}

	/**
	 * Finished jobs older than $cutoff, excluding $keep_id, oldest first.
	 *
	 * @param string $cutoff  UTC datetime.
	 * @param int    $keep_id Job ID never returned (latest completed).
	 * @param int    $limit   Max IDs.
	 * @return int[]
	 */
	public function expired_ids( $cutoff, $keep_id, $limit = 50 ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; values prepared.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE status IN (%s, %s, %s) AND COALESCE(finished_at, created_at) < %s AND id <> %d ORDER BY id ASC LIMIT %d", self::STATUS_COMPLETED, self::STATUS_CANCELLED, self::STATUS_FAILED, $cutoff, $keep_id, max( 1, (int) $limit ) ) );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Delete a job row (its links must be deleted first).
	 *
	 * @param int $id Job ID.
	 * @return bool
	 */
	public function delete( $id ) {
		$wpdb = $this->wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; $wpdb->delete() prepares values.
		return false !== $wpdb->delete( $this->table(), array( 'id' => (int) $id ) );
	}
}
