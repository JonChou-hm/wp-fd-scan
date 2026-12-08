<?php
/**
 * Deactivation routine.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Runs when the plugin is deactivated. Data is kept; only the scheduled job stops.
 */
final class Deactivator {

	/**
	 * Unschedules the purge job.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( Plugin::PURGE_HOOK );
	}
}
