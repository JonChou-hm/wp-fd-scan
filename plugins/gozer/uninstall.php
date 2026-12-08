<?php
/**
 * Uninstall Gozer
 *
 * Removes all plugin data when the plugin is deleted.
 *
 * @package Gozer
 * @since   1.0.0
 */

// Exit if not called by WordPress.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Delete plugin options.
delete_option( 'gozer_settings' );
delete_option( 'gozer_bypass_tokens' );

// Clear scheduled events.
wp_clear_scheduled_hook( 'gozer_cleanup_tokens' );

// Clear any transients.
delete_transient( 'gozer_activation_notice' );

// Bot verification verdicts are cached in transients keyed by a hash of the
// crawler IP, so their names cannot be enumerated; remove them (and their
// timeouts) directly from the options table.
global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of dynamically named transients; no API exists to delete them by prefix.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_gozer_bot_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_gozer_bot_' ) . '%'
	)
);
