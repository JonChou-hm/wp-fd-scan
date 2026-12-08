<?php
/**
 * Plugin Deactivation Handler
 * 
 * This file handles cleanup tasks when the WideAccess plugin is deactivated.
 * 
 * Tasks performed on deactivation:
 * - Clear scheduled cron jobs
 * - Clean up transients
 * - Any other cleanup tasks
 */

if (!defined('ABSPATH')) exit;

/**
 * Deactivation callback function
 * Called when the plugin is deactivated
 */
function wideaccess_plugin_deactivation() {
    // Clear scheduled license verification cron jobs
    wp_clear_scheduled_hook('wideaccess_daily_license_check');
    wp_clear_scheduled_hook('wideaccess_recurring_license_check');
    wp_clear_scheduled_hook('wideaccess`1_minute_license_check');
    
    // Clear license-related transients
    delete_transient('wideaccess_license_valid');
    delete_transient('wideaccess_license_data');
    
    // Note: We do NOT delete plugin settings or license data from the database
    // This allows users to reactivate the plugin without losing their configuration
}

