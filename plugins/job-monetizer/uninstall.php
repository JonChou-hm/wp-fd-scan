<?php
/**
 * Job Monetizer Uninstall
 *
 * Fired when the plugin is uninstalled.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

// Remove plugin options.
delete_option( 'jobmo_settings' );
delete_option( 'jobmo_db_version' );
delete_option( 'jobmo_flush_rewrite' );

// Remove rate-limit transients.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        '_transient_jobmo_rate_%',
        '_transient_timeout_jobmo_rate_%'
    )
);

// Drop tracking table.
// Table name is built from the WP-controlled prefix + a hardcoded string —
// not user-supplied. esc_sql() applied as a precaution; $wpdb->prepare()
// cannot be used for DDL statements (DROP TABLE).
$jobmo_table_name = esc_sql( $wpdb->prefix . 'jobmo_tracking' );
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS `{$jobmo_table_name}`" );
