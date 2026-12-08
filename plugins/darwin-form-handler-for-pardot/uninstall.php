<?php
/**
 * Uninstall cleanup for Darwin Form Handler for Pardot.
 *
 * This file is run automatically by WordPress when the plugin is deleted.
 *
 * @package DarwinCF7PardotIntegration
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete version option.
delete_option( 'cf7_pardot_version' );

// Delete all mapped Pardot endpoints saved in post metadata.
delete_post_meta_by_key( '_cf7_pardot_url' );

// Delete transient errors.
delete_transient( 'cf7_pardot_submission_error' );

// Delete uploaded files and the custom directory.
$wp_upload_dir = wp_upload_dir();
if ( empty( $wp_upload_dir['error'] ) ) {
	$public_dir = trailingslashit( $wp_upload_dir['basedir'] ) . 'cf7-pardot-uploads';
	if ( is_dir( $public_dir ) ) {
		try {
			$files = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $public_dir, RecursiveDirectoryIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $files as $fileinfo ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- one-time uninstall cleanup of the plugin's own uploads directory; WP_Filesystem is unnecessary overhead here.
				$todo = ( $fileinfo->isDir() ? 'rmdir' : 'unlink' );
				$todo( $fileinfo->getRealPath() );
			}
			unset( $files );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- see note above.
			rmdir( $public_dir );
		} catch ( Exception $e ) {
			// Suppress exceptions from directory iterator if directory is unreadable.
			unset( $e );
		}
	}
}
