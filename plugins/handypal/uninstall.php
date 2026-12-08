<?php
/**
 * HandyPal Accessibility Uninstall
 *
 * Fired when the plugin is uninstalled (deleted from WordPress).
 * Removes all plugin data from the database.
 *
 * @package HandyPal_Accessibility
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete plugin options
delete_option('handypal_settings');
delete_option('handypal_conflicts');
delete_option('handypal_fallback_cache');

// Delete transients
delete_transient('handypal_validation_cache');
delete_transient('handypal_widget_config');
delete_transient('handypal_rate_limit');

// Clear any scheduled cron events
wp_clear_scheduled_hook('handypal_cleanup_cache');

// For multisite installations, clean up each site
if (is_multisite()) {
    global $wpdb;

    // Get all blog IDs
    $handypal_blog_ids = $wpdb->get_col("SELECT blog_id FROM $wpdb->blogs"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

    foreach ($handypal_blog_ids as $blog_id) {
        switch_to_blog($blog_id);

        // Delete options for this site
        delete_option('handypal_settings');
        delete_option('handypal_conflicts');
        delete_option('handypal_fallback_cache');

        // Delete transients
        delete_transient('handypal_validation_cache');
        delete_transient('handypal_widget_config');
        delete_transient('handypal_rate_limit');

        // Clear cron
        wp_clear_scheduled_hook('handypal_cleanup_cache');

        restore_current_blog();
    }
}
