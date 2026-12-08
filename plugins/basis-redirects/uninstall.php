<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Uninstall cleanup for BasisRedirects.
 *
 * Drops custom tables and deletes options on uninstall.
 *
 * @package BasisRedirects
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Remove tables per-site in multisite
if ( \is_multisite() ) {
	$sites = \get_sites( array( 'fields' => 'ids' ) );
	foreach ( $sites as $blog_id ) {
		\switch_to_blog( $blog_id );
		basisredirects_drop_all_tables_for_uninstall();
		\restore_current_blog();
	}
} else {
	basisredirects_drop_all_tables_for_uninstall();
}

/**
 * Drop all plugin data (custom tables + options).
 *
 * This runs on uninstall only.
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 * @return void
 */

function basisredirects_drop_all_tables_for_uninstall(): void {
	global $wpdb;
	// Direct DB queries are appropriate for uninstall cleanup of custom tables.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}basis_redirects" );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}basis_redirect_logs" );
	\delete_option( 'basis_redirects_options' );
}
