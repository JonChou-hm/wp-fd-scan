<?php
/**
 * Uninstall — removes the audit tables, options and the plugin's own product meta.
 *
 * Products that this plugin had set to "Don't Sync and show" in Google for WooCommerce get their
 * previous visibility back, so deleting the plugin never leaves them hidden from Google.
 *
 * @package CatcodeMia
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-off uninstall cleanup.
$catcode_mia_rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", '_catcode_mia_gla_prev' ), ARRAY_A );
foreach ( (array) $catcode_mia_rows as $catcode_mia_row ) {
	$catcode_mia_id = (int) $catcode_mia_row['post_id'];
	if ( 'dont-sync-and-show' === (string) get_post_meta( $catcode_mia_id, '_wc_gla_visibility', true ) ) {
		if ( '__none__' === $catcode_mia_row['meta_value'] || '' === $catcode_mia_row['meta_value'] ) {
			delete_post_meta( $catcode_mia_id, '_wc_gla_visibility' );
		} else {
			update_post_meta( $catcode_mia_id, '_wc_gla_visibility', $catcode_mia_row['meta_value'] );
		}
	}
}

$catcode_mia_meta = array(
	'_catcode_mia_gla_prev',
);
foreach ( $catcode_mia_meta as $catcode_mia_key ) {
	$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $catcode_mia_key ), array( '%s' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off cleanup.
}

foreach ( array( 'images', 'products' ) as $catcode_mia_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'catcode_mia_' . $catcode_mia_table ) );
}
// phpcs:enable

foreach ( array( 'catcode_mia_settings', 'catcode_mia_version', 'catcode_mia_scan' ) as $catcode_mia_option ) {
	delete_option( $catcode_mia_option );
}
wp_clear_scheduled_hook( 'catcode_mia_scan_step' );
