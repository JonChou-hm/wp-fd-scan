<?php
/**
 * Uninstall handler.
 *
 * @package KeyideasUniversalFilterSearch
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( true === (bool) get_option( 'kufs_delete_data_on_uninstall', false ) ) {
	global $wpdb;

	$kufs_tables = array(
		$wpdb->prefix . 'kufs_filter_items',
		$wpdb->prefix . 'kufs_filter_sets',
		$wpdb->prefix . 'kufs_icon_maps',
		$wpdb->prefix . 'kufs_scan_cache',
		$wpdb->prefix . 'kufs_search_forms',
		$wpdb->prefix . 'kufs_search_synonyms',
		$wpdb->prefix . 'kufs_search_rules',
		$wpdb->prefix . 'kufs_search_index',
		$wpdb->prefix . 'kufs_search_log',
);

	foreach ( $kufs_tables as $kufs_table ) {
		$kufs_table = esc_sql( $kufs_table );
		$wpdb->query( "DROP TABLE IF EXISTS {$kufs_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}

	delete_option( 'kufs_version' );
	delete_option( 'kufs_db_version' );
	delete_option( 'kufs_smart_search_settings' );
	delete_option( 'kufs_search_index_state' );
	delete_option( 'kufs_search_index_lock' );
	delete_option( 'kufs_setup_wizard' );
	delete_option( 'kufs_search_cache_version' );
	delete_transient( 'kufs_setup_wizard_redirect' );

	// Cached search results.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_kufs_ss_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_kufs_ss_' ) . '%'
		)
	);

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'kufs_search_index_batch', null, 'kufs' );
	}

	wp_clear_scheduled_hook( 'kufs_search_index_batch' );
	wp_clear_scheduled_hook( 'kufs_search_log_cleanup' );
delete_option( 'kufs_delete_data_on_uninstall' );
}
