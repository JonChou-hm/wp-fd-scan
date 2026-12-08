<?php
/**
 * Removes everything the plugin stored when it is deleted from the Plugins screen.
 *
 * @package InterReceptionLiveAvatar
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'irla_settings' );
delete_transient( 'irla_connect' );

// Per-user flash messages are stored as irla_flash_{user id} transients (they expire after two minutes anyway).
global $wpdb;
$irla_like_value   = $wpdb->esc_like( '_transient_irla_flash_' ) . '%';
$irla_like_timeout = $wpdb->esc_like( '_transient_timeout_irla_flash_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $irla_like_value, $irla_like_timeout ) );
