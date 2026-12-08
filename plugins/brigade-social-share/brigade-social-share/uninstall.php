<?php
/**
 * Removes plugin data only when "Delete all data on uninstall" is on.
 *
 * @package BrigadeThemes\SocialShare
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$brigade_share_settings = get_option( 'brigade_share_settings', array() );
if ( empty( $brigade_share_settings['tools']['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
delete_option( 'brigade_share_settings' );
delete_option( 'brigade_share_db_version' );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}brigade_share_clicks" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_brigade\\_share\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
wp_clear_scheduled_hook( 'brigade_share_prune' );
