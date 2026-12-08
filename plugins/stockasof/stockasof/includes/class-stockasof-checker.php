<?php
/**
 * The daily check: every product that holds stock, in batches, then removed products and retention.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * One check is a "run": an id kept in an option and passed to each batch, so a batch of an
 * older, abandoned run does nothing.
 */
class StockAsOf_Checker {

	/** Products per batch. */
	const BATCH = 100;

	/** Option holding the run in progress. */
	const RUN_OPTION = 'stockasof_run';

	/** Option holding the last finished check. */
	const LAST_OPTION = 'stockasof_last_check';

	/** A run older than this (seconds) is treated as abandoned. */
	const STALE = 21600;

	/**
	 * Starts a check.
	 *
	 * @param string   $kind start (the first one) or check.
	 * @param int|null $now  Unix time (tests).
	 * @return string|null The run id, or null when one is already running.
	 */
	public static function start( $kind = 'check', $now = null ) {
		$now     = null === $now ? StockAsOf_Dates::now() : (int) $now;
		$current = get_option( self::RUN_OPTION );
		if ( is_array( $current ) && isset( $current['started'] ) && $now - (int) $current['started'] < self::STALE ) {
			return null;
		}
		$run = array(
			'id'      => wp_generate_password( 16, false ),
			'kind'    => 'start' === $kind ? 'start' : 'check',
			'started' => $now,
			'checked' => 0,
			'written' => 0,
		);
		update_option( self::RUN_OPTION, $run, false );
		StockAsOf_Scheduler::enqueue_batch( $run['id'], 0 );
		return $run['id'];
	}

	/**
	 * Checks one batch and queues the next, or finishes.
	 *
	 * @param string   $run_id Run id.
	 * @param int      $after  Last product id of the batch before.
	 * @param int|null $now    Unix time (tests).
	 */
	public static function batch( $run_id, $after, $now = null ) {
		$run = get_option( self::RUN_OPTION );
		if ( ! is_array( $run ) || ! isset( $run['id'] ) || (string) $run_id !== $run['id'] ) {
			return;
		}
		$ids    = StockAsOf_Store::managed_product_ids( (int) $after, self::BATCH );
		$latest = StockAsOf_Store::latest_for( $ids );
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$last = isset( $latest[ $id ] ) ? $latest[ $id ] : null;
			if ( StockAsOf_Recorder::record( $product, $run['kind'], $last, $now ) ) {
				++$run['written'];
			}
			++$run['checked'];
		}
		update_option( self::RUN_OPTION, $run, false );
		if ( count( $ids ) === self::BATCH ) {
			StockAsOf_Scheduler::enqueue_batch( $run['id'], (int) end( $ids ) );
			return;
		}
		self::finish( $run, $now );
	}

	/**
	 * Marks products that are gone, applies retention and records the finished check.
	 *
	 * @param array    $run The run.
	 * @param int|null $now Unix time (tests).
	 */
	public static function finish( array $run, $now = null ) {
		$now     = null === $now ? StockAsOf_Dates::now() : (int) $now;
		$at      = StockAsOf_Dates::utc( $now );
		$gone    = StockAsOf_Diff::removed_ids( StockAsOf_Store::active_tracked_ids(), StockAsOf_Store::all_managed_ids() );
		$removed = 0;
		if ( ! empty( $gone ) ) {
			$latest = StockAsOf_Store::latest_for( $gone );
			foreach ( $gone as $id ) {
				if ( isset( $latest[ $id ] ) && StockAsOf_Recorder::write_removed( $latest[ $id ], $at ) ) {
					++$removed;
				}
			}
		}
		$deleted = self::apply_retention( $now );
		update_option(
			self::LAST_OPTION,
			array(
				'at'      => $now,
				'kind'    => $run['kind'],
				'checked' => (int) $run['checked'],
				'written' => (int) $run['written'] + $removed,
				'deleted' => $deleted,
			),
			false
		);
		delete_option( self::RUN_OPTION );
		/**
		 * Fires when a daily check has finished.
		 *
		 * @param array $run The run: id, kind, started, checked, written.
		 */
		do_action( 'stockasof_check_done', $run );
	}

	/**
	 * Deletes rows older than the years the store keeps, keeping each product's last row before the cut-off.
	 *
	 * @param int $now Unix time.
	 * @return int Rows deleted.
	 */
	public static function apply_retention( $now ) {
		$settings = StockAsOf_Settings::get();
		$cutoff   = StockAsOf_Retention::cutoff( $now, $settings['keep_years'] );
		if ( null === $cutoff ) {
			return 0;
		}
		$deleted = 0;
		$after   = 0;
		$started = time();
		do {
			$batch    = StockAsOf_Store::old_rows( $cutoff, $after, 500 );
			$deleted += StockAsOf_Store::delete_ids( StockAsOf_Retention::ids_to_delete( $batch['rows'], $cutoff ) );
			$after    = $batch['last_product_id'];
		} while ( $after > 0 && time() - $started < 20 );
		return $deleted;
	}

	/**
	 * The run in progress, or null.
	 *
	 * @return array|null
	 */
	public static function current() {
		$run = get_option( self::RUN_OPTION );
		return is_array( $run ) ? $run : null;
	}

	/**
	 * The last finished check, or null.
	 *
	 * @return array|null
	 */
	public static function last() {
		$last = get_option( self::LAST_OPTION );
		return is_array( $last ) ? $last : null;
	}
}
