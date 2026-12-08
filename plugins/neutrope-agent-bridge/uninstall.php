<?php
/**
 * Remove only this plugin's storage.
 *
 * @package NeutropeWPAgentBridge
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Keep shared data if the legacy installation is still present. Retire files without uninstall.
if ( file_exists( WP_PLUGIN_DIR . '/neutrope-wp-agent-bridge/neutrope-wp-agent-bridge.php' ) ) {
	return;
}

/**
 * Remove only this plugin data for the current site.
 *
 * @return void No return value.
 */
function nwab_uninstall_site(): void {
	global $wpdb;
	wp_clear_scheduled_hook( 'nwab_prune_logs' );
	delete_option( 'nwab_tokens' );
	delete_option( 'nwab_db_version' );
	delete_option( 'nwab_page_writes_enabled' );
	delete_option( 'nwab_basic_gateway_enabled' );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'nwab_page_requests' ) );
	foreach ( array_keys( (array) get_option( 'nwab_flash_users', array() ) ) as $nwab_user_id ) {
		delete_transient( 'nwab_flash_' . absint( $nwab_user_id ) );
	}
	delete_option( 'nwab_flash_users' );
	// Discover only plugin-owned transient names. Escaped LIKE prefixes cannot match other plugins.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall must discover plugin-owned expiring options.
	$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_nwab_' ) . '%', $wpdb->esc_like( '_transient_timeout_nwab_' ) . '%' ) );
	foreach ( $names as $name ) {
		$transient = preg_replace( '/^_transient_(?:timeout_)?/', '', $name );
		delete_transient( $transient );
		delete_option( $name );
	}
	delete_transient( 'nwab_rate_token' );
	delete_transient( 'nwab_rate_ip' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Drop only the plugin-owned access-log table on explicit uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'nwab_access_log' ) );
}

if ( is_multisite() ) {
	$nwab_offset = 0;
	do {
		$nwab_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $nwab_offset,
			)
		);
		foreach ( $nwab_sites as $nwab_site_id ) {
			switch_to_blog( (int) $nwab_site_id );
			nwab_uninstall_site();
			restore_current_blog();
		}
		$nwab_offset += 100;
	} while ( 100 === count( $nwab_sites ) ); // phpcs:ignore Squiz.PHP.DisallowSizeFunctionsInLoops.Found -- The site batch changes every iteration; count is constant-time and must check the current pagination batch.
} else {
	nwab_uninstall_site();
}
