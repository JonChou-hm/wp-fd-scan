<?php
/**
 * Uninstall Side CTA - Smart Side Tab Plugin
 *
 * @package SideCTA
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete plugin options
delete_option('side_tab_buttons_options');

// For multisite
delete_site_option('side_tab_buttons_options');

// Clear any cached data
wp_cache_flush();
