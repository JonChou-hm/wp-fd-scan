<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Load WP_Filesystem
global $wp_filesystem;
require_once ABSPATH . 'wp-admin/includes/file.php';
WP_Filesystem();

$cache_dir = plugin_dir_path(__FILE__) . 'cache/';

if ($wp_filesystem->is_dir($cache_dir)) {
    $wp_filesystem->delete($cache_dir, true);
}

// Remove plugin option
delete_option('ipl_cache_enabled');
?>
