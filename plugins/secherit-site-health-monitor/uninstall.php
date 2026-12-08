<?php
/**
 * Data is kept on removal by default so a reinstall or the Premium add-on keeps its history.
 * It is deleted only when an administrator turned on "Delete data when the plugin is deleted"
 * in Settings, and only when the Premium add-on is not installed.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
if ( '1' !== get_option( 'sitepilot_delete_data_on_uninstall' ) ) { return; }
if ( file_exists( WP_PLUGIN_DIR . '/secherit-sitepilot-pro/secherit-sitepilot-pro.php' ) ) { return; }

global $wpdb;
foreach ( array( 'sitepilot_checks', 'sitepilot_events' ) as $sitepilot_table ) {
    $wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . $sitepilot_table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Own tables, fixed names.
}
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Remove only this plugin's options.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'sitepilot_' ) . '%' ) );
foreach ( array( 'sitepilot_review_state', 'sitepilot_upsell_dismissed', 'sitepilot_trial_bar_until', 'sitepilot_trial_notice_done' ) as $sitepilot_meta ) {
    delete_metadata( 'user', 0, $sitepilot_meta, '', true );
}
foreach ( array( 'sitepilot_scan_event', 'sitepilot_weekly_event', 'sitepilot_license_event', 'sitepilot_visual_event', 'sitepilot_advanced_event', 'sitepilot_after_update_event', 'sitepilot_backup_verify', 'sitepilot_first_scan_event' ) as $sitepilot_hook ) {
    wp_unschedule_hook( $sitepilot_hook );
}
