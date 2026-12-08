<?php
/**
 * Uninstall: put quarantined files back, then remove every trace of the plugin.
 *
 * WordPress deletes the plugin files after this script, whatever it does. So
 * when any quarantined media cannot be restored (on any site of a network),
 * uninstall stops with wp_die() before anything is removed: the plugin stays
 * installed and the files stay recoverable.
 *
 * @package SafeMediaCleaner
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'SAFE_MEDIA_CLEANER_PATH' ) ) {
	define( 'SAFE_MEDIA_CLEANER_PATH', plugin_dir_path( __FILE__ ) );
}
require_once SAFE_MEDIA_CLEANER_PATH . 'includes/class-autoloader.php';
SafeMediaCleaner\Autoloader::register();

/**
 * Restore every quarantined item of the current site and check the quarantine
 * folder is empty. Returns an error message, or '' when the site is clear.
 */
function safe_media_cleaner_uninstall_prepare_site(): string {
	global $wpdb;
	$lock = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,5)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
		return __( 'Another Rapid Media Reclaim operation is running. Try again in a minute.', 'rapid-media-reclaim' );
	}
	try {
		if ( ! SafeMediaCleaner\Recovery_Import::uninstall_ready() ) {
			return __( 'Resume pending backup recovery in Tools before uninstalling. Its files, journals and protections were retained.', 'rapid-media-reclaim' );
		}
		if ( ! SafeMediaCleaner\File_Recovery::uninstall_ready() ) {
			return __( 'Standalone file recovery is incomplete. Its manifests, payloads and guards were retained.', 'rapid-media-reclaim' );
		}
		wp_clear_scheduled_hook( 'safe_media_cleaner_scan_continue' );
		wp_clear_scheduled_hook( SafeMediaCleaner\Maintenance::HOOK );
		wp_clear_scheduled_hook( SafeMediaCleaner\Routing_Window::HOOK );
		wp_clear_scheduled_hook( SafeMediaCleaner\Scan_Runner::CLEANUP_HOOK );
		wp_clear_scheduled_hook( SafeMediaCleaner\Status_Index::HOOK );
		wp_clear_scheduled_hook( SafeMediaCleaner\Deferred_Index::HOOK );
		SafeMediaCleaner\Scan_Runner::cancel();
		$table  = SafeMediaCleaner\Installer::table( 'quarantine' );
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live schema check.
		if ( $wpdb->last_error ) {
			return __( 'The database could not be read.', 'rapid-media-reclaim' );
		}
		if ( $exists === $table && ! SafeMediaCleaner\Installer::restore_for_uninstall() ) {
			return __( 'Some quarantined media could not be restored automatically.', 'rapid-media-reclaim' );
		}
		if ( ! SafeMediaCleaner\Merge::uninstall_ready() ) {
			return __( 'Complete or roll back pending reference merges before uninstalling.', 'rapid-media-reclaim' );
		}
		if ( ! SafeMediaCleaner\Installer::quarantine_directory_clear() ) {
			return __( 'The quarantine folder still contains files.', 'rapid-media-reclaim' );
		}
		return '';
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
	}
}

/**
 * Remove the guards, folder, tables, options and meta of the current site.
 * Only called after every site passed safe_media_cleaner_uninstall_prepare_site().
 */
