<?php
/**
 * Uninstall handler. Data is only removed when the administrator opted in.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$m20sc_options = get_option( 'm20sc_settings', array() );
$m20sc_delete  = is_array( $m20sc_options ) && ! empty( $m20sc_options['general']['delete_data_on_uninstall'] );

if ( ! $m20sc_delete ) {
	// Keep conversations so a re-install resumes where it left off.
	return;
}

global $wpdb;

$m20sc_tables = array(
	$wpdb->prefix . 'm20sc_messages',
	$wpdb->prefix . 'm20sc_chunks',
	$wpdb->prefix . 'm20sc_docs',
	$wpdb->prefix . 'm20sc_bale',
	$wpdb->prefix . 'm20sc_conversations',
);

foreach ( $m20sc_tables as $m20sc_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS `' . str_replace( '`', '', $m20sc_table ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
}

delete_option( 'm20sc_settings' );
delete_option( 'm20sc_db_version' );
delete_option( 'm20sc_plugin_version' );
delete_option( 'm20sc_setup_notice' );

// Remove plugin transients (rate limits, maintenance flags).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_m20sc\\_%' OR option_name LIKE '_transient_timeout_m20sc\\_%'" ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery

wp_clear_scheduled_hook( 'm20sc_hourly_maintenance' );
wp_clear_scheduled_hook( 'm20sc_bale_poll' );
delete_option( 'm20sc_bale_health' );
delete_transient( 'm20sc_counts' );
delete_transient( 'm20sc_bale_notice' );
delete_transient( 'm20sc_bale_poll_lock' );
