<?php
/**
 * Optional WP-Cron based scheduled cleanup. Disabled by default; the
 * administrator must explicitly enable it and choose which modules run.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

class EDBO_Scheduler {

	const HOOK        = 'edbo_scheduled_cleanup';
	const LOCK_OPTION = 'edbo_cleanup_lock';
	const LOCK_TTL    = 300; // 5 minutes; avoids overlapping runs.

	/**
	 * Bootstrap hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'register_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'update_option_edbo_schedule_enabled', array( __CLASS__, 'sync_schedule' ), 10, 2 );
		add_action( 'update_option_edbo_schedule_frequency', array( __CLASS__, 'sync_schedule' ), 10, 2 );
	}

	/**
	 * Register a "weekly" interval; WordPress ships hourly/twicedaily/daily
	 * by default.
	 *
	 * @param array $schedules
	 * @return array
	 */
	public static function register_schedules( $schedules ) {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => did_action( 'init' ) ? __( 'Once Weekly', 'elevoire-database-optimizer' ) : 'Once Weekly',
			);
		}

		return $schedules;
	}

	/**
	 * Available frequency choices.
	 *
	 * @return array slug => label
	 */
	public static function get_frequencies() {
		return array(
			'daily'  => did_action( 'init' ) ? __( 'Daily', 'elevoire-database-optimizer' ) : 'Daily',
			'weekly' => did_action( 'init' ) ? __( 'Weekly', 'elevoire-database-optimizer' ) : 'Weekly',
		);
	}

	/**
	 * Re-schedule (or unschedule) the cron event to match current
	 * settings. Called whenever the enabled flag or frequency changes,
	 * and once on activation.
	 */
	public static function sync_schedule() {
		$enabled = (bool) get_option( 'edbo_schedule_enabled', false );

		wp_clear_scheduled_hook( self::HOOK );

		if ( ! $enabled ) {
			return;
		}

		$frequency = get_option( 'edbo_schedule_frequency', 'weekly' );
		$frequency = array_key_exists( $frequency, self::get_frequencies() ) ? $frequency : 'weekly';

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, $frequency, self::HOOK );
		}
	}

	/**
	 * Cron callback: runs all enabled modules using the same safe,
	 * batched logic as manual cleanup, one batch step per module per
	 * cron tick to keep each run lightweight.
	 */
	public static function run() {
		if ( ! get_option( 'edbo_schedule_enabled', false ) ) {
			return;
		}

		if ( ! self::acquire_lock() ) {
			return; // Another run is already in progress.
		}

		$enabled_modules = (array) get_option( 'edbo_schedule_modules', array() );
		$results         = array();

		try {
			foreach ( EDBO_Cleanup_Registry::all() as $slug => $module ) {
				if ( ! in_array( $slug, $enabled_modules, true ) ) {
					continue;
				}

				$total_processed = 0;
				$safety_counter  = 0;

				do {
					$step = $module->run_batch_step();
					$total_processed += $step['processed'];
					++$safety_counter;
					// Cap iterations per module per cron tick so a very
					// large backlog can't turn one cron run into an
					// unbounded long-running request.
				} while ( ! $step['done'] && $safety_counter < 25 );

				$results[ $slug ] = $total_processed;
			}

			EDBO_Database::clear_cache();

			update_option(
				'edbo_last_scheduled_run',
				array(
					'time'    => time(),
					'success' => true,
					'results' => $results,
				)
			);
		} catch ( Exception $e ) {
			update_option(
				'edbo_last_scheduled_run',
				array(
					'time'    => time(),
					'success' => false,
					'error'   => $e->getMessage(),
				)
			);
		}

		self::release_lock();
	}

	/**
	 * Prevent overlapping scheduled runs.
	 *
	 * @return bool True if the lock was acquired.
	 */
	private static function acquire_lock() {
		$lock = get_option( self::LOCK_OPTION );

		if ( $lock && ( time() - (int) $lock ) < self::LOCK_TTL ) {
			return false;
		}

		update_option( self::LOCK_OPTION, time(), false );

		return true;
	}

	private static function release_lock() {
		delete_option( self::LOCK_OPTION );
	}

	/**
	 * Human summary of the last scheduled run, for the admin UI.
	 *
	 * @return array|null
	 */
	public static function get_last_run() {
		$run = get_option( 'edbo_last_scheduled_run' );

		return is_array( $run ) ? $run : null;
	}
}
