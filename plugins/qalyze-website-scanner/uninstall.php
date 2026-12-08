<?php
/**
 * Fired when the plugin is uninstalled — removes all stored options and the
 * scheduled cron event.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'qalyze_api_key' );
delete_option( 'qalyze_is_premium' );
delete_option( 'qalyze_scan_id' );
delete_option( 'qalyze_last_scan_triggered' );
delete_option( 'qalyze_agency_branding' );
delete_option( 'qalyze_score_scan_id' );
delete_option( 'qalyze_last_score' );
delete_option( 'qalyze_prev_score' );
delete_option( 'qalyze_new_issue_count' );
delete_option( 'qalyze_known_severe_issues' );
delete_option( 'qalyze_issues_scan_id' );
delete_option( 'qalyze_email_digest_enabled' );
delete_option( 'qalyze_digest_sent_scan_id' );
delete_option( 'qalyze_country' );
delete_option( 'qalyze_language' );

$timestamp = wp_next_scheduled( 'qalyze_scanner_daily_check' );
if ( $timestamp ) {
	wp_unschedule_event( $timestamp, 'qalyze_scanner_daily_check' );
}
