<?php
/**
 * Database optimization module — scheduled cleanup of DB bloat.
 *
 * The manual "optimize now" path runs through the REST controller; this module
 * wires the automatic cleanup cron based on the saved schedule.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Database;

use Optimazz\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

class DatabaseModule extends AbstractModule {

	const HOOK = 'optimazz_db_cleanup';

	public function id() {
		return 'database';
	}

	public function name() {
		return __( 'Database', 'optimazz' );
	}

	/**
	 * @return void
	 */
	public function register() {
		add_filter( 'cron_schedules', array( $this, 'add_monthly' ) );
		add_action( self::HOOK, array( $this, 'run' ) );
		$this->reschedule( (string) $this->option( 'schedule', 'off' ) );
	}

	/**
	 * Add a monthly cron interval.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function add_monthly( $schedules ) {
		if ( ! isset( $schedules['monthly'] ) ) {
			$schedules['monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => __( 'Once Monthly', 'optimazz' ),
			);
		}
		return $schedules;
	}

	/**
	 * Ensure the cleanup cron matches the chosen schedule.
	 *
	 * @param string $schedule off|daily|weekly|monthly.
	 * @return void
	 */
	private function reschedule( $schedule ) {
		$next = wp_next_scheduled( self::HOOK );

		if ( 'off' === $schedule ) {
			if ( $next ) {
				wp_unschedule_event( $next, self::HOOK );
			}
			return;
		}

		// Reschedule if missing or recurrence changed.
		$current = $next ? wp_get_schedule( self::HOOK ) : '';
		if ( ! $next || $current !== $schedule ) {
			if ( $next ) {
				wp_unschedule_event( $next, self::HOOK );
			}
			wp_schedule_event( time() + HOUR_IN_SECONDS, $schedule, self::HOOK );
		}
	}

	/**
	 * Cron callback: clean the items enabled in settings, optimize if requested.
	 *
	 * @return void
	 */
	public function run() {
		$opts = array();
		foreach ( Cleaner::keys() as $key ) {
			$opts[ $key ] = (bool) $this->option( $key, false );
		}
		Cleaner::clean( $opts );

		if ( $this->option( 'optimize_tables', false ) ) {
			Cleaner::optimize_tables();
		}
	}
}
