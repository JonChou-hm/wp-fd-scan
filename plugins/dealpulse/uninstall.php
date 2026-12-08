<?php
/**
 * Fired when the plugin is uninstalled (deleted from the Plugins screen).
 *
 * By default DealPulse keeps all of its data (deals, settings, counters,
 * options) so nothing is lost if it is reinstalled. Data is removed only when
 * the store owner opted in via the "Delete all data" setting (`deleteAll` in
 * the `wpext_dealpulse_settings` option) or by defining the constant
 * `WPEXT_DEALPULSE_REMOVE_ALL_DATA` as true in wp-config.php.
 *
 * Scheduled events are always cleared. This file deliberately does not load
 * the plugin.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Whether the current site opted in to full data removal.
 *
 * @return bool
 */
function wpext_dealpulse_uninstall_should_remove_data() {
	if ( defined( 'WPEXT_DEALPULSE_REMOVE_ALL_DATA' ) && true === WPEXT_DEALPULSE_REMOVE_ALL_DATA ) {
		return true;
	}

	$options = get_option( 'wpext_dealpulse_settings' );

	return is_array( $options ) && ! empty( $options['deleteAll'] );
}

/**
 * Clean up a single site.
 *
 * @return void
 */
function wpext_dealpulse_uninstall_site() {
	global $wpdb;

	wp_clear_scheduled_hook( 'wpext_dealpulse_lifecycle_cron' );

	if ( ! wpext_dealpulse_uninstall_should_remove_data() ) {
		return;
	}

	// Custom tables (see includes/storage/class-db-installer.php).
	$tables = array(
		'wpext_dealpulse_deals',
		'wpext_dealpulse_deal_counters',
		'wpext_dealpulse_deal_evergreen',
		'wpext_dealpulse_plugin_settings',
		'wpext_dealpulse_deal_translations',
	);
	foreach ( $tables as $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall cleanup of the plugin's own tables.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
	}

	// Options and transients (wpext_dealpulse_*, _transient_wpext_dealpulse_*, _transient_timeout_wpext_dealpulse_*).
	$like_patterns = array(
		$wpdb->esc_like( 'wpext_dealpulse_' ) . '%',
		$wpdb->esc_like( '_transient_wpext_dealpulse_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_wpext_dealpulse_' ) . '%',
	);
	foreach ( $like_patterns as $like ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup by prefix.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
	}

	// Product/post meta.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup by prefix.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_wpext_dealpulse_' ) . '%' ) );

	wp_cache_flush();
}

global $wpdb;

if ( is_multisite() ) {
	$wpext_dealpulse_main_site_opt_in = false;
	switch_to_blog( (int) get_main_site_id() );
	$wpext_dealpulse_main_site_opt_in = wpext_dealpulse_uninstall_should_remove_data();
	restore_current_blog();

	$wpext_dealpulse_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $wpext_dealpulse_site_ids as $wpext_dealpulse_site_id ) {
		switch_to_blog( (int) $wpext_dealpulse_site_id );
		wpext_dealpulse_uninstall_site();
		restore_current_blog();
	}

	// Network-wide options/transients, only when the main site opted in.
	if ( $wpext_dealpulse_main_site_opt_in ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup by prefix.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $wpdb->esc_like( 'wpext_dealpulse_' ) . '%', $wpdb->esc_like( '_site_transient_wpext_dealpulse_' ) . '%' ) );
	}
} else {
	wpext_dealpulse_uninstall_site();
}
