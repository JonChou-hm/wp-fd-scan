<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-connection.php';

if ( ! defined( 'CHECKOUT_SHOP_API_URL' ) ) {
	define( 'CHECKOUT_SHOP_API_URL', Checkout_Shop_Connection::PRODUCTION_API_URL );
}

Checkout_Shop_Connection::disconnect( 'uninstall' );

delete_option( 'checkout_shop_activated' );

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removes the daily click counters by prefix when the plugin is deleted.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( 'checkout_shop_clicks_written_' ) . '%'
	)
);

delete_metadata( 'user', 0, 'checkout_shop_connect_state', '', true );
