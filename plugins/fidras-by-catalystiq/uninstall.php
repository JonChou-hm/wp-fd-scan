<?php
/**
 * Fired when the plugin is uninstalled (deleted via WordPress admin).
 *
 * @package Fidras_By_CatalystIQ
 */

// Exit if not called by WordPress
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Notify Fidras server of disconnection before cleanup
$auth_token = get_option( 'fidras_by_ciq_auth_token', '' );

if ( $auth_token ) {
    wp_remote_post( 'https://fidras-wordpress-4on9.onrender.com/api/wc/disconnect', array(
        'timeout' => 10,
        'headers' => array(
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . $auth_token,
        ),
        'body' => wp_json_encode( array(
            'storeUrl' => get_site_url(),
        ) ),
    ) );
}

// Remove all plugin options
delete_option( 'fidras_by_ciq_auth_token' );
delete_option( 'fidras_by_ciq_webhook_secret' );
delete_option( 'fidras_by_ciq_connected_at' );
delete_option( 'fidras_by_ciq_active_carts' );

// Clear scheduled cron events
wp_clear_scheduled_hook( 'fidras_by_ciq_check_abandoned_carts' );

// Clean up transients (cart tracking data)
global $wpdb;
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        '_transient_fidras_by_ciq_cart_%',
        '_transient_timeout_fidras_by_ciq_cart_%'
    )
);
