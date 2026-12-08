<?php
/**
 * Runs when the plugin is deleted from the plugins screen.
 *
 * @package Skeduvo_Booking
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'skeduvo_booking_settings' );
delete_option( 'skeduvo_booking_activation_redirect' );

// Connection status is cached per user, so clear every transient with our prefix.
// Transient keys embed user IDs and may belong to users who no longer exist, so
// they cannot be removed through the Transients API at uninstall time.
global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of prefixed transients for unknown user IDs.
$wpdb->query(
	"DELETE FROM {$wpdb->options}
	 WHERE option_name LIKE '\\_transient\\_skeduvo\\_conn\\_status\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_skeduvo\\_conn\\_status\\_%'"
);
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
