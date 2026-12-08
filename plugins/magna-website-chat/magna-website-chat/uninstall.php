<?php
/**
 * Uninstall: removes plugin data only when the site owner turned on
 * "Remove data on delete" in the settings.
 *
 * @package Magna_Website_Chat
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$magna_wsc_settings = get_option( 'magna_wsc_settings', array() );
wp_clear_scheduled_hook( 'magna_wsc_cleanup' );

if ( is_array( $magna_wsc_settings ) && ! empty( $magna_wsc_settings['delete_on_uninstall'] ) ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own tables on uninstall.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}magna_wsc_threads, {$wpdb->prefix}magna_wsc_messages, {$wpdb->prefix}magna_wsc_events" );
	delete_option( 'magna_wsc_settings' );
	delete_option( 'magna_wsc_db_version' );
}
