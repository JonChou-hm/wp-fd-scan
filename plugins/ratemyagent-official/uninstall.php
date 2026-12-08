<?php
/**
 * Uninstall Script for RateMyAgent Official Plugin
 *
 * This file is executed when the plugin is deleted from WordPress admin.
 * It removes all plugin data including options, cache files, and transients.
 *
 * @package ratemyagent-official
 * @since 1.6.5
 */

// Exit if not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Initialize WordPress Filesystem API.
if ( ! function_exists( 'WP_Filesystem' ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
}
WP_Filesystem();
global $wp_filesystem;

/**
 * Delete all plugin options from WordPress database
 */
function rma_delete_plugin_options(): void {
	// Main plugin settings.
	delete_option( 'rma-plugin-settings' );

	// Version tracking options.
	delete_option( 'rma_cache_plugin_version' );
	delete_option( 'rma_plugin_db_version' );
}

/**
 * Delete all transients created by the plugin
 */
function rma_delete_plugin_transients(): void {
	// Installation notification transient.
	delete_transient( 'rma-plugin-installation-message' );

	// Clean up any expired transients with plugin prefix.
	// Note: WordPress automatically cleans expired transients, but we ensure cleanup.
	global $wpdb;

	// Delete transients with 'rma-' prefix.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_rma-' ) . '%',
			$wpdb->esc_like( '_transient_timeout_rma-' ) . '%'
		)
	);
}

/**
 * Recursively delete all files and subdirectories in cache directory using WP_Filesystem
 *
 * @param string $dir Directory path to clean.
 * @return bool True on success, false on failure.
 */
function rma_delete_cache_directory( string $dir ): bool {
	global $wp_filesystem;

	if ( ! $wp_filesystem->exists( $dir ) || ! $wp_filesystem->is_dir( $dir ) ) {
		return true;
	}

	$files = $wp_filesystem->dirlist( $dir );

	if ( is_array( $files ) ) {
		foreach ( $files as $file ) {
			$path = trailingslashit( $dir ) . $file['name'];

			if ( 'd' === $file['type'] ) {
				rma_delete_cache_directory( $path );
			} else {
				if ( ! $wp_filesystem->delete( $path ) ) {
					// Log error but continue cleanup attempt.
					error_log( "RMA Plugin Uninstall: Failed to delete file: {$path}" );
				}
			}
		}
	}

	if ( ! $wp_filesystem->rmdir( $dir ) ) {
		error_log( "RMA Plugin Uninstall: Failed to delete directory: {$dir}" );
		return false;
	}

	return true;
}

/**
 * Clean up file-based cache
 */
function rma_delete_plugin_cache(): void {
	$cache_dir = plugin_dir_path( __FILE__ ) . 'cache/data';

	if ( file_exists( $cache_dir ) ) {
		rma_delete_cache_directory( $cache_dir );
	}
}

/**
 * Main uninstall routine
 *
 * This function orchestrates the complete cleanup process:
 * 1. Removes all WordPress options
 * 2. Deletes all transients
 * 3. Clears file-based cache
 */
function rma_uninstall_plugin(): void {
	// Remove plugin options.
	rma_delete_plugin_options();

	// Remove plugin transients.
	rma_delete_plugin_transients();

	// Clear file cache.
	rma_delete_plugin_cache();
}

// Execute uninstall.
rma_uninstall_plugin();
