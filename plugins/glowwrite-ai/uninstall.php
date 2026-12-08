<?php
/**
 * Uninstall routine for GlowWrite AI
 *
 * @package GlowWrite_AI
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Check if user wants to remove data
$glowwrite_ai_settings = get_option( 'glowwrite_ai_settings' );
$glowwrite_ai_remove_data = isset( $glowwrite_ai_settings['remove_data_on_uninstall'] ) && $glowwrite_ai_settings['remove_data_on_uninstall'] === '1';

if ( $glowwrite_ai_remove_data ) {
    delete_option( 'glowwrite_ai_settings' );
    delete_option( 'glowwrite_ai_usage' );

    // Clean up any post meta related to this plugin
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM $wpdb->postmeta WHERE meta_key LIKE %s",
            '_glowwrite_%'
        )
    );
}
