<?php
/**
 * Removes everything the plugin stored: the API token, the gallery-list cache and short-lived notices.
 *
 * @package Photoproof
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete this plugin's data for the current site.
 *
 * @return void
 */
function photoproof_uninstall_site() {
	global $wpdb;

	delete_option( 'photoproof_api_token' );

	// Transients: gallery list (photoproof_galleries_*) and per-user notices (photoproof_flash_*).
	foreach ( array( 'photoproof_galleries_', 'photoproof_flash_' ) as $prefix ) {
		$like = $wpdb->esc_like( '_transient_' . $prefix ) . '%';
		$time = $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like, $time ) );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $photoproof_site_id ) {
		switch_to_blog( $photoproof_site_id );
		photoproof_uninstall_site();
		restore_current_blog();
	}
} else {
	photoproof_uninstall_site();
}
