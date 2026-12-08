<?php
/**
 * Scheduled refresh of the calendars.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar;

use GruVer\Calendar\Feeds\Settings;

/**
 * WP-Cron only runs when the site has visitors; sites with little traffic can call wp-cron.php from a real cron job.
 */
final class Cron {

	public const HOOK = 'gruver_calendar_refresh';

	/**
	 * Activation: schedule the refresh.
	 */
	public static function activate(): void {
		self::schedule( Settings::options()['interval'] );
	}

	/**
	 * Deactivation: remove the schedule.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * (Re)schedule with the given interval.
	 *
	 * @param string $interval One of Settings::INTERVALS.
	 */
	public static function schedule( string $interval ): void {
		$event = wp_get_scheduled_event( self::HOOK );
		if ( false !== $event && $event->schedule === $interval ) {
			return;
		}
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_event( time() + 60, $interval, self::HOOK );
	}

	/**
	 * Self-healing: schedule again if the event got lost (e.g. after a migration).
	 */
	public static function ensure_scheduled(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			self::activate();
		}
	}
}
