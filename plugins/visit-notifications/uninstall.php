<?php
/**
 * Remove everything Visit Notifications stored when the plugin is deleted.
 *
 * @package VisitNotifications
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Settings, the stored version and the site-wide IP grace period.
$visitnotifications_options = [
	'visitnotifications_version',
	'visitnotifications_enable_notifications',
	'visitnotifications_enable_logged_in_users',
	'visitnotifications_disable_crawlers',
	'visitnotifications_lookup_location',
	'visitnotifications_ip_grace_period',
	'visitnotifications_ip_grace_period_context',
	'visitnotifications_ip_grace_period_duration',
	'visitnotifications_ip_grace_period_data',
];

foreach ( $visitnotifications_options as $visitnotifications_option ) {
	delete_option( $visitnotifications_option );
}

// Visits waiting for a summary, per-page grace periods and the per-page settings, with the "_vn_..." reference keys
// that Advanced Custom Fields kept beside them up to version 3.1.
$visitnotifications_meta_keys = [
	'visitnotifications_visitors',
	'visitnotifications_ip_grace_period_data',
	'vn_enable_notifications',
	'_vn_enable_notifications',
	'vn_schedule',
	'_vn_schedule',
	'vn_logged_in',
	'_vn_logged_in',
];

foreach ( $visitnotifications_meta_keys as $visitnotifications_meta_key ) {
	delete_metadata( 'post', 0, $visitnotifications_meta_key, '', true );
	delete_metadata( 'term', 0, $visitnotifications_meta_key, '', true );
}

wp_unschedule_hook( 'visitnotifications_send_emails' );
