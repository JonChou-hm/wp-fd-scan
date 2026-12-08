<?php
/**
 * Uninstall cleanup.
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

$authlatch_tables = [
    $wpdb->prefix . 'magic_login_tokens',
    $wpdb->prefix . 'magic_login_passkeys',
    $wpdb->prefix . 'magic_login_audit_logs',
];

foreach ($authlatch_tables as $authlatch_table) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Expected uninstall cleanup.
    $wpdb->query('DROP TABLE IF EXISTS ' . esc_sql($authlatch_table));
}

delete_option('magic_login_options');
delete_metadata('user', 0, '_magic_login_session_restrictions', '', true);
delete_metadata('user', 0, '_magic_login_passkey_user_handle', '', true);

$role = get_role('administrator');
if ($role) {
    $role->remove_cap('manage_magic_login');
}
