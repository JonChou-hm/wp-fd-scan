<?php
/**
 * MC-EMS uninstall cleanup
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

// Plugin options
delete_option( 'mcemexce_settings' );
delete_option( 'mcemexce_db_version' );
delete_option( 'mcemexce_quiz_stats_cache_created' );
delete_option( 'mcems_settings' );
delete_option( 'mcems_db_version' );
delete_option( 'mcems_quiz_stats_cache_created' );

// Remove the daily reminder event.
wp_clear_scheduled_hook( 'mcemexce_cal_slot_midnight_check' );

// Custom tables – names are built internally; no user input is involved.
$mcemexce_tables = [
    $wpdb->prefix . 'mcemexce_quiz_stats',
    $wpdb->prefix . 'mcemexce_quiz_stats_cache',
    $wpdb->prefix . 'mcems_quiz_stats',
    $wpdb->prefix . 'mcems_quiz_stats_cache',
];

foreach ( $mcemexce_tables as $mcemexce_table ) {
    if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $mcemexce_table ) ) {
        continue;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "DROP TABLE IF EXISTS `{$mcemexce_table}`" );
}

// NOTE: We intentionally do NOT delete CPT posts (mcemexce_session) automatically,
// because they may be business records. If you need a full wipe, do it manually.
