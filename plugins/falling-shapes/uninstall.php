<?php
// Runs when the plugin is deleted from the Plugins screen

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Falling Shapes and Falling Shapes Pro share these settings, so keep them while the other is still installed.
// This folder identifies us rather than WP_UNINSTALL_PLUGIN, which keeps the first plugin's name when both are deleted together
foreach (get_plugins() as $plugin_file => $plugin_data) {
    if (dirname($plugin_file) !== basename(__DIR__) && strpos($plugin_data['Name'], 'Falling Shapes') === 0 && file_exists(WP_PLUGIN_DIR . '/' . $plugin_file)) {
        return;
    }
}

delete_option('falling_shapes_settings');

// Left over from 1.x
delete_option('falling_shapes_images');
delete_option('falling_shapes_count');
delete_option('falling_shapes_speed');
delete_option('falling_shapes_direction');
