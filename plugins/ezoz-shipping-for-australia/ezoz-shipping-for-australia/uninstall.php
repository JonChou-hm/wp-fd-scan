<?php
/**
 * Deleting the plugin removes its secret and the checkout prices it kept. The store's connection stays in EZOZ until the
 * merchant removes it there, and WooCommerce's REST key until they revoke it (WooCommerce → Settings → Advanced → REST
 * API).
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ezoz_secret' );
delete_option( 'ezoz_collect' );

global $wpdb;
// Transients made by the EZOZ shipping method: ezoz_rates_<md5 of the cart>. No API lists transients by prefix.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_ezoz_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_ezoz_' ) . '%'
	)
);
