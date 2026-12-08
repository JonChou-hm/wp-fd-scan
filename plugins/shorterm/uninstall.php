<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 * Data is only removed if the user enabled "Delete all links and statistics" in the settings.
 *
 * @package Shorterm
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes the data of one site.
 */
function shorterm_uninstall_site() {
	global $wpdb;

	if ( ! (int) get_option( 'shorterm_delete_data', 0 ) ) {
		return;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'shorterm_link_clicks' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'shorterm_links' ) );

	delete_option( 'shorterm_db_version' );
	delete_option( 'shorterm_link_total' );
	delete_option( 'shorterm_installed_at' );
	delete_option( 'shorterm_redirect_code' );
	delete_option( 'shorterm_delete_data' );
}

if ( is_multisite() ) {
	$shorterm_sites = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $shorterm_sites as $shorterm_site_id ) {
		switch_to_blog( $shorterm_site_id );
		shorterm_uninstall_site();
		restore_current_blog();
	}
} else {
	shorterm_uninstall_site();
}
