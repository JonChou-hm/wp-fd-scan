<?php
/**
 * Uninstall: remove options, transients, user meta and queued jobs.
 *
 * Order meta written by the plugin (_disputeguard_*) is left in place: it is part of each order's
 * dispute evidence record and is removed by WooCommerce's personal data eraser when requested.
 *
 * @package DisputeGuard\WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove plugin data for the current site.
 */
function disputeguard_wc_uninstall_site() {
	global $wpdb;

	$options = array(
		'disputeguard_api_token',
		'disputeguard_signing_secret',
		'disputeguard_source',
		'disputeguard_settings',
		'disputeguard_connected_at',
		'disputeguard_version',
		'disputeguard_log',
		'disputeguard_backfill',
		'disputeguard_install_source',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Event outbox batches and transients (connect state, status cache, dispute caches, notices).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'disputeguard_outbox_' ) . '%',
			$wpdb->esc_like( '_transient_disputeguard_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_disputeguard_' ) . '%'
		)
	);

	// Login history.
	delete_metadata( 'user', 0, '_disputeguard_login_history', '', true );

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'disputeguard' );
	}

	wp_cache_flush();
}

if ( is_multisite() ) {
	$disputeguard_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $disputeguard_site_ids as $disputeguard_site_id ) {
		switch_to_blog( (int) $disputeguard_site_id );
		disputeguard_wc_uninstall_site();
		restore_current_blog();
	}
} else {
	disputeguard_wc_uninstall_site();
}
