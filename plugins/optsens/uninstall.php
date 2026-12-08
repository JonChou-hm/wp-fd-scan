<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Remove plugin option.
delete_option( 'optsens_site_id' );

// Remove API key validation transients. Stored under hashed keys per value
// so we cannot enumerate names; pattern-delete via direct DB call.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- transient cleanup on uninstall; no core API to pattern-delete transients, and caching is moot during uninstall.
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        '_transient_optsens_validate_%',
        '_transient_timeout_optsens_validate_%'
    )
);
