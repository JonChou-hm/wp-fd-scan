<?php
/**
 * Uninstall routine for Cyclone Static.
 * Runs when the plugin is deleted from the WordPress admin.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once plugin_dir_path( __FILE__ ) . 'includes/class-cyclone-options.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-cyclone-htaccess.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-cyclone-queue.php';

// Remove .htaccess rules (deactivation should have done this, but belt-and-suspenders)
Cyclone_Htaccess::remove_rules();

// Remove WordPress options
Cyclone_Options::delete_all();
delete_option( 'cyclone_static_log' );
delete_option( 'cyclone_htaccess_version' );
delete_transient( 'cyclone_static_stats' );
delete_transient( 'cyclone_cron_running' );
delete_transient( 'cyclone_cache_htaccess_ok' );
delete_transient( 'cyclone_htaccess_check' );
delete_option( 'cyclone_legacy_cache_dismissed' );

// Drop the queue table
Cyclone_Queue::drop_table();

// Remove the cache directory only if the user explicitly chose 'delete' in the
// deactivation modal. If no choice was made, or they chose 'keep', leave the
// files in place — they cannot be recovered once deleted.
$cyclone_cache_choice  = get_option( 'cyclone_deactivation_cache_choice', '' );
$cyclone_cache_dir     = Cyclone_Options::get_cache_dir();
$cyclone_upload_dir    = wp_upload_dir();
$cyclone_default_cache = $cyclone_upload_dir['basedir'] . '/cyclone-static';

if ( 'delete' === $cyclone_cache_choice && $cyclone_cache_dir === $cyclone_default_cache && is_dir( $cyclone_default_cache ) ) {
	$cyclone_it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $cyclone_default_cache, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $cyclone_it as $cyclone_item ) {
		if ( $cyclone_item->isDir() ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- uninstall context; WP_Filesystem not available
			rmdir( $cyclone_item->getRealPath() );
		} else {
			wp_delete_file( $cyclone_item->getRealPath() );
		}
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- uninstall context; WP_Filesystem not available
	rmdir( $cyclone_default_cache );
}
// If choice is 'keep' or not set: leave the cache directory intact.
// The .htaccess rules have been removed so WordPress handles all traffic normally.
