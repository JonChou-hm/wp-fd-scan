<?php
defined('ABSPATH') or die('No script kiddies please!');
/**
 * Runs when the plugin is DELETED from the Plugins screen - not on deactivation.
 *
 * Removes what this plugin created: both custom tables, every cronmon_ option, and every
 * cronmon_ transient where they are stored in the options table. There is no opt-in guard here
 * because none of it is a business record - it is a diagnostic log of what WP-Cron did, and a
 * site owner who deletes the plugin is asking for it to be gone.
 *
 * The one thing this cannot reach is the throttle transients on a site with a persistent object
 * cache, where transients never touch the options table and so cannot be found by name. They
 * carry a time() value each and expire on their own inside throttle_hours; tracking their keys
 * in a second option purely to delete them here would cost every alert an extra write.
 *
 * Deliberately does not boot the plugin. The table names are two string concatenations; loading
 * CRONMON_Main to obtain them would run the whole plugin inside an uninstall request.
 *
 * @package Cron_Monitor
 */

defined('WP_UNINSTALL_PLUGIN') or die('No script kiddies please!');

/**
 * Drops this plugin's tables and deletes its options for the current site.
 *
 * @since 1.0.0
 *
 * @return void
 */
function cronmon_uninstall_site()
{
	global $wpdb;

	// Table names are built from $wpdb->prefix, never from user input, and bound as identifiers.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- dropping this plugin's own tables on uninstall.
	$wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix.'cronmon_runs'));
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- dropping this plugin's own tables on uninstall.
	$wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix.'cronmon_hooks'));

	$aOptions = array(
		'cronmon_db_version',
		'cronmon_settings',
		'cronmon_recording_enabled',
		'cronmon_alert_queue',
		'cronmon_blocked',
		'cronmon_changelog',
		'cronmon_paused',
		'cronmon_schedules',
		// The per-request overdue-check throttle - an autoloaded option, not a transient, since
		// 1.5.2 (see CRONMON_Alerts::OVERDUE_THROTTLE_OPTION).
		'cronmon_overdue_next_check',
		// When the alert webhook may next be tried (see CRONMON_Alerts::WEBHOOK_RETRY_OPTION).
		'cronmon_webhook_next_attempt',
		// Written by pre-1.4.0 installs from the plugin template this was built on; nothing in
		// inc/ writes it any more. This cleanup line was added in 1.4.0 so an upgrade from one
		// of those early installs does not strand a row nobody will ever look for again.
		'cronmon_generel_settings_options',
	);

	foreach($aOptions as $sOption)
	{
		delete_option($sOption);
	}

	// Independent alert rows use unique option names, so remove them by the plugin prefix.
	$sAlertLike = $wpdb->esc_like('cronmon_alert_item_').'%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- these are this plugin's own queue rows.
	$wpdb->query($wpdb->prepare('DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $sAlertLike));

	// Every transient this plugin writes carries the cronmon_ prefix: one per alerted hook
	// (cronmon_alerted_*), one per user with a rejected event form (cronmon_event_form_*), the
	// spawn probe cache, the findings badge cache, and the overdue-check transient
	// (cronmon_overdue_seen), one per user with a failed request (cronmon_request_error_<user id>),
	// and the install retry throttle (cronmon_install_retry). Since 1.5.2 the other overdue-check throttle is the
	// cronmon_overdue_next_check option above, not a transient, but an install upgrading from
	// before that change may still have a stale cronmon_overdue_checked transient lying around;
	// this LIKE match still catches and removes it. There is no fixed list to iterate, so they
	// are matched. esc_like() escapes the prefix - its underscores would otherwise be LIKE
	// wildcards - and the % is appended after it deliberately. delete_transient() removes the
	// matching _transient_timeout_ row itself.
	$sLike = $wpdb->esc_like('_transient_cronmon_').'%';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- prepared below; there is no core API for deleting transients by prefix.
	$aNames = $wpdb->get_col($wpdb->prepare('SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $sLike));

	foreach((array) $aNames as $sName)
	{
		delete_transient(substr($sName, strlen('_transient_')));
	}

	wp_clear_scheduled_hook('cronmon_prune');
}

// On multisite WordPress runs this file once, not once per site, so every site's tables and
// options would otherwise survive on all but the one that happened to be current - and this
// plugin creates a table per site, so that leak is two tables per subsite, forever.
if(is_multisite())
{
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: core includes uninstall.php from inside uninstall_plugin(), so this is function-scoped and disappears when that call returns.
	$aSiteIDs = get_sites(array('fields' => 'ids', 'number' => 0));

	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: core includes uninstall.php from inside uninstall_plugin(), so this loop variable is function-scoped.
	foreach($aSiteIDs as $iSiteID)
	{
		switch_to_blog($iSiteID);
		cronmon_uninstall_site();
		restore_current_blog();
	}
}
else
{
	cronmon_uninstall_site();
}
