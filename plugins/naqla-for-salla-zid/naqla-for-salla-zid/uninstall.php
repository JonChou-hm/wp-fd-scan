<?php
/**
 * Fired when Naqla Store Migrator for Salla and Zid is uninstalled.
 *
 * Only purges custom database tables and options when explicitly enabled in plugin settings.
 *
 * @package NaqlaSallaZid
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

( static function (): void {
	// Always remove temporary staging files (they may contain imported customer data).
	$upload   = wp_upload_dir();
	$jobs_dir = trailingslashit( (string) $upload['basedir'] ) . 'naqla-sz-jobs';
	if ( is_dir( $jobs_dir ) ) {
		$files   = (array) glob( $jobs_dir . '/*' );
		$files[] = $jobs_dir . '/.htaccess';
		foreach ( $files as $file ) {
			if ( is_string( $file ) && is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		if ( 2 === count( (array) scandir( $jobs_dir ) ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			rmdir( $jobs_dir );
		}
	}

	$settings = get_option( 'naqla_sz_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['general']['delete_data_on_uninstall'] ) ) {
		return;
	}

	global $wpdb;

	$tables = array(
		'naqla_sz_batches',
		'naqla_sz_entity_map',
		'naqla_sz_redirects',
		'naqla_sz_logs',
	);

	foreach ( $tables as $table ) {
		$full_name = $wpdb->prefix . $table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $full_name ) );
	}

	delete_option( 'naqla_sz_settings' );
	delete_option( 'naqla_sz_db_version' );
} )();
