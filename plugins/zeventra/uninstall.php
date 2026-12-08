<?php
/**
 * Zeventra uninstall routine.
 *
 * Removes plugin settings and temporary data only.
 * User-created events, bookings, and other content are retained.
 *
 * @package Zeventra
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Run uninstall cleanup.
 *
 * @return void
 */
/**
 * Remove Zeventra event-management capabilities from WordPress roles.
 * Core WordPress caps such as `read` are never stripped.
 *
 * @return void
 */
function zozo_event_strip_plugin_capabilities() {
	$caps = array(
		'edit_event',
		'edit_events',
		'edit_others_events',
		'edit_published_events',
		'publish_events',
		'manage_bookings',
		'delete_event',
		'delete_events',
		'delete_others_events',
		'delete_published_events',
		'read_private_events',
		'spectate_events',
		'publish_locations',
		'delete_others_locations',
		'edit_others_locations',
		'delete_locations',
		'edit_locations',
		'spectate_locations',
		'publish_organizers',
		'delete_others_organizers',
		'edit_others_organizers',
		'delete_organizers',
		'edit_organizers',
		'spectate_organizers',
		'publish_categories',
		'publish_tags',
		'publish_labels',
		'spectate_categories',
		'spectate_tags',
		'spectate_labels',
		'delete_event_categories',
		'delete_event_tags',
		'delete_event_labels',
		'edit_event_categories',
		'edit_event_tags',
		'edit_event_labels',
		'assign_event_categories',
		'assign_event_tags',
		'assign_event_labels',
		'manage_event_shortcodes_setting',
		'manage_event_settings',
		'manage_event_templates',
		'manage_event_organizers',
		'assign_organizers',
		'manage_event_locations',
		'assign_event_locations',
		'manage_event_shortcodes',
		'manage_event_speakers',
		'assign_speakers',
		'edit_speakers',
		'delete_speakers',
		'edit_event_template',
		'read_event_template',
		'delete_event_template',
		'edit_event_templates',
		'edit_others_event_templates',
		'publish_event_templates',
		'read_private_event_templates',
		'delete_event_templates',
		'delete_private_event_templates',
		'delete_published_event_templates',
		'delete_others_event_templates',
		'edit_private_event_templates',
		'edit_published_event_templates',
	);

	$roles = array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' );

	foreach ( $roles as $role_name ) {
		$role = get_role( $role_name );
		if ( ! $role ) {
			continue;
		}
		foreach ( $caps as $cap ) {
			$role->remove_cap( $cap );
		}
	}
}

/**
 * Run uninstall cleanup.
 *
 * @return void
 */
function zozo_event_run_uninstall_cleanup() {
	zozo_event_strip_plugin_capabilities();

	delete_option( 'zozo_eventcalendar' );
	delete_option( 'zozo_event_options' );
	delete_option( 'zozo_eb_run_default_terms' );
	delete_option( 'zozo_booking_cleanup_log' );
	delete_option( 'zeventra_admin_only_caps_migrated' );

	// Clear plugin cron hooks (also cleared on deactivate; uninstall must not leave orphans).
	wp_clear_scheduled_hook( 'zozo_eb_daily_occurrence_sync' );
	wp_clear_scheduled_hook( 'zozo_booking_cleanup_event' ); // Legacy auto-cleanup hook (feature removed).

	$zozo_event_db = $GLOBALS['wpdb'];

	// Legacy Guest Login table (feature removed); drop only on uninstall.
	wp_cache_delete( 'zozo_eb_guest_users_table_exists', 'zozo-event-builder' );
	wp_cache_delete( 'zozo_eb_guest_users_export', 'zozo-event-builder' );

	$zozo_event_drop = 'DROP TABLE IF EXISTS';
	$zozo_event_db->query( $zozo_event_drop . " {$zozo_event_db->prefix}zozo_guest_users" );
}

zozo_event_run_uninstall_cleanup();
