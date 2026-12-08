<?php
/**
 * Avra — removes all plugin data when the plugin is deleted.
 *
 * Runs through Freemius ("after_uninstall"), so Freemius can first report the
 * uninstall and the owner's feedback. A plugin uninstall.php file would stop
 * that, so this logic lives in a function instead.
 *
 * @package Avra
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deletes Avra's options, schedules and tables (free and Pro).
 *
 * The free version and Avra Pro share their data: if another copy of Avra is
 * still installed, nothing is removed.
 */
function avra_uninstall_cleanup() {
	foreach ( (array) glob( WP_PLUGIN_DIR . '/*/avra.php' ) as $other ) {
		if ( trailingslashit( wp_normalize_path( dirname( $other ) ) ) !== trailingslashit( wp_normalize_path( GFB_ASSISTANT_DIR ) ) ) {
			return;
		}
	}

	foreach ( array( 'avra_options', 'avra_usage', 'avra_last_error', 'avra_last_test', 'avra_db_version', 'avra_migrated' ) as $option ) {
		delete_option( $option );
	}
	wp_clear_scheduled_hook( 'avra_daily_cleanup' );

	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removes the plugin's own table.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}avra_log" );

	// Pro data (tables, schedules and options of the Pro features), if present.
	if ( file_exists( GFB_ASSISTANT_DIR . 'includes/pro__premium_only/cleanup.php' ) ) {
		if ( ! defined( 'AVRA_UNINSTALLING' ) ) {
			define( 'AVRA_UNINSTALLING', true );
		}
		require GFB_ASSISTANT_DIR . 'includes/pro__premium_only/cleanup.php';
	}
}

if ( function_exists( 'avra_fs' ) ) {
	avra_fs()->add_action( 'after_uninstall', 'avra_uninstall_cleanup' );
} else {
	// Without Freemius, WordPress calls the function directly.
	register_activation_hook(
		GFB_ASSISTANT_FILE,
		function () {
			register_uninstall_hook( GFB_ASSISTANT_FILE, 'avra_uninstall_cleanup' );
		}
	);
}
