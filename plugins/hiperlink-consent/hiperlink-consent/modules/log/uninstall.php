<?php
/** Included by the plugin's uninstall.php, which already removes hiperlink_consent_log: the log table, the banner versions and the daily job. */
defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the module's own table, built from $wpdb->prefix, removed with the plugin.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}hiperlink_consent_log" );
delete_option( 'hiperlink_consent_log_versions' );
wp_clear_scheduled_hook( 'hiperlink_consent_log_purge' );
