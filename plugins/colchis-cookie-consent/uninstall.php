<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-colchis-cc-assets.php';

delete_option( 'colchis_cc_settings' );
delete_option( 'colchis_cc_version' );
delete_option( 'colchis_cc_cookie_scope' );
// Whether the site was connected to the Colchis service, and a connection request that was still waiting.
delete_option( 'colchis_cc_connection' );
delete_option( 'colchis_cc_connect' );
// The copy of the dashboard settings that a connected site keeps, and the cron event that refreshes it.
delete_option( 'colchis_cc_config' );
wp_clear_scheduled_hook( 'colchis_cc_refresh_config' );
// The settings page caches the connection check for a few minutes under a key made from the site's host name.
$colchis_cc_host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
delete_transient( 'colchis_cc_conn_' . md5( $colchis_cc_host ) );
wp_clear_scheduled_hook( 'colchis_cc_refresh_scope' );
wp_clear_scheduled_hook( 'colchis_cc_connect_poll' );
wp_clear_scheduled_hook( 'colchis_cc_legacy_cleanup' );
// "Not now" on the hint about several sites is remembered per user.
delete_metadata( 'user', 0, 'colchis_cc_hint_sites', '', true );
Colchis_CC_Assets::cleanup_legacy();
