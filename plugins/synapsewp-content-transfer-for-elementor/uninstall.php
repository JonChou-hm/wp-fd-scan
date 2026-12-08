<?php
/**
 * Removes the plugin's temporary data when it is deleted.
 *
 * Imported pages and Media Library items belong to the site and are kept.
 *
 * @package Content_Transfer_For_Elementor
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Import results are stored as short-lived transients: synwp_ct_result_{user}_{token}.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_synwp_ct_result_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_synwp_ct_result_' ) . '%'
	)
);

delete_option( 'synwp_ct_db_version' );
