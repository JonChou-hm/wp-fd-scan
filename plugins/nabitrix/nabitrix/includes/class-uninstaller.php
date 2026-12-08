<?php
/**
 * Uninstall routine.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Removes everything the plugin created. Called from uninstall.php, where the autoloader is not available.
 */
final class Uninstaller {

	/**
	 * Drops tables, deletes options and transients, unschedules cron.
	 *
	 * @return void
	 */
	public static function run() {
		Schema::drop();

		delete_option( Settings::OPTION );
		delete_option( Schema::VERSION_OPTION );

		Data_Eraser::delete_transients();

		wp_clear_scheduled_hook( Plugin::PURGE_HOOK );
	}
}
