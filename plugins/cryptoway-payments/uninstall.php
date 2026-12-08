<?php
/**
 * Cleanup on plugin deletion. The gateway settings hold the API keys and are removed;
 * order meta is payment history and stays.
 *
 * @package CryptowayPayment
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_cryptoway_settings' );
delete_transient( 'cryptoway_clock_skew' );
delete_transient( 'cryptoway_bad_webhook_logged' );
delete_option( 'cryptoway_last_feedback' );
delete_option( 'cryptoway_callback_key_attempt' );

delete_option( 'cryptoway_stats_cache_version' );

// Statistics key list written by earlier versions.
delete_option( 'cryptoway_stats_cache_keys' );

$cryptoway_timestamp = wp_next_scheduled( 'cryptoway_sync_pending_orders' );
while ( $cryptoway_timestamp ) {
    wp_unschedule_event( $cryptoway_timestamp, 'cryptoway_sync_pending_orders' );
    $cryptoway_timestamp = wp_next_scheduled( 'cryptoway_sync_pending_orders' );
}

// Deadline checks carry an order id; only wp_unschedule_hook() removes events regardless of arguments.
wp_unschedule_hook( 'cryptoway_check_order_deadline' );

global $wpdb;

// Webhook locks left by a crash, and the statistics cache.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    "DELETE FROM {$wpdb->options}
      WHERE option_name LIKE 'cryptoway\\_lock\\_%'
         OR option_name LIKE '\\_transient\\_cryptoway\\_stats\\_%'
         OR option_name LIKE '\\_transient\\_timeout\\_cryptoway\\_stats\\_%'"
);
