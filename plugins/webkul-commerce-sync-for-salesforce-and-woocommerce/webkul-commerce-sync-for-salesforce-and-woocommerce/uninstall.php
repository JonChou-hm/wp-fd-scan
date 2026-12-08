<?php
/**
 * Uninstall: remove data only when the "Delete data on uninstall" setting is on.
 *
 * @package Webkul\SalesforceConnector
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$wksfc_settings = get_option( 'wksfc_settings', array() );
if ( empty( $wksfc_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// Revoke tokens is not possible without the plugin code; tokens are deleted with the table.
foreach ( array( 'wksfc_accounts', 'wksfc_feeds', 'wksfc_object_map', 'wksfc_logs' ) as $wksfc_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $wksfc_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

foreach ( array( 'wksfc_settings', 'wksfc_db_version', 'wksfc_installed_at', 'wksfc_wizard_state', 'wksfc_migration_state' ) as $wksfc_option ) {
	delete_option( $wksfc_option );
}

// Transients (metadata cache, OAuth state).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_wksfc\_%' OR option_name LIKE '\_transient\_timeout\_wksfc\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'wksfc' );
}

// Per-user table preferences (Screen Options) on this site.
delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'wksfc_screen_options', '', true );

foreach ( wp_roles()->role_objects as $wksfc_role ) {
	$wksfc_role->remove_cap( 'manage_wksfc' );
}
