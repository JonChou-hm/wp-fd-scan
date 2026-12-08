<?php
/**
 * Recurring cron events the plugin needs on every site where it is active.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Lifecycle;

use Linkastra\BrokenLinkScanner\Keys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ensures recurring events exist (idempotent).
 */
final class Schedules {

	/**
	 * Schedule the daily retention clean-up if it is not scheduled yet (first run an
	 * hour away so activation stays fast), and the automatic scan per the settings.
	 *
	 * @return void
	 */
	public static function ensure() {
		if ( ! wp_next_scheduled( Keys::CRON_RETENTION ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Keys::CRON_RETENTION );
		}

		\Linkastra\BrokenLinkScanner\Cron\Scheduler::ensure();
	}
}
