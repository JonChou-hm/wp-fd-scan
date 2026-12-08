<?php
/**
 * Uninstall handler for PersoNailit.
 *
 * WordPress only runs this file when the plugin is deleted via the Plugins
 * screen (not on a simple deactivation), so it is safe to remove everything
 * the plugin ever wrote: product meta and uploaded files. Nothing here runs
 * unless WP_UNINSTALL_PLUGIN is defined, which WordPress guarantees.
 *
 * @package PersoNailit
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove PersoNailit post meta from every product.
 *
 * Uses a direct query instead of get_posts()/WP_Query so it scales to
 * stores with large catalogs without loading every product into memory.
 *
 * @return void
 */
function personailit_uninstall_remove_post_meta() {
	global $wpdb;

	$meta_keys = array(
		'_personailit_enable',
		'_personailit_elements',
	);

	foreach ( $meta_keys as $meta_key ) {
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $meta_key ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	}
}
personailit_uninstall_remove_post_meta();

/**
 * Remove PersoNailit order-item meta (`_file_path`) left on historical orders.
 *
 * Left in place deliberately would keep dangling references to files that
 * are about to be deleted below, so it is cleaned up alongside them.
 *
 * @return void
 */
function personailit_uninstall_remove_order_item_meta() {
	global $wpdb;

	$table = $wpdb->prefix . 'woocommerce_order_itemmeta';

	// Only touch this table if WooCommerce actually created it.
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		return;
	}

	$wpdb->delete( $table, array( 'meta_key' => '_file_path' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
}
personailit_uninstall_remove_order_item_meta();

/**
 * Removes the two options where PersoNailit stores its settings (see
 * PersoNailit_Settings::GLOBAL_OPTION and ::ELEMENT_DEFAULTS_OPTION).
 *
 * Literal names (not the class's constants) because this file runs
 * standalone, without loading personailit.php or
 * includes/class-settings.php — they have to be kept manually in sync
 * with that class.
 *
 * @return void
 */
function personailit_uninstall_remove_options() {
	delete_option( 'personailit_global_settings' );
	delete_option( 'personailit_element_defaults' );
}
personailit_uninstall_remove_options();

/**
 * Logs a filesystem operation failure during uninstall, only when
 * WP_DEBUG is active. Unlike the plugin's normal periodic cleanup
 * (which walks directories that still have unexpired files, where an
 * rmdir() failure is expected), here the goal is to delete everything
 * — any failure is always worth noting.
 *
 * @param string $message Descriptive message, already including the path involved.
 * @return void
 */
function personailit_uninstall_log_failure( $message ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( '[PersoNailit] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

/**
 * Recursively delete a directory and its contents.
 *
 * @param string $dir Absolute path to the directory.
 * @return void
 */
function personailit_uninstall_delete_dir( $dir ) {

	if ( ! is_dir( $dir ) ) {
		return;
	}

	$items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ( $items as $item ) {
		if ( $item->isDir() ) {
			if ( ! @rmdir( $item->getRealPath() ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				personailit_uninstall_log_failure( sprintf( 'Failed to delete directory "%s".', $item->getRealPath() ) );
			}
		} else {
			if ( ! @unlink( $item->getRealPath() ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				personailit_uninstall_log_failure( sprintf( 'Failed to delete file "%s".', $item->getRealPath() ) );
			}
		}
	}

	if ( ! @rmdir( $dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		personailit_uninstall_log_failure( sprintf( 'Failed to delete top-level directory "%s".', $dir ) );
	}
}

// Remove both the temporary and final upload directories. Resolved at
// runtime via wp_upload_dir() instead of a hardcoded WP_CONTENT_DIR path,
// so this also works with custom uploads locations and multisite.
$personailit_uploads_basedir = wp_upload_dir()['basedir'];

personailit_uninstall_delete_dir( $personailit_uploads_basedir . '/personailit-uploads-temp' );
personailit_uninstall_delete_dir( $personailit_uploads_basedir . '/personailit-uploads' );

/**
 * Clear any cron event left scheduled, in case the plugin was ever force-
 * deleted without going through the normal deactivation hook.
 *
 * Kept as a literal string (not a constant) because this file runs
 * standalone, without loading personailit.php — must match
 * PERSONAILIT_CLEANUP_CRON_HOOK there.
 */
$timestamp = wp_next_scheduled( 'personailit_cleanup_temp_uploads' );

if ( $timestamp ) {
	wp_unschedule_event( $timestamp, 'personailit_cleanup_temp_uploads' );
}