<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package SuiteWaveLabs\BoostBump
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Cleanup routine.
 * Data is preserved by default to protect merchants during troubleshooting/reinstalling,
 * unless "Delete data on uninstall" is ticked under BoostBump → Settings (Admin\SettingsPage).
 */
function boostbump_uninstall_cleanup() {
	// Guard: Only delete data if merchant explicitly enabled the purge option.
	if ( 'yes' !== get_option( 'boostbump_delete_data_on_uninstall', 'no' ) ) {
		return;
	}

	global $wpdb;

	// Drop custom analytics table.
	$table_name = $wpdb->prefix . 'boostbump_stats';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) );

	// Delete custom post type posts and associated metadata.
	$offers = get_posts(
		array(
			'post_type'   => 'boostbump_offer',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);

	if ( ! empty( $offers ) ) {
		foreach ( $offers as $offer_id ) {
			wp_delete_post( $offer_id, true );
		}
	}

	delete_option( 'boostbump_delete_data_on_uninstall' );
	delete_option( 'boostbump_db_version' );
}

if ( is_multisite() ) {
	$boostbump_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $boostbump_sites as $boostbump_site_id ) {
		switch_to_blog( $boostbump_site_id );
		boostbump_uninstall_cleanup();
		restore_current_blog();
	}
} else {
	boostbump_uninstall_cleanup();
}
