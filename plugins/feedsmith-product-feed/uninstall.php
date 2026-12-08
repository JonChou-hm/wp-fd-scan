<?php
/**
 * Remove everything the plugin stored.
 *
 * @package Feedsmith_Product_Feed
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
defined( 'ABSPATH' ) || exit;

/**
 * Delete the key hash and throttle transients for the current site.
 */
function feedsmith_uninstall_site() {
	global $wpdb;
	delete_option( 'feedsmith_key_hash' );
	delete_option( 'feedsmith_settings' );
	// Throttle transients are keyed per address, so they are removed by prefix. Static query, no input.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_feedsmith\_fail\_%' OR option_name LIKE '\_transient\_timeout\_feedsmith\_fail\_%'" );
}

if ( is_multisite() ) {
	$feedsmith_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $feedsmith_site_ids as $feedsmith_site_id ) {
		switch_to_blog( $feedsmith_site_id );
		feedsmith_uninstall_site();
		restore_current_blog();
	}
} else {
	feedsmith_uninstall_site();
}
