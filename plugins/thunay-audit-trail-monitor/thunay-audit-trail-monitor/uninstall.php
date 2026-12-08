<?php
/**
 * Uninstall handler for Thunay Audit Trail Monitor.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}thunay_audit_trail_logs" );

delete_option( 'thunay_audit_trail_db_version' );
delete_option( 'thunay_audit_trail_retention_days' );
delete_option( 'thunay_audit_trail_registered_post_types' );
delete_option( 'thunay_audit_trail_registered_taxonomies' );

wp_clear_scheduled_hook( 'thunay_audit_trail_retention' );

$thunay_audit_trail_administrator = get_role( 'administrator' );

if ( $thunay_audit_trail_administrator instanceof WP_Role ) {
	$thunay_audit_trail_administrator->remove_cap( 'view_thunay_audit_trail_logs' );
	$thunay_audit_trail_administrator->remove_cap( 'manage_thunay_audit_trail_settings' );
}
