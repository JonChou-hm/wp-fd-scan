<?php
/**
 * Fired during plugin activation.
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
 * Class CLSM_Activator
 *
 * Handles activation tasks like table creation, default settings, and cron scheduling.
 */
class CLSM_Activator {

	/**
	 * Run activation logic.
	 */
	public static function activate() {
		// 1. Create DB tables
		require_once CLSM_PLUGIN_DIR . 'includes/class-clsm-db.php';
		CLSM_DB::create_tables();

		// 2. Set default options if they don't exist
		if ( false === get_option( 'clsm_settings' ) ) {
			require_once CLSM_PLUGIN_DIR . 'includes/class-clsm-settings.php';
			update_option( 'clsm_settings', CLSM_Settings::get_defaults() );
		}

		// 3. Set default alert rules if they don't exist
		if ( false === get_option( 'clsm_alert_rules' ) ) {
			$default_rules = array(
				'cron_failed'       => 1,
				'cron_missed'       => 1,
				'php_fatal'         => 1,
				'suspicious_login'  => 1,
				'admin_created'     => 1,
				'plugin_theme'      => 0,
				'user_switching'    => 0,
			);
			update_option( 'clsm_alert_rules', $default_rules );
		}

		// 4. Schedule background tasks
		// Daily logs cleanup
		if ( ! wp_next_scheduled( 'clsm_daily_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'clsm_daily_cleanup' );
		}

		// Cron checker running every 5 minutes
		if ( ! wp_next_scheduled( 'clsm_cron_watch' ) ) {
			wp_schedule_event( time(), 'five_minutes', 'clsm_cron_watch' );
		}

		// Digest dispatch running hourly
		if ( ! wp_next_scheduled( 'clsm_digest_dispatch' ) ) {
			wp_schedule_event( time(), 'hourly', 'clsm_digest_dispatch' );
		}
	}
}




