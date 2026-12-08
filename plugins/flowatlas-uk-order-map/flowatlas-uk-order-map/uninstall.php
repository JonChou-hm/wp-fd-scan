<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Removes the plugin's tables, options and transients. Only anonymous district
 * statistics ever lived here, so there is no customer data to erase.
 *
 * @package FlowAtlas_UK_Order_Map
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete everything the plugin created on this site.
 */
function flowukor_uninstall() {
	global $wpdb;

	$stats_table     = $wpdb->prefix . 'flowukor_district_stats';
	$campaigns_table = $wpdb->prefix . 'flowukor_campaigns';

	// A table name cannot be a placeholder; both names come from this install's own prefix.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- DROP TABLE takes no placeholders; the table is the plugin's own.
	$wpdb->query( "DROP TABLE IF EXISTS `{$stats_table}`" );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- DROP TABLE takes no placeholders; the table is the plugin's own.
	$wpdb->query( "DROP TABLE IF EXISTS `{$campaigns_table}`" );

	foreach ( array( 'flowukor_last_synced_at', 'flowukor_last_sync_period', 'flowukor_db_version' ) as $option_key ) {
		delete_option( $option_key );
	}
	delete_transient( 'flowukor_sync_state' );

	// Cached API replies are keyed by a hash, so remove any remaining flowukor_* rows in one go.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'flowukor_' ) . '%',
			$wpdb->esc_like( '_transient_flowukor_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_flowukor_' ) . '%'
		)
	);
}

flowukor_uninstall();
