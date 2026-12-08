<?php
/**
 * Uninstall handler for Amplest Autopilot.
 *
 * Removes all plugin data from the database when the plugin
 * is deleted through the WordPress admin.
 *
 * @package Amplest_Autopilot
 */

// Exit if not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove all plugin options.
 */
$amplest_options = array(
	'amplest_license_data',
	'amplest_ai_score',
	'amplest_org_name',
	'amplest_org_logo',
	'amplest_org_description',
	'amplest_org_founding_date',
	'amplest_org_address',
	'amplest_enable_jsonld',
	'amplest_enable_faq_detection',
	'amplest_enable_aeo_metabox',
	'amplest_enable_meta_output',
	'amplest_llms_include_cpt_archives',
	'amplest_llms_recent_limit',
	'amplest_llms_recent_exclude_cats',
	'amplest_schema_suppression',
	'amplest_page_overrides',
	'amplest_action_snapshots',
	'amplest_pending_reports',
	'amplest_pull_lock',
);

foreach ( $amplest_options as $amplest_option ) {
	delete_option( $amplest_option );
}

/**
 * Remove all post meta created by this plugin.
 */
global $wpdb;

$amplest_meta_keys = array(
	'_amplest_ai_summary',
	'_amplest_keywords',
	'_amplest_faq',
	'_amplest_meta_description',
	'_amplest_meta_title',
	'_amplest_custom_schema',
	'_amplest_snapshots',
);

foreach ( $amplest_meta_keys as $amplest_meta_key ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->delete(
		$wpdb->postmeta,
		array( 'meta_key' => $amplest_meta_key ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		array( '%s' )
	);
}

/**
 * Clear any scheduled cron events.
 */
wp_clear_scheduled_hook( 'amplest_daily_license_check' );
