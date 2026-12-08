<?php
/**
 * Ruxo SEO Uninstall
 *
 * Fired when the plugin is uninstalled.
 *
 * @package RuxoSEO
 * @since 16.2.0
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Uninstall blog specific settings and tables
 */
function ruxoseo_uninstall_blog() {
    global $wpdb;

    // 1. Drop Custom Tables
    $tables = [
        $wpdb->prefix . 'ruxoseo_logs',
        $wpdb->prefix . 'ruxoseo_ranks',
        $wpdb->prefix . 'ruxoseo_redirects',
    ];

    foreach ( $tables as $table ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time table drop on uninstall.
        $wpdb->query( $wpdb->prepare( "DROP TABLE IF EXISTS %i", $table ) );
    }

    // 2. Delete Options
    // Fetch all options that start with ruxoseo_
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $options = $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE 'ruxoseo_%'" );
    foreach ( $options as $option ) {
        delete_option( $option );
    }

    // Delete Transients
    // Transients are also stored in the options table with _transient_ and _transient_timeout_ prefixes
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $transients = $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE '_transient_ruxoseo_%' OR option_name LIKE '_transient_timeout_ruxoseo_%'" );
    foreach ( $transients as $transient ) {
        delete_option( $transient );
    }

    // 3. Delete Post Metadata (starting with _ruxoseo_)
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query( "DELETE FROM $wpdb->postmeta WHERE meta_key LIKE '_ruxoseo_%'" );

    // 4. Delete Term Metadata (starting with _ruxoseo_)
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query( "DELETE FROM $wpdb->termmeta WHERE meta_key LIKE '_ruxoseo_%'" );

    // 5. Delete Custom Post Type Posts (ruxo_location)
    // First delete all post meta associated with ruxo_location posts
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query( "DELETE FROM $wpdb->postmeta WHERE post_id IN (SELECT ID FROM $wpdb->posts WHERE post_type = 'ruxo_location')" );
    // Delete posts
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query( "DELETE FROM $wpdb->posts WHERE post_type = 'ruxo_location'" );

    // 6. Delete scheduled weekly audit hook
    wp_clear_scheduled_hook( 'ruxoseo_weekly_pagespeed_audit' );

    // 7. Delete IndexNow key file from root ABSPATH if exists
    $indexnow_key = get_option( 'ruxoseo_indexnow_key' );
    if ( ! empty( $indexnow_key ) ) {
        $file_path = ABSPATH . $indexnow_key . '.txt';
        if ( file_exists( $file_path ) ) {
            wp_delete_file( $file_path );
        }
    }
}

// Check if Multisite is active
if ( is_multisite() ) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $ruxoseo_blog_ids = $wpdb->get_col( "SELECT blog_id FROM $wpdb->blogs" );
    foreach ( $ruxoseo_blog_ids as $blog_id ) {
        switch_to_blog( $blog_id );
        ruxoseo_uninstall_blog();
        restore_current_blog();
    }
} else {
    ruxoseo_uninstall_blog();
}

// Flush rewrite rules to clean up sitemaps
flush_rewrite_rules();
