<?php
/**
 * Runs when the plugin is deleted. Fixes that change a WordPress setting are always undone first,
 * so deleting the plugin leaves the site as it was. The collected data (crawler visits, referrals,
 * audit results) and the settings are deleted only when "Delete all data" is on (docs/05 §4).
 *
 * @package GetReport
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'plugin', 'db', 'registry', 'fixes' ) as $getreport_part ) {
	require_once __DIR__ . '/includes/class-getreport-' . $getreport_part . '.php';
}

foreach ( array_keys( GetReport_Fixes::all() ) as $getreport_fix ) {
	if ( GetReport_Fixes::is_on( $getreport_fix ) ) {
		GetReport_Fixes::undo( $getreport_fix );
	}
}

$getreport_delete_all = (bool) GetReport_Plugin::setting( 'delete_on_uninstall' );

foreach ( array( 'getreport_fixes', 'getreport_connected', 'getreport_api_key', 'getreport_weekly', 'getreport_audit_queue', 'getreport_site_facts', 'getreport_audit_finished', 'getreport_site_observed', 'getreport_verify_token', GetReport_Registry::IP_OPTION ) as $getreport_option ) {
	delete_option( $getreport_option );
}
delete_transient( 'getreport_latest' );
delete_transient( 'getreport_access_test' );
delete_transient( 'getreport_import_result' );
delete_transient( 'getreport_autokey_error' );
foreach ( array( 'getreport_weekly_check', 'getreport_weekly_mail', 'getreport_daily', 'getreport_audit_batch' ) as $getreport_hook ) {
	wp_clear_scheduled_hook( $getreport_hook );
}

if ( $getreport_delete_all ) {
	GetReport_Db::drop();
	delete_option( GetReport_Plugin::SETTINGS );
	delete_post_meta_by_key( '_gr_question' );
}
