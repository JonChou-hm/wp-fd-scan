<?php
/**
 * Uninstall cleanup for AI Visibility.
 *
 * Removes everything the plugin stored: both log tables, every option and
 * transient, the per-post schema/language meta, and the scheduled cleanup.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's data from the current site.
 */
function focuaivi_uninstall_site() {
	global $wpdb;

	wp_clear_scheduled_hook( 'focuaivi_daily_cleanup' );

	$tables = array(
		esc_sql( $wpdb->prefix . 'focuaivi_agent_log' ),
		esc_sql( $wpdb->prefix . 'focuaivi_raw_bot_log' ),
		// Pre-release table name, in case the migration never ran.
		esc_sql( $wpdb->prefix . 'aiv_agent_log' ),
	);
	foreach ( $tables as $focuaivi_table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$focuaivi_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables on uninstall.
	}

	$options = array(
		'focuaivi_settings',
		'focuaivi_llms_languages',
		'focuaivi_db_version',
		'focuaivi_migrated_from_aiv',
		'focuaivi_installed_at',
		'focuaivi_sample_last',
		'focuaivi_selftest_last',
		'focuaivi_selftest_log',
		// Pre-release names, in case the migration never ran.
		'aiv_settings',
		'aiv_sample_last',
		'aiv_selftest_last',
		'aiv_selftest_log',
		'aiv_db_version',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	$transients = array(
		'focuaivi_llms_txt_cache',
		'focuaivi_llms_entries_cache',
		'focuaivi_llms_status',
		'focuaivi_robots_txt_preview',
	);
	foreach ( $transients as $transient ) {
		delete_transient( $transient );
	}
	// Per-user notices ("focuaivi_selftest_<user id>", "focuaivi_sample_notice_<user id>").
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removing the plugin's own transients on uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_focuaivi_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_focuaivi_' ) . '%'
		)
	);

	delete_metadata( 'user', 0, 'focuaivi_review_dismissed', '', true );
	delete_metadata( 'user', 0, 'focuaivi_review_later', '', true );

	foreach ( array( '_focuaivi_schema_mode', '_focuaivi_schema_json', '_focuaivi_schema_type', '_focuaivi_schema_check', '_focuaivi_faq_on', '_focuaivi_faq_items', '_focuaivi_language', '_aiv_schema_mode', '_aiv_schema_json' ) as $meta_key ) {
		delete_post_meta_by_key( $meta_key );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $focuaivi_blog_id ) {
		switch_to_blog( $focuaivi_blog_id );
		focuaivi_uninstall_site();
		restore_current_blog();
	}
} else {
	focuaivi_uninstall_site();
}
