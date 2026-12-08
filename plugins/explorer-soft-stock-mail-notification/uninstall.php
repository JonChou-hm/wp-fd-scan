<?php
/**
 * Uninstall cleanup for Explorer Soft - Stock Mail Notification.
 *
 * @package ExplorerSoftStockMailNotification
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'explorer_soft_stock_mail_notification_options' );
delete_option( 'essmn_db_version' );

global $wpdb;

$essmn_table_name = esc_sql( $wpdb->prefix . 'essmn_stock_notifications' );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Removes the plugin's custom local notification table on uninstall; table name is escaped above.
$wpdb->query( "DROP TABLE IF EXISTS {$essmn_table_name}" );
