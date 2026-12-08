<?php
/**
 * Remove plugin options on uninstall (order meta such as invoice numbers is kept for bookkeeping).
 *
 * @package UpsellConnect_Invoice_Reminders
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'upcir\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
wp_clear_scheduled_hook( 'upcir_check_unpaid_orders' );
