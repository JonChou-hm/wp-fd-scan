<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package    TripPlan
 */

// If uninstall not called from WordPress, then exit.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete plugin options
delete_option('tripplan_options');

// For site options in Multisite
delete_site_option('tripplan_options');
