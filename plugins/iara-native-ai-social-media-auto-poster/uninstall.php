<?php
/**
 * Iara Native AI Social Media Auto Poster uninstall routine.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$inaismap_settings = (array) get_option( 'inaismap_settings', array() );

wp_clear_scheduled_hook( 'inaismap_process_queue' );

delete_option( 'inaismap_worker_lock' );

if ( empty( $inaismap_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;
$inaismap_table = $wpdb->prefix . 'inaismap_jobs';
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Opt-in deletion of the plugin's own queue table; there is no core schema API for this operation.
$wpdb->query(
	$wpdb->prepare( 'DROP TABLE IF EXISTS %i', $inaismap_table )
);
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange

delete_option( 'inaismap_settings' );
delete_option( 'inaismap_db_version' );
delete_option( 'inaismap_legacy_migrated' );
delete_option( 'inaismap_connections' );
delete_post_meta_by_key( '_inaismap_disable' );
delete_post_meta_by_key( '_inaismap_networks_override' );
delete_post_meta_by_key( '_inaismap_networks' );
delete_post_meta_by_key( '_inaismap_ai_image_hash' );
delete_post_meta_by_key( '_inaismap_ai_image_attachment_id' );
delete_post_meta_by_key( '_inaismap_ai_copy_hash' );
delete_post_meta_by_key( '_inaismap_ai_copy_text' );
