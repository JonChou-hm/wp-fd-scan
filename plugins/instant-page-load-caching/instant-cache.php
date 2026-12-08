<?php
/**
 * Plugin Name: Instant Page Load & Caching
 * Description: A lightweight caching plugin for instant page loading and performance optimization.
 * Version: 1.0
 * Author: Sachinraj C P
 * Contributors: sachinrajcp123
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

// Define cache directory in uploads folder
function ipl_cache_get_cache_dir() {
    $upload_dir = wp_upload_dir();
    return trailingslashit($upload_dir['basedir']) . 'ipl-cache/';
}

// Ensure cache directory exists
function ipl_cache_create_cache_dir() {
    $cache_dir = ipl_cache_get_cache_dir();
    if (!file_exists($cache_dir)) {
        wp_mkdir_p($cache_dir);
    }
}
register_activation_hook(__FILE__, 'ipl_cache_create_cache_dir');

// Include necessary files
if (file_exists(plugin_dir_path(__FILE__) . 'includes/class-ipl-cache.php')) {
    require_once plugin_dir_path(__FILE__) . 'includes/class-ipl-cache.php';
}

if (file_exists(plugin_dir_path(__FILE__) . 'includes/class-ipl-cache-settings.php')) {
    require_once plugin_dir_path(__FILE__) . 'includes/class-ipl-cache-settings.php';
}

// Initialize plugin
function ipl_cache_init() {
    if (class_exists('IPL_Cache') && class_exists('IPL_Cache_Settings')) {
        new IPL_Cache();
        new IPL_Cache_Settings();
    }
}
add_action('plugins_loaded', 'ipl_cache_init');

// Activation Hook
function ipl_cache_activate() {
    update_option('ipl_cache_enabled', '1');
    ipl_cache_create_cache_dir();
}
register_activation_hook(__FILE__, 'ipl_cache_activate');

// Deactivation Hook
function ipl_cache_deactivate() {
    delete_option('ipl_cache_enabled');
}
register_deactivation_hook(__FILE__, 'ipl_cache_deactivate');
