<?php
/**
 * Setup and lifecycle hooks for CF7 Pardot Integration.
 *
 * @package DarwinCF7PardotIntegration
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Activate the plugin.
 */
function cf7_pardot_activate() {
	if ( ! cf7_pardot_is_cf7_active() ) {
		deactivate_plugins( plugin_basename( CF7_PARDOT_PLUGIN_FILE ) );

		wp_die(
			esc_html__( 'Darwin Form Handler for Pardot requires Contact Form 7 to be installed and active before this plugin can be activated.', 'darwin-form-handler-for-pardot' ),
			esc_html__( 'Plugin dependency missing', 'darwin-form-handler-for-pardot' ),
			array( 'back_link' => true )
		);
	}

	if ( ! wp_next_scheduled( 'cf7_pardot_cleanup_event' ) ) {
		wp_schedule_event( time(), 'weekly', 'cf7_pardot_cleanup_event' );
	}

	if ( ! get_option( 'cf7_pardot_version' ) ) {
		add_option( 'cf7_pardot_version', CF7_PARDOT_VERSION );
	}
}

/**
 * Deactivate the plugin.
 */
function cf7_pardot_deactivate() {
	wp_clear_scheduled_hook( 'cf7_pardot_cleanup_event' );
}

add_action( 'cf7_pardot_cleanup_event', 'cf7_pardot_cleanup_uploads' );

/**
 * Clean up uploaded files in cf7-pardot-uploads directory that are older than 30 days.
 */
function cf7_pardot_cleanup_uploads() {
	$wp_upload_dir = wp_upload_dir();

	if ( ! empty( $wp_upload_dir['error'] ) ) {
		return;
	}

	$public_dir = trailingslashit( $wp_upload_dir['basedir'] ) . 'cf7-pardot-uploads';

	if ( ! is_dir( $public_dir ) ) {
		return;
	}

	$threshold = time() - ( 30 * DAY_IN_SECONDS ); // 30 days ago

	try {
		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $public_dir, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $files as $fileinfo ) {
			if ( $fileinfo->isFile() ) {
				$mtime = $fileinfo->getMTime();
				if ( $mtime < $threshold && '.htaccess' !== $fileinfo->getFilename() ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink -- one-time weekly cron cleanup of the plugin's own uploads directory; WP_Filesystem is unnecessary overhead here.
					unlink( $fileinfo->getRealPath() );
				}
			}
		}
	} catch ( Exception $e ) {
		// Suppress exceptions from directory iterator if directory is unreadable.
		unset( $e );
	}
}
