<?php
/**
 * Uninstall: remove options and cached reports.
 *
 * @package SalesLens
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'sales_lens_cache_version' );
delete_option( 'sales_lens_settings' );

global $wpdb;
// Remove cached report / AI transients (and their timeouts).
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_sales_lens_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_sales_lens_' ) . '%'
	)
);
