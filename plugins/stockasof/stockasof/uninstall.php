<?php
/**
 * Deleting StockAsOf removes its table, settings, scheduled actions and its own cost field,
 * on every site of a network.
 *
 * @package StockAsOf
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes StockAsOf's data from the current site.
 */
function stockasof_uninstall_site() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing StockAsOf's own table.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'stockasof_history' ) );
	foreach ( array(
		'stockasof_settings',
		'stockasof_db_version',
		'stockasof_started_at',
		'stockasof_off_since',
		'stockasof_off_periods',
		'stockasof_pending_run',
		'stockasof_run',
		'stockasof_last_check',
	) as $option ) {
		delete_option( $option );
	}
	delete_post_meta_by_key( '_stockasof_unit_cost' );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'stockasof_daily_check' );
		as_unschedule_all_actions( 'stockasof_check_batch' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $stockasof_site_id ) {
		switch_to_blog( (int) $stockasof_site_id );
		stockasof_uninstall_site();
		restore_current_blog();
	}
} else {
	stockasof_uninstall_site();
}

// User meta is shared by the whole network.
delete_metadata( 'user', 0, 'stockasof_hide_pro', '', true );
