<?php
/**
 * Runs when the plugin is deleted. Data is only removed if "Delete all Uploadwise data" is on.
 * Backups of original images are never removed here, so nothing is lost by accident.
 *
 * @package Uploadwise
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/* The automatic check is always switched off. */
wp_clear_scheduled_hook( 'imgw_auto_check' );
wp_clear_scheduled_hook( 'imgw_auto_check_more' );

$imgw_settings = get_option( 'imgw_settings', array() );
if ( is_array( $imgw_settings ) && ! empty( $imgw_settings['delete_on_uninstall'] ) ) {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables.
	/* The WebP and AVIF copies Uploadwise made beside your images go too. The images themselves are not touched. */
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'imgw_images' ) ) ) ) {
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT attachment_id FROM %i WHERE conv = 1', $wpdb->prefix . 'imgw_images' ) ) as $imgw_id ) {
			$imgw_main = get_attached_file( (int) $imgw_id );
			$imgw_meta = wp_get_attachment_metadata( (int) $imgw_id );
			if ( ! $imgw_main ) {
				continue;
			}
			$imgw_paths = array( $imgw_main );
			if ( is_array( $imgw_meta ) && ! empty( $imgw_meta['sizes'] ) && is_array( $imgw_meta['sizes'] ) ) {
				foreach ( $imgw_meta['sizes'] as $imgw_size ) {
					if ( ! empty( $imgw_size['file'] ) ) {
						$imgw_paths[] = trailingslashit( dirname( $imgw_main ) ) . wp_basename( $imgw_size['file'] );
					}
				}
			}
			foreach ( $imgw_paths as $imgw_path ) {
				foreach ( array( 'webp', 'avif' ) as $imgw_ext ) {
					if ( is_file( $imgw_path . '.' . $imgw_ext ) ) {
						wp_delete_file( $imgw_path . '.' . $imgw_ext );
					}
				}
			}
		}
	}
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'imgw_usage' ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'imgw_images' ) );
	// phpcs:enable
	/* Folders are only labels: removing them does not touch any image. */
	register_taxonomy( 'imgw_folder', 'attachment' );
	$imgw_folders = get_terms(
		array(
			'taxonomy'   => 'imgw_folder',
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	if ( is_array( $imgw_folders ) ) {
		foreach ( $imgw_folders as $imgw_folder ) {
			wp_delete_term( (int) $imgw_folder, 'imgw_folder' );
		}
	}
	foreach ( array( 'imgw_settings', 'imgw_db', 'imgw_scan', 'imgw_last_scan' ) as $imgw_option ) {
		delete_option( $imgw_option );
	}
	delete_metadata( 'user', 0, 'imgw_layout', '', true );
}
