<?php
/**
 * Plugin Name:       Sync Failure Alerts for Forminator & HubSpot
 * Description:       Get an email when a Forminator entry fails to sync to HubSpot, plus a daily report, so no website lead is silently lost.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  forminator
 * Author:            EnquiryLedger
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sync-failure-alerts
 *
 * @package SyncFailureAlerts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SYNC_FAILURE_ALERTS_VERSION', '0.1.0' );
define( 'SYNC_FAILURE_ALERTS_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-sync-failure-alerts-classifier.php';
require_once __DIR__ . '/includes/class-sync-failure-alerts-settings.php';
require_once __DIR__ . '/includes/class-sync-failure-alerts-store.php';
require_once __DIR__ . '/includes/class-sync-failure-alerts-scanner.php';
require_once __DIR__ . '/includes/class-sync-failure-alerts-notifier.php';
require_once __DIR__ . '/includes/class-sync-failure-alerts-admin.php';

const SYNC_FAILURE_ALERTS_SCAN_HOOK    = 'sync_failure_alerts_scan';
const SYNC_FAILURE_ALERTS_SUMMARY_HOOK = 'sync_failure_alerts_daily_summary';

add_filter(
	'cron_schedules',
	function ( $schedules ) {
		$schedules['sync_failure_alerts_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes (Sync Failure Alerts)', 'sync-failure-alerts' ),
		);
		return $schedules;
	}
);

function sync_failure_alerts_activate() {
	Sync_Failure_Alerts_Store::install();
	Sync_Failure_Alerts_Scanner::set_baseline();
	update_option( 'sync_failure_alerts_activated_at', time(), false );
	Sync_Failure_Alerts_Scanner::ensure_scheduled();
}

function sync_failure_alerts_deactivate() {
	wp_clear_scheduled_hook( SYNC_FAILURE_ALERTS_SCAN_HOOK );
	wp_clear_scheduled_hook( SYNC_FAILURE_ALERTS_SUMMARY_HOOK );
}

register_activation_hook( __FILE__, 'sync_failure_alerts_activate' );
register_deactivation_hook( __FILE__, 'sync_failure_alerts_deactivate' );

add_action(
	SYNC_FAILURE_ALERTS_SCAN_HOOK,
	function () {
		Sync_Failure_Alerts_Scanner::run();
	}
);
add_action(
	SYNC_FAILURE_ALERTS_SUMMARY_HOOK,
	function () {
		Sync_Failure_Alerts_Scanner::run();
		Sync_Failure_Alerts_Notifier::send_summary();
	}
);
add_action(
	'plugins_loaded',
	function () {
		if ( get_option( 'sync_failure_alerts_db_version' ) !== Sync_Failure_Alerts_Store::DB_VERSION ) {
			Sync_Failure_Alerts_Store::install();
		}
		Sync_Failure_Alerts_Scanner::ensure_scheduled();
	}
);

if ( is_admin() ) {
	Sync_Failure_Alerts_Admin::init();
}
