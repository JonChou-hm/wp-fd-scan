<?php
/**
 * Uninstall Boorsuc SEO.
 *
 * @package BoorsucSEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'boorsuc_seo_settings' );
delete_option( 'boorsuc_seo_license' );
delete_option( 'boorsuc_seo_last_audit' );
delete_option( 'boorsuc_seo_audit_snapshots' );
delete_option( 'boorsuc_seo_audit_events' );

wp_clear_scheduled_hook( 'boorsuc_seo_license_cron' );
wp_clear_scheduled_hook( 'boorsuc_seo_audit_scheduler' );
wp_clear_scheduled_hook( 'boorsuc_seo_history_prune' );

delete_option( 'boorsuc_seo_last_scheduled_audit' );
delete_option( 'boorsuc_seo_audit_job' );

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_boorsuc_seo_links_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_boorsuc_seo_links_' ) . '%'
	)
);
