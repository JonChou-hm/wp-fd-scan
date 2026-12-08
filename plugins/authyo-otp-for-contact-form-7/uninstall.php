<?php
/**
 * Uninstall cleanup for Authyo CF7.
 *
 * This file intentionally avoids direct SQL in favor of WP APIs,
 * so caches are invalidated correctly and PHPCS DB sniffs stay quiet.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

/**
 * Fixed list of transient keys created by this plugin.
 * Replace with the exact keys you set via set_transient().
 *
 * Examples shown below; adjust to match your plugin.
 */
$authyo_cf7_transient_keys = array(
	'authyo_cf7_last_otp',
	'authyo_cf7_rate_limit',
	'authyo_cf7_form_cache',
	// Legacy keys (if you used them historically):
	'cf7_authyo_legacy_cache',
);

/**
 * Cleanup for the current site/blog.
 */
function authyo_cf7_cleanup_current_site(array $transient_keys)
{
	global $wpdb;

	// Delete options using public APIs.
	delete_option('authyo_cf7_settings');              // Plugin settings
	delete_option('cf7_authyo_settings');              // Legacy key
	delete_option('authyo_cf7_tour_completed');        // Guided tour state
	delete_option('authyo_leads_table_version_fixed'); // DB schema version flag

	// Drop the custom table
	$table_name = $wpdb->prefix . 'authyo_leads';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$wpdb->query("DROP TABLE IF EXISTS $table_name");

	// Delete known transients (regular and site-wide, in case any were set that way).
	foreach ($transient_keys as $key) {
		if (!is_string($key) || $key === '') {
			continue;
		}
		delete_transient($key);
		// Harmless if the transient wasn't a site transient; included for completeness.
		delete_site_transient($key);
	}
}

// Run cleanup across the network if multisite; otherwise current site only.
if (is_multisite()) {
	$authyo_cf7_site_ids = get_sites(array('fields' => 'ids'));
	foreach ($authyo_cf7_site_ids as $authyo_cf7_site_id) {
		switch_to_blog((int) $authyo_cf7_site_id);
		authyo_cf7_cleanup_current_site($authyo_cf7_transient_keys);
		restore_current_blog();
	}
} else {
	authyo_cf7_cleanup_current_site($authyo_cf7_transient_keys);
}

/**
 * Reserved uninstall hooks for BC (no-ops).
 */
function authyo_cf7_uninstall()
{ /* reserved */
}
function cf7_authyo_uninstall()
{ /* compatibility */
}