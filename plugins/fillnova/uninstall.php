<?php
/**
 * Uninstall Fillnova. Data is only removed when the "Delete all data on uninstall" setting is enabled.
 *
 * @package Fillnova
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$fillnova_settings = get_option( 'fillnova_settings', array() );
if ( empty( $fillnova_settings['delete_data'] ) ) {
	return;
}

global $wpdb;
$fillnova_ids = get_posts(
	array(
		'post_type'      => 'fillnova_form',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $fillnova_ids as $fillnova_id ) {
	wp_delete_post( $fillnova_id, true );
}
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fillnova_entries" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fillnova_stats" );
// phpcs:enable
foreach ( array( 'fillnova_settings', 'fillnova_db_version', 'fillnova_ai_usage', 'fillnova_pro_license' ) as $fillnova_opt ) {
	delete_option( $fillnova_opt );
}
