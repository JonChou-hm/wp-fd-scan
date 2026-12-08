<?php
/**
 * Remove Tag Steward configuration and retained operation-history options.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'tag_steward_protected_classifications_v1' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall must permanently remove every non-autoloaded operation option matching the plugin-owned prefix.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( 'tag_steward_operation_' ) . '%'
	)
);
