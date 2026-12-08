<?php
/**
 * Quick Chat Checkout - Uninstall Script
 * * This file is executed when the plugin is deleted via the WordPress Admin.
 * It removes all plugin settings and flushes the cache to ensure a clean state.
 *
 * @package           QuickChatCheckout
 * @author            Amjed Bellili
 * @copyright         2026 WPForgePlugins
 * @version           1.0.0
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Cleanup function to remove plugin options.
 */
function wpfcc_uninstall_cleanup() {
    $options = array(
        'wpfcc_whatsapp_number',
        'wpfcc_button_text',
    );

    foreach ( $options as $option ) {
        delete_option( $option );
    }
}

// Check if it's a multisite environment
if ( is_multisite() ) {
    global $wpdb;

    // Retrieve all blog IDs
    $blog_ids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" );

    if ( $blog_ids ) {
        foreach ( $blog_ids as $blog_id ) {
            switch_to_blog( $blog_id );
            wpfcc_uninstall_cleanup();
            restore_current_blog(); // Better than manual switch back
        }
    }
} else {
    // Single site cleanup
    wpfcc_uninstall_cleanup();
}

// Final cache flush to prevent stale option data
wp_cache_flush();