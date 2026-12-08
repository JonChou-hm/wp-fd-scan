<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

function lemovecata_install(): bool {
    lemovecata_remove_logs_table();
    return true;
}

function lemovecata_uninstall(): bool {
    lemovecata_remove_logs_table();
    lemovecata_delete_options();
    return true;
}

/**
 * Remove legacy logs table and its version option.
 */
function lemovecata_remove_logs_table(): void {
    global $wpdb;

    $table_name = $wpdb->prefix . 'lemovecata_logs';

    // Dropping a legacy plugin table on upgrade/uninstall. Table name is fixed and prefixed.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared
    $wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($table_name) . '`');

    delete_option('lemovecata_db_version');
}

/**
 * Delete all plugin options.
 */
function lemovecata_delete_options(): void {
    delete_option('lemovecata_db_version');
    delete_option('lemovecata_logs_removed');
}
