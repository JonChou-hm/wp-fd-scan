<?php
/**
 * Uninstall Love me: remove settings, like counters, hide flags and visitor lists.
 *
 * @package Love_me
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove all plugin data for the current site.
 */
function love_me_uninstall_site() {
	global $wpdb;

	delete_option( 'love_me_options' );

	// Per-post visitor lists (1.2+), not autoloaded so the cache needs no flush.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'love\_me\_ips\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	delete_post_meta_by_key( 'love_me_like' );
	delete_post_meta_by_key( 'love_me_hide' );
	delete_post_meta_by_key( 'love_me_ips' );
}

if ( is_multisite() ) {
	$love_me_site_ids = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $love_me_site_ids as $love_me_site_id ) {
		switch_to_blog( $love_me_site_id );
		love_me_uninstall_site();
		restore_current_blog();
	}
} else {
	love_me_uninstall_site();
}
