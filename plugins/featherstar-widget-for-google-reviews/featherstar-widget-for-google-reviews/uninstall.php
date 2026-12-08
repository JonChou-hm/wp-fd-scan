<?php
/**
 * Removes everything Featherstar stored in this site's database.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! defined( 'FEATHERSTAR_VERSION' ) ) {
	define( 'FEATHERSTAR_VERSION', '0.1.0' );
}
if ( ! defined( 'FEATHERSTAR_APP' ) ) {
	define( 'FEATHERSTAR_APP', 'https://admin.featherstar.app' );
}
require_once __DIR__ . '/includes/class-featherstar-snapshot.php';
require_once __DIR__ . '/includes/class-featherstar-account.php';

// A connected Featherstar account: Featherstar forgets this site's access too, as with Disconnect.
Featherstar_Account::disconnect();
delete_option( 'featherstar_oauth_client' );
delete_option( 'featherstar_credit_asked' );
delete_option( 'featherstar_rate' );
Featherstar_Snapshot::delete_all();
delete_option( 'featherstar_settings' );
wp_clear_scheduled_hook( 'featherstar_refresh_snapshots' );
foreach ( array( 'woocommerce_featherstar_review_request_settings', 'featherstar_review_requests_log', 'featherstar_review_requests_unsub', 'featherstar_review_requests_stats', 'featherstar_review_qr', 'featherstar_booking_requests', 'featherstar_booking_requests_done' ) as $featherstar_option ) {
	delete_option( $featherstar_option );
}
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'featherstar_send_review_request' );
}
wp_unschedule_hook( 'featherstar_send_review_request' );
wp_unschedule_hook( 'featherstar_booking_requests_sweep' );
delete_transient( 'featherstar_booking_requests_lock' );
delete_transient( 'featherstar_block_widgets' );
