<?php
/**
 * Remove everything this plugin created.
 *
 * Scan results are derived data, reproducible in one click, so leaving tables
 * behind on uninstall would be litter rather than safety.
 *
 * @package Auditwright
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Table names cannot be bound with prepare(), and $wpdb->prefix is set by the
// installation rather than by any request, so interpolation is correct here.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}auditwright_issues" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}auditwright_scans" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}auditwright_runs" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}auditwright_ignores" );
// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL

delete_option( 'auditwright_schema_version' );
delete_option( 'auditwright_agency_name' );

foreach ( array( 'org', 'contact', 'manual', 'manual_date', 'enforcement', 'status', 'page_id', 'run_id', 'generated_at' ) as $auditwright_field ) {
	delete_option( 'auditwright_statement_' . $auditwright_field );
}

// The statement page itself is left alone. It is a published page belonging to
// the site, it may be linked from the footer and referenced in a contract, and
// removing a plugin is not a request to delete content.