function safe_media_cleaner_uninstall_remove_site(): string {
	global $wpdb;
	$lock = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,5)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live advisory lock.
		return __( 'Another Rapid Media Reclaim operation is running. Try again in a minute.', 'rapid-media-reclaim' );
	}
	try {
		// Recheck under the operation lock; the network preflight may be stale.
		// MySQL advisory locks are recursive on this same connection.
		$error = safe_media_cleaner_uninstall_prepare_site();
		if ( '' !== $error ) {
			return $error;
		}
		if ( ! SafeMediaCleaner\Recovery_Export::remove_for_uninstall() ) {
			return __( 'Private recovery archives could not be removed. Retry cleanup before uninstalling.', 'rapid-media-reclaim' );
		}
		$dir = get_option( 'safe_media_cleaner_quarantine_dir' );
		if ( is_string( $dir ) && preg_match( '/^smc-quarantine-[a-z0-9]{16}$/D', $dir ) ) {
			$uploads = wp_get_upload_dir();
			$path    = trailingslashit( $uploads['basedir'] ) . $dir;
			if ( ! is_link( $path ) ) {
				foreach ( array( '.htaccess', 'index.php', 'web.config' ) as $guard ) {
					if ( ! is_link( $path . '/' . $guard ) && is_file( $path . '/' . $guard ) ) {
						wp_delete_file( $path . '/' . $guard );
					}
				}
				if ( is_dir( $path ) ) {
					$removed = @rmdir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only a verified empty quarantine folder.
					if ( ! $removed ) {
						// A deletion filter, permission failure or new payload must keep recovery data.
						SafeMediaCleaner\Quarantine::ensure_dir();
						return __( 'The quarantine folder could not be removed. Recovery data was retained.', 'rapid-media-reclaim' );
					}
				}
			}
		}
		foreach ( SafeMediaCleaner\Installer::tables() as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names.
		}
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'safe\\_media\\_cleaner\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove this plugin's options by prefix.
		delete_metadata( 'post', 0, '_safe_media_cleaner_keep', '', true );
		delete_metadata( 'post', 0, '_safe_media_cleaner_quarantine_id', '', true );
		delete_metadata( 'post', 0, '_safe_media_cleaner_watch_seen', '', true );
		delete_metadata( 'post', 0, '_safe_media_cleaner_backup', '', true );
		delete_metadata( 'post', 0, '_safe_media_cleaner_merge_guard', '', true );
		wp_clear_scheduled_hook( 'safe_media_cleaner_scan_continue' );
		wp_clear_scheduled_hook( SafeMediaCleaner\Maintenance::HOOK );
		wp_clear_scheduled_hook( SafeMediaCleaner\Routing_Window::HOOK );
		wp_clear_scheduled_hook( SafeMediaCleaner\Scan_Runner::CLEANUP_HOOK );
		wp_clear_scheduled_hook( SafeMediaCleaner\Status_Index::HOOK );
		wp_clear_scheduled_hook( SafeMediaCleaner\Deferred_Index::HOOK );
		return '';
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live advisory lock.
	}
}

/**
 * Enumerate network sites in constant-memory, fresh keyset pages.
 *
 * @return \Generator Site IDs, including archived sites with recovery data.
 */
function safe_media_cleaner_uninstall_sites(): \Generator {
	if ( ! is_multisite() ) {
		yield get_current_blog_id();
		return;
	}
	global $wpdb;
	$after = 0;
	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fresh bounded network recovery enumeration, not a cached site inventory.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT blog_id FROM {$wpdb->blogs} WHERE blog_id>%d ORDER BY blog_id LIMIT 100", $after ) );
		if ( $wpdb->last_error || ! is_array( $ids ) ) {
			wp_die( esc_html__( 'Network recovery inventory could not be verified. All remaining recovery data was retained.', 'rapid-media-reclaim' ) );
		}
		foreach ( $ids as $id ) {
			$after = (int) $id;
			yield $after;
		}
		$count = count( $ids );
	} while ( 100 === $count );
}

// 1. Restore and verify every site before removing anything anywhere.
$safe_media_cleaner_problems = array();
foreach ( safe_media_cleaner_uninstall_sites() as $safe_media_cleaner_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $safe_media_cleaner_site );
	}
	$safe_media_cleaner_error = safe_media_cleaner_uninstall_prepare_site();
	if ( '' !== $safe_media_cleaner_error ) {
		$safe_media_cleaner_problems[] = is_multisite() ? sprintf( '%s: %s', get_home_url(), $safe_media_cleaner_error ) : $safe_media_cleaner_error;
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}

if ( $safe_media_cleaner_problems ) {
	// Stops the deletion before WordPress removes the plugin files.
	wp_die(
		'<p><strong>' . esc_html__( 'Rapid Media Reclaim was not deleted, so your quarantined media stays recoverable.', 'rapid-media-reclaim' ) . '</strong></p><p>' . implode( '<br>', array_map( 'esc_html', $safe_media_cleaner_problems ) ) . '</p><p>' . esc_html__( 'Activate the plugin, restore or delete the items in its Quarantine tab, then delete the plugin again.', 'rapid-media-reclaim' ) . '</p>',
		esc_html__( 'Plugin not deleted', 'rapid-media-reclaim' ),
		array(
			'response'  => 409,
			'back_link' => true,
		)
	);
}

// 2. Every site is clear: remove the plugin's data.
foreach ( safe_media_cleaner_uninstall_sites() as $safe_media_cleaner_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $safe_media_cleaner_site );
	}
	$safe_media_cleaner_error = safe_media_cleaner_uninstall_remove_site();
	if ( is_multisite() ) {
		restore_current_blog();
	}
	if ( '' !== $safe_media_cleaner_error ) {
		wp_die(
			esc_html( $safe_media_cleaner_error ),
			esc_html__( 'Plugin not deleted', 'rapid-media-reclaim' ),
			array(
				'response'  => 409,
				'back_link' => true,
			)
		);
	}
}
