<?php
/**
 * Uninstall handler for Wexlab Client Review.
 *
 * Fires only when the user permanently deletes the plugin from
 * Plugins > Installed Plugins (not on simple deactivation).
 * Removes the plugin's custom database tables and options.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wexlab_cr_comments" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name only (no user input); DROP TABLE runs once on uninstall and cannot use $wpdb->prepare() or be cached.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wexlab_cr_reviews" );  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name only (no user input); DROP TABLE runs once on uninstall and cannot use $wpdb->prepare() or be cached.

delete_option( 'wexlab_cr_db_version' );

// Multisite: clean up on every site in the network.
if ( is_multisite() ) {
	$wexlab_cr_site_ids = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $wexlab_cr_site_ids as $wexlab_cr_site_id ) {
		switch_to_blog( $wexlab_cr_site_id );
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wexlab_cr_comments" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name only (no user input); DROP TABLE runs once on uninstall and cannot use $wpdb->prepare() or be cached.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wexlab_cr_reviews" );  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name only (no user input); DROP TABLE runs once on uninstall and cannot use $wpdb->prepare() or be cached.
		delete_option( 'wexlab_cr_db_version' );
		restore_current_blog();
	}
}
