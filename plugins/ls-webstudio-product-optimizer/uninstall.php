<?php
/**
 * Uninstall routine. WordPress runs this file only when the plugin is deleted
 * from the Plugins screen, not when it is deactivated.
 *
 * It removes everything the plugin stored: the suggestions table, its
 * options, the backup copies kept for Undo, and its scheduled event. Changes
 * already applied to products stay exactly as they are, since the merchant
 * approved them and they are now part of the store's own content.
 *
 * The main plugin file is not loaded during uninstall, so every name below is
 * written out in full instead of using the ADDPLUG_CRO_* constants.
 *
 * @package AddPlug_CRO
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's data from the current site.
 */
function addplug_cro_uninstall_site() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'addplug_suggestions' ) );

	$options = array(
		'addplug_cro_last_scan',
		'addplug_cro_db_version',
		'addplug_cro_scan_lock',
		// Legacy options from versions that used an external service.
		'addplug_cro_backend_url',
		'addplug_cro_license_key',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	$meta_keys = array(
		// Product meta.
		'_addplug_backup_title',
		'_addplug_backup_description',
		'_addplug_backup_description_details',
		'_addplug_backup_image_alts',
		// Attachment meta from older versions.
		'_addplug_backup_image_alt',
	);
	foreach ( $meta_keys as $meta_key ) {
		delete_post_meta_by_key( $meta_key );
	}

	wp_clear_scheduled_hook( 'addplug_cro_weekly_analyze' );
}

if ( is_multisite() ) {
	// Each site has its own table, options, meta and schedule.
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $addplug_cro_site_id ) {
		switch_to_blog( $addplug_cro_site_id );
		addplug_cro_uninstall_site();
		restore_current_blog();
	}
} else {
	addplug_cro_uninstall_site();
}
