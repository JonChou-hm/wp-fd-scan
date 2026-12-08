<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$formelya_settings = (array) get_option('formelya_settings', []);

if (($formelya_settings['delete_data_on_uninstall'] ?? 'no') !== 'yes') {
    return;
}

/*
 * Supprime les fichiers privés créés par Formelya.
 */
$formelya_upload = wp_upload_dir();

if (empty($formelya_upload['error'])) {
    $formelya_dir = trailingslashit($formelya_upload['basedir']) . 'formelya-private';

    if (is_dir($formelya_dir)) {
        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        if (WP_Filesystem(false, $formelya_dir, true)) {
            global $wp_filesystem;
            $wp_filesystem->delete($formelya_dir, true);
        }
    }
}

/*
 * Supprime les tables et réglages Formelya.
 */
global $wpdb;

$wpdb->query(
    'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'formelya_entries'
);

$wpdb->query(
    'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'formelya_forms'
);

delete_option('formelya_settings');
delete_option('formelya_db_version');
