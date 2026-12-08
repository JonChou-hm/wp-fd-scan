<?php
/**
 * Uninstall handler.
 *
 * Removes only the settings, transients, and cron event created by this
 * plugin. It never deletes WordPress content — posts, revisions,
 * comments, or any database table — since uninstalling a maintenance
 * tool should never itself perform destructive cleanup.
 *
 * @package Elevoire_Database_Optimizer
 */

// Guard against direct access; WordPress defines this constant when it
// triggers uninstall.php itself.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove all plugin options for the current site.
 */
function edbo_uninstall_remove_options() {
	$options = array(
		'edbo_revisions_keep',
		'edbo_auto_drafts_age_days',
		'edbo_trash_age_days',
		'edbo_schedule_enabled',
		'edbo_schedule_frequency',
		'edbo_schedule_modules',
		'edbo_last_scheduled_run',
		'edbo_last_cleanup',
		'edbo_last_optimization',
		'edbo_db_version',
		'edbo_cleanup_lock',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	delete_transient( 'edbo_tables_cache' );
	delete_transient( 'edbo_overview_cache' );
	delete_transient( 'edbo_activation_notice' );

	wp_clear_scheduled_hook( 'edbo_scheduled_cleanup' );
}

if ( is_multisite() ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$edbo_site_ids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" );

	foreach ( $edbo_site_ids as $edbo_site_id ) {
		switch_to_blog( (int) $edbo_site_id );
		edbo_uninstall_remove_options();
		restore_current_blog();
	}
} else {
	edbo_uninstall_remove_options();
}
