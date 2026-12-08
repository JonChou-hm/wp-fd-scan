<?php
/**
 * Plugin activation.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles activation routines.
 */
class RaulRochaCalendar_Activator {
	/**
	 * Registers rewrite structures and flushes rules.
	 */
	public static function activate(): void {
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/events/class-raul-rocha-calendar-events-cpt.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/venues/class-raul-rocha-calendar-venues-cpt.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/organizers/class-raul-rocha-calendar-organizers-cpt.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/calendars/class-raul-rocha-calendars-cpt.php';

		$events_cpt     = new RaulRochaCalendar_Events_CPT();
		$venues_cpt     = new RaulRochaCalendar_Venues_CPT();
		$organizers_cpt = new RaulRochaCalendar_Organizers_CPT();
		$calendars_cpt  = new RaulRochaCalendar_Calendars_CPT();
		$events_cpt->register_post_type();
		$events_cpt->register_taxonomies();
		$venues_cpt->register_post_type();
		$organizers_cpt->register_post_type();
		$calendars_cpt->register_post_type();

		flush_rewrite_rules();
	}
}
