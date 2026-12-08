<?php
/**
 * Uninstall cleanup for Merchant Transaction Portal
 * Version: 1.1.2
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Delete options and transients for a specific site.
 *
 * @param int $blog_id The ID of the blog.
 */
function merchant_transaction_portal_delete_site_data( $blog_id ) {
    global $wpdb;

    if ( is_multisite() ) {
        switch_to_blog( $blog_id );
    }

    /**
     * 1. Delete Main Settings
     * These are the options registered via register_setting()
     */
    delete_option( 'mtp_api_settings' );
    
    // Legacy cleanup (for users upgrading from older versions)
    delete_option( 'mtp_settings' ); 
    delete_option( 'wp_stripe_settings' );
    delete_option( 'mtp_transient_index' );
    delete_option( 'wpstripe_transient_index' );

    /**
     * 2. Delete Transients from the Options Table
     * Your plugin uses 'mtp_cache_' + md5 as the transient key.
     * WordPress stores these as _transient_mtp_cache_... 
     * and _transient_timeout_mtp_cache_...
     */
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_mtp_cache_%'" );
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_mtp_cache_%'" );

    if ( is_multisite() ) {
        restore_current_blog();
    }
}

/**
 * Execution Logic
 * Handles both single site and multisite environments.
 */
if ( is_multisite() ) {
    $site_ids = get_sites( [ 'fields' => 'ids', 'number' => 0 ] );
    
    if ( ! empty( $site_ids ) ) {
        foreach ( $site_ids as $site_id ) {
            merchant_transaction_portal_delete_site_data( (int) $site_id );
        }
    }
} else {
    merchant_transaction_portal_delete_site_data( get_current_blog_id() );
}