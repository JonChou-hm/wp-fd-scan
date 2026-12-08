<?php
/**
 * Plugin deactivation.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles deactivation routines.
 */
class RaulRochaCalendar_Deactivator {
	/**
	 * Flushes rewrite rules on deactivation.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
