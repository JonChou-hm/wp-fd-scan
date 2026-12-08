<?php
/**
 * LazyLink – Uninstall
 *
 * Runs when the plugin is deleted from the WordPress admin.
 * Drops all plugin tables and removes all stored options.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Scoped in a function (rather than loose global-scope variables) so this
 * script's local names can't collide with anything else that might run in
 * the same uninstall request.
 */
function lazylink_uninstall_cleanup() {
	global $wpdb;

	// Drop custom tables.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time uninstall cleanup of this plugin's own tables; no caching API applies.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}lazylink_clicks_daily" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}lazylink_clicks" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}lazylink_categories" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}lazylink_links" );
	// phpcs:enable

	$lazylink_options = array(
		'lazylink_db_version',
		'lazylink_v2_stats_backfilled',
		'lazylink_redirect_type',
		'lazylink_prefix',
		'lazylink_exclude_admins',
		'lazylink_default_rel',
		'lazylink_default_target',
		'lazylink_retention_months',
		'lazylink_prune_daily_too',
		'lazylink_last_cleanup',
		'lazylink_shortcut',
		'lazylink_ta_click_table',
		'lazylink_ta_click_id_col',
		'lazylink_ta_click_date_col',
		'lazylink_ta_url_meta_key',
		'lazylink_ta_exclude_ids',
		'lazylink_ta_id_map',
		'lazylink_ta_excluded_destinations',
		'lazylink_ta_import_stats',
		'lazylink_ta_seed_stats',
		'lazylink_ta_convert_queue',
		'lazylink_ta_convert_run_totals',
	);
	foreach ( $lazylink_options as $lazylink_option ) {
		delete_option( $lazylink_option );
	}

	wp_clear_scheduled_hook( 'lazylink_daily_cleanup' );

	flush_rewrite_rules();
}
lazylink_uninstall_cleanup();
