<?php

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$ariwevin_settings = (array) get_option('ariwevin_settings', []);
if (empty($ariwevin_settings['delete_data_on_uninstall'])) {
    return;
}

global $wpdb;
$ariwevin_tables = [
    $wpdb->prefix . 'ariwevin_responses',
    $wpdb->prefix . 'ariwevin_guests',
    $wpdb->prefix . 'ariwevin_invites',
    $wpdb->prefix . 'ariwevin_events',
];

foreach ($ariwevin_tables as $ariwevin_table) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Optional uninstall cleanup for the plugin's own custom tables when the user explicitly enabled data removal.
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $ariwevin_table));
}

delete_option('ariwevin_settings');
delete_option('ariwevin_db_version');
wp_clear_scheduled_hook('ariwevin_cleanup_pdf_cache');

$ariwevin_users = get_users([
    'role'   => 'ariwevin_event_manager',
    'fields' => ['ID'],
]);
foreach ($ariwevin_users as $ariwevin_user) {
    delete_user_meta((int) $ariwevin_user->ID, 'ariwevin_assigned_event_ids');
}
