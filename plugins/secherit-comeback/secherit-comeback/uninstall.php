<?php
/**
 * Removes Comeback's own data when the plugin is deleted.
 * Orders and coupons in WooCommerce are not touched.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
global $wpdb;
$comeback_table = $wpdb->prefix . 'comeback_customers';
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $comeback_table ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
foreach ( array( 'comeback_settings', 'comeback_index_state', 'comeback_db_version', 'comeback_welcome_done' ) as $comeback_option ) { delete_option( $comeback_option ); }
delete_transient( 'comeback_summary' );
wp_clear_scheduled_hook( 'comeback_daily' );
wp_unschedule_hook( 'comeback_rebuild_batch' );
