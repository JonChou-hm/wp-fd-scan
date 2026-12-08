<?php
/**
 * Optimazz uninstall — clean up everything the plugin created.
 *
 * Runs when the plugin is deleted. The autoloader is not registered here, so
 * this is intentionally self-contained.
 *
 * @package Optimazz
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// One-off uninstall script: a direct cleanup query and file-scope working
// variables are appropriate here.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

// Per-site data (options, transients, image meta, scheduled events). On a
// multisite network uninstall runs once, so it is repeated for every site.
$optimazz_cleanup_site = static function () {
	global $wpdb;

	// 1. Settings option (and the single-level undo backup).
	delete_option( 'optimazz_settings' );
	delete_option( 'optimazz_settings_backup' );
	delete_option( 'optimazz_version' ); // Post-update reconciliation marker.
	delete_option( 'optimazz_guard' );   // Update safety guard state.
	delete_transient( 'optimazz_upgrading' );     // Post-update work in progress.
	delete_transient( 'optimazz_upgrade_tries' ); // Post-update attempts.
	delete_option( 'optimazz_last_preload' ); // Last auto-preload run (dashboard).
	delete_option( 'optimazz_preload_cursor' ); // Position of a half-finished automatic preload.
	delete_option( 'optimazz_rebuild_urls' ); // Pages waiting for a background rebuild.
	delete_option( 'optimazz_autoload_off' ); // Options switched to not autoload (they stay that way; harmless).
	delete_transient( 'optimazz_preload_urls' ); // Cached preload URL list.
	delete_transient( 'optimazz_preload_urls_breakdown' ); // Counts behind the preload list.
	delete_transient( 'optimazz_preload_lock' ); // Running-chunk lock.
	wp_clear_scheduled_hook( 'optimazz_health_check' );

	// 2. Per-image optimization meta.
	$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_optimazz_image' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery

	// 3. Scheduled events.
	foreach ( array( 'optimazz_preload_cache', 'optimazz_preload_cache_once', 'optimazz_rebuild_stale', 'optimazz_purge_expired', 'optimazz_db_cleanup' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}

	// 4. Transients (incl. the per-stylesheet font-weight cache).
	delete_transient( 'optimazz_wpconfig_unwritable' );
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off cleanup of our own transients on uninstall.
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_optimazz_fw_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_optimazz_fw_' ) . '%'
		)
	);
};

delete_metadata( 'user', 0, 'optimazz_conflict_dismissed', '', true ); // Dismissed cache-conflict notice (users are network-wide).
delete_site_option( 'optimazz_network' ); // Network page-cache settings (multisite).
delete_site_option( 'optimazz_network_version' );
delete_site_transient( 'optimazz_heal' ); // Self-heal throttle (multisite).

// 5. advanced-cache.php drop-in (only if it is ours).
$dropin = WP_CONTENT_DIR . '/advanced-cache.php';
if ( is_file( $dropin ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions -- WP_Filesystem not yet initialized at this point.
	$head = file_get_contents( $dropin, false, null, 0, 256 );
	if ( false !== strpos( (string) $head, 'OPTIMAZZ_DROPIN' ) ) {
		wp_delete_file( $dropin ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
}

// Initialize WP_Filesystem for the config / htaccess edits below.
if ( ! function_exists( 'WP_Filesystem' ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
}
WP_Filesystem();
global $wp_filesystem;

// 6. Remove our single WP_CACHE define from wp-config.php.
$config = ABSPATH . 'wp-config.php';
if ( $wp_filesystem && $wp_filesystem->is_writable( $config ) ) {
	$contents = $wp_filesystem->get_contents( $config );
	if ( false !== $contents ) {
		$contents = preg_replace( "/^\s*define\(\s*['\"]WP_CACHE['\"][^;]*\);\s*\/\/ Added by Optimazz.*\R?/m", '', $contents );
		$wp_filesystem->put_contents( $config, $contents );
	}
}

// Remove our browser-cache block from the root .htaccess.
$htaccess = ABSPATH . '.htaccess';
if ( $wp_filesystem && $wp_filesystem->exists( $htaccess ) && $wp_filesystem->is_writable( $htaccess ) ) {
	$ht = $wp_filesystem->get_contents( $htaccess );
	if ( false !== $ht ) {
		$ht = preg_replace( '/\R?# BEGIN Optimazz Browser Cache.*?# END Optimazz Browser Cache\R?/s', '', $ht );
		$wp_filesystem->put_contents( $htaccess, $ht );
	}
}

// 7. Cache + backup directories.
$optimazz_rrmdir = static function ( $dir ) use ( &$optimazz_rrmdir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	foreach ( (array) scandir( $dir ) as $item ) {
		if ( '.' === $item || '..' === $item ) {
			continue;
		}
		$path = $dir . '/' . $item;
		if ( is_link( $path ) ) {
			wp_delete_file( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- never recurse into symlinks.
		} elseif ( is_dir( $path ) ) {
			$optimazz_rrmdir( $path );
		} else {
			wp_delete_file( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
};

$optimazz_rrmdir( WP_CONTENT_DIR . '/cache/optimazz' );

// Generated CSS (uploads/optimazz) and original-image backups
// (uploads/optimazz-backup) live in each site's own uploads folder.
$optimazz_clean_uploads = static function () use ( $optimazz_rrmdir ) {
	$uploads = wp_get_upload_dir();
	if ( ! empty( $uploads['basedir'] ) ) {
		$optimazz_rrmdir( trailingslashit( $uploads['basedir'] ) . 'optimazz-backup' );
		$optimazz_rrmdir( trailingslashit( $uploads['basedir'] ) . 'optimazz' );
	}
};
// 8. Per-site cleanup — every site of a network in one pass (uninstall runs once).
if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $optimazz_site_id ) {
		switch_to_blog( $optimazz_site_id );
		$optimazz_cleanup_site();
		$optimazz_clean_uploads();
		restore_current_blog();
	}
} else {
	$optimazz_cleanup_site();
	$optimazz_clean_uploads();
}
