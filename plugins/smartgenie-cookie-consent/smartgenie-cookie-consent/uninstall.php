<?php
/**
 * Removes the plugin's records table, options and scheduled purge when the plugin is deleted, on every site of a
 * multisite network.
 *
 * @package SmartConsent
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Cleans up the current site.
 */
function smartconsent_uninstall_current_site() {
	global $wpdb;
	wp_clear_scheduled_hook( 'smartconsent_purge_records' );
	wp_clear_scheduled_hook( 'smartconsent_register_retry' );
	delete_option( 'smartconsent_register_pending' );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}smartconsent_records" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	delete_option( 'smartconsent_site_id' );
	delete_option( 'smartconsent_powered_by' );
	delete_option( 'smartconsent_records_mode' );
	delete_option( 'smartconsent_db_version' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $smartconsent_blog_id ) {
		switch_to_blog( $smartconsent_blog_id );
		smartconsent_uninstall_current_site();
		restore_current_blog();
	}
} else {
	smartconsent_uninstall_current_site();
}
