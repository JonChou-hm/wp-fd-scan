<?php
/**
 * Reservation data is kept when the plugin is deleted, so nothing is lost by accident.
 * To remove everything, add define( 'PRIMORES_REMOVE_DATA', true ); to wp-config.php before deleting.
 *
 * @package Primo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove Primo's tables, options, role and capabilities.
 */
function primores_uninstall() {
	if ( ! defined( 'PRIMORES_REMOVE_DATA' ) || ! PRIMORES_REMOVE_DATA ) {
		return;
	}
	global $wpdb;
	foreach ( array( 'areas', 'tables', 'reservations', 'guests' ) as $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Dropping the plugin's own tables on uninstall, only when the site owner opted in.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'primores_' . $table ) );
	}
	delete_option( 'primores_settings' );
	delete_option( 'primores_tags' );
	delete_option( 'primores_email' );
	delete_option( 'primores_db_version' );
	foreach ( (array) get_option( 'primores_import_index', array() ) as $batch_id ) {
		delete_option( 'primores_import_' . sanitize_key( $batch_id ) );
	}
	delete_option( 'primores_import_index' );
	remove_role( 'primores_host' );
	foreach ( array( 'administrator', 'editor' ) as $role_name ) {
		$role = get_role( $role_name );
		if ( $role ) {
			$role->remove_cap( 'primores_host' );
			$role->remove_cap( 'primores_manage' );
		}
	}
}
primores_uninstall();
