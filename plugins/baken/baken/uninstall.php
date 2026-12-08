<?php
/**
 * Remove all plugin data on uninstall.
 *
 * @package Baken
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

delete_option( 'baken_settings' );
delete_option( 'baken_db_version' );
delete_option( 'baken_llms_cache' );
delete_option( 'baken_external_schema' );
delete_option( 'baken_migrated' );
delete_post_meta_by_key( '_baken_exclude' );
wp_clear_scheduled_hook( 'baken_daily_cleanup' );
wp_clear_scheduled_hook( 'baken_rebuild_llms' );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_baken\\_%' OR option_name LIKE '\\_transient\\_timeout\\_baken\\_%'" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}baken_hits" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}baken_referrals" );
