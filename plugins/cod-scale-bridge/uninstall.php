<?php
/**
 * COD Scale Bridge - Uninstall
 *
 * Cleans up plugin data when the user deletes the plugin
 * from the WordPress admin (not on deactivation).
 */

// Prevent direct access
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Remove stored options
delete_option( 'baha_ecom_api_url' );
delete_option( 'baha_ecom_api_key' );
delete_option( 'baha_ecom_adapter_mcp_secret' );
delete_option( 'baha_ecom_embed_credential_id' );
delete_option( 'baha_ecom_embed_private_key' );
delete_option( 'baha_ecom_product_page_checkout_enabled' );
delete_option( 'baha_ecom_replace_woo_checkout_enabled' );
delete_transient( 'baha_checkout_schema' );
delete_option( 'baha_ecom_catalog_worker' );
delete_option( 'baha_ecom_catalog_activity' );
delete_option( 'baha_ecom_catalog_recovery_cursor' );
delete_option( 'baha_ecom_catalog_requires_reconciliation' );
delete_option( 'baha_ecom_native_order_worker' );
delete_option( 'baha_ecom_native_order_activity' );
delete_option( 'baha_ecom_native_order_recovery_cursor' );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
    foreach ( array( 'baha_ecom_catalog_scan', 'baha_ecom_catalog_product', 'baha_ecom_catalog_recovery', 'baha_ecom_catalog_dirty_recovery', 'baha_ecom_native_order_scan', 'baha_ecom_native_order_import', 'baha_ecom_native_order_recovery' ) as $hook ) {
        as_unschedule_all_actions( $hook, null, 'cod-scale-bridge' );
    }
}

global $wpdb;

if ( isset( $wpdb ) ) {
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( 'baha_ecom_native_order_dirty_' ) . '%',
            $wpdb->esc_like( 'baha_ecom_native_order_lock_' ) . '%'
        )
    );
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( 'baha_ecom_catalog_dirty_' ) . '%',
            $wpdb->esc_like( 'baha_ecom_catalog_lock_' ) . '%'
        )
    );
    $prefix         = '_transient_baha_checkout_schema';
    $timeout_prefix = '_transient_timeout_baha_checkout_schema';

    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( $prefix ) . '%',
            $wpdb->esc_like( $timeout_prefix ) . '%'
        )
    );
}
