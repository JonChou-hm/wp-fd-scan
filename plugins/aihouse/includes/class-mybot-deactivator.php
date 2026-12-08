<?php
/**
 * Handles plugin deactivation.
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MYBOT_Deactivator
 */
class MYBOT_Deactivator {

	/**
	 * Clears the scheduled background jobs and keeps user data intact.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Make sure MYBOT_Queue is loaded before reading its constant.
		if ( function_exists( 'mybot' ) ) {
			mybot();
		}

		wp_clear_scheduled_hook( MYBOT_Queue::CRON_HOOK );
		wp_clear_scheduled_hook( 'mybot_daily_maintenance' );

		delete_transient( MYBOT_INDEX_PROGRESS_TRANSIENT );

		flush_rewrite_rules();
	}
}
