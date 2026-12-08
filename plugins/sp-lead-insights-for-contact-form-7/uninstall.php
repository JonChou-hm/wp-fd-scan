<?php
/**
 * Fired when the plugin is uninstalled (deleted via WP admin).
 *
 * Drops all custom plugin tables and deletes all plugin options.
 * Deactivation does NOT call this file — only deletion does.
 *
 * @package LeadInsightsCF7
 */

// Security: if this file is accessed directly (not via WP uninstall), exit immediately.
// WordPress sets this constant before calling uninstall.php.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	die;
}

global $wpdb;

// Drop custom tables. IF EXISTS prevents errors if tables were never created
// (e.g., plugin activated then immediately deleted before first load).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}li_cf7_events" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}li_cf7_blocked" );
// phpcs:enable

// Delete plugin options.
delete_option( 'li_cf7_db_version' );
delete_option( 'li_cf7_blocked_domains' );
delete_option( 'sp_lead_insights_activated_at' );
delete_option( 'sp_lead_insights_review_dismissed' );
delete_option( 'sp_lead_insights_survey_done' );
delete_option( 'sp_lead_insights_email_optins' );
delete_option( 'sp_lead_insights_optin_shown' );
