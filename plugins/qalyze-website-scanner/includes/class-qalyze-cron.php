<?php
/**
 * WP-Cron scheduling for automated scans.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedules a daily WP-Cron check that triggers a scan once the configured interval
 * has elapsed. WP-Cron has no native monthly schedule and only fires on a page
 * visit, so "check daily, act once N days have passed" is the reliable pattern.
 */
class Qalyze_Cron {

	const HOOK = 'qalyze_scanner_daily_check';

	/**
	 * Registers the daily cron event on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::HOOK );
		}
	}

	/**
	 * Removes the cron event on plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		$timestamp = wp_next_scheduled( self::HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
		}
	}

	/**
	 * Hooks the scan check into the scheduled event.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'maybe_run_scan' ) );
	}

	/**
	 * Runs an automatic scan, once the site owner has opted in. How often this
	 * actually results in a new scan (weekly for premium, monthly for free) is
	 * decided entirely by the Qalyze API from the account's real subscription
	 * state, not by any tier check here: this daily WP-Cron tick just asks,
	 * and the server answers with the existing scan if one isn't due yet.
	 *
	 * @return void
	 */
	public static function maybe_run_scan() {
		if ( ! (bool) get_option( 'qalyze_auto_scan_enabled', false ) ) {
			return;
		}

		$result = Qalyze_Api::trigger_scan( true );
		if ( is_wp_error( $result ) ) {
			return;
		}

		update_option( 'qalyze_last_scan_triggered', time() );
		update_option( 'qalyze_scan_id', sanitize_text_field( $result['scanId'] ) );
	}
}
