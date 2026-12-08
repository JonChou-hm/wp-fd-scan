<?php
/**
 * Scheduled maintenance: retention, unanswered reminders and Bale polling.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Cron
 */
class Modir20_SC_Cron {

	const HOOK      = 'm20sc_hourly_maintenance';
	const BALE_HOOK = 'm20sc_bale_poll';
	const LAST_RUN_OPTION = 'm20sc_last_maintenance';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected

		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( self::BALE_HOOK, array( 'Modir20_SC_Bale_Bridge', 'poll' ) );

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}

		self::sync_bale_poll();
	}

	/**
	 * Register the one-minute interval used for Bale polling.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public static function add_schedules( $schedules ) {
		if ( ! isset( $schedules['m20sc_minute'] ) ) {
			$schedules['m20sc_minute'] = array(
				'interval' => MINUTE_IN_SECONDS,
				'display'  => __( 'هر دقیقه (Modir20 Smart Chat)', 'modir20-smart-chat' ),
			);
		}

		return $schedules;
	}

	/**
	 * Schedule the hourly event.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + ( 5 * MINUTE_IN_SECONDS ), 'hourly', self::HOOK );
		}

		self::sync_bale_poll();
	}

	/**
	 * Remove scheduled events.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::BALE_HOOK );
	}

	/**
	 * Start or stop the minute event depending on the Bale mode.
	 *
	 * @return void
	 */
	public static function sync_bale_poll() {
		$needed = Modir20_SC_Bale::is_enabled()
			&& Modir20_SC_Bale::is_configured()
			&& 'cron' === (string) Modir20_SC_Settings::get( 'bale', 'mode', 'cron' );

		if ( $needed && ! wp_next_scheduled( self::BALE_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'm20sc_minute', self::BALE_HOOK );
		} elseif ( ! $needed && wp_next_scheduled( self::BALE_HOOK ) ) {
			wp_clear_scheduled_hook( self::BALE_HOOK );
		}
	}

	/**
	 * Hourly job.
	 *
	 * @return void
	 */
	public static function run() {
		$retention_days = (int) Modir20_SC_Settings::get( 'general', 'retention_days', 180 );

		if ( $retention_days > 0 ) {
			Modir20_SC_DB::purge_old_conversations( $retention_days );
		}

		Modir20_SC_Notifications::notify_unanswered( 10 );

		if ( class_exists( 'Modir20_SC_Bale_Bridge' ) ) {
			Modir20_SC_Bale_Bridge::watchdog();
		}

		// Lets the settings screen tell a stale or disabled cron from a healthy one.
		update_option( self::LAST_RUN_OPTION, time(), false );

		do_action( 'm20sc_maintenance_run' );
	}

	/**
	 * Whether WP-Cron can fire on this site at all.
	 *
	 * @return bool
	 */
	public static function cron_disabled() {
		return defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	}

	/**
	 * Timestamp of the last completed maintenance run.
	 *
	 * @return int 0 when the job never ran.
	 */
	public static function last_run() {
		return (int) get_option( self::LAST_RUN_OPTION, 0 );
	}
}
