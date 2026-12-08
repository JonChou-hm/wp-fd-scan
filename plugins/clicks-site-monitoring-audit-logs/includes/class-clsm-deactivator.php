<?php
/**
 * Fired during plugin deactivation.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Includes
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Deactivator
 *
 * Handles deactivation tasks, clean up schedules.
 */
class CLSM_Deactivator {

	/**
	 * Run deactivation logic.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'clsm_daily_cleanup' );
		wp_clear_scheduled_hook( 'clsm_cron_watch' );
		wp_clear_scheduled_hook( 'clsm_digest_dispatch' );
	}
}



