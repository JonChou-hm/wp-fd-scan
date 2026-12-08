<?php
/**
 * Removes local Stewie plugin data.
 *
 * @package Stewie_AI_Chatbot
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'stewie_company_id' );
delete_option( 'stewie_connected_at' );

global $wpdb;

$stewie_transient_prefixes = array(
	'_transient_stewie_connect_state_',
	'_transient_timeout_stewie_connect_state_',
	'_transient_stewie_health_',
	'_transient_timeout_stewie_health_',
);

foreach ( $stewie_transient_prefixes as $stewie_transient_prefix ) {
	$stewie_like = $wpdb->esc_like( $stewie_transient_prefix ) . '%';

	// Uninstall must remove bounded plugin-owned transients across all administrator IDs.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM %i WHERE option_name LIKE %s',
			$wpdb->options,
			$stewie_like
		)
	);
}
