<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Ensure this file is executed from WordPress
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Delete plugin options and data on uninstall
global $wpdb;

// Delete plugin options from the database
delete_option( 'sleek_ea_enabled_widgets' );
delete_option( 'sleek_ea_widgets_data' );

// Prepare the table names to be deleted
$tables_to_delete = [
    $wpdb->prefix . 'sleek_ea_widgets', 
    // Add other tables if necessary
];

foreach ( $tables_to_delete as $table ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    // Sanitize the table name
    $table = esc_sql( $table );

    // Use direct query to drop the table safely
    $query = "DROP TABLE IF EXISTS {$table}";
    $wpdb->query( $query );// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}

// Optionally, delete transients related to plugin
delete_transient( 'sleek_ea_widget_transient' );
