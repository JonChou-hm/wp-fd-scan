<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$prefix = 'seo_ocd_';

// Delete plugin options
delete_option( "{$prefix}settings" );
if ( is_multisite() ) {
	delete_site_option( "{$prefix}settings" );
}

// Delete custom post meta
$meta_like = $wpdb->esc_like( "_{$prefix}" ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPressVIPMinimum.Performance.DirectDatabaseQuery.DirectQuery -- Bulk cleanup during uninstall; no cacheable alternative
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$meta_like
	)
);

// Delete related transients
$transient_like = $wpdb->esc_like( '_transient_' . $prefix ) . '%';
$transient_timeout_like = $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPressVIPMinimum.Performance.DirectDatabaseQuery.DirectQuery -- Bulk cleanup during uninstall; no cacheable alternative
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$transient_like,
		$transient_timeout_like
	)
);

// Ensure object cache is cleared for post meta and options changes performed above.
if ( function_exists( 'wp_cache_flush' ) ) {
	wp_cache_flush();
}
