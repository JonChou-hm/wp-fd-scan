<?php
/**
 * Uninstall: settings, the dashboard page and the seller role go. The ledger and withdrawal tables are KEPT - they are
 * the site owner's money records (export them from Marketplace > Reports first if you want them gone).
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'jvmk_settings' );
delete_option( 'jvmk_db_version' );
$jvmk_page = (int) get_option( 'jvmk_dashboard_page' );
if ( $jvmk_page ) {
	wp_delete_post( $jvmk_page, true );
}
delete_option( 'jvmk_dashboard_page' );
wp_clear_scheduled_hook( 'jvmk_daily' );
remove_role( 'jvmk_vendor' );
