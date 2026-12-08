<?php
/**
 * Uninstall: remove options, user meta, and the events table.
 * Coupons are intentionally left in place — they are store data.
 *
 * @package SawirReferral
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'swrf_release_reward' );
	as_unschedule_all_actions( 'swrf_sync_codes' );
}

delete_option( 'swrf_settings' );
delete_option( 'swrf_db_version' );
delete_metadata( 'user', 0, '_swrf_code', '', true );

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}swrf_events" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
