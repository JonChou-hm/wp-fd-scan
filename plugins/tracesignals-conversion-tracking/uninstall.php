<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package           TraceSignals
 */

// If uninstall not called from CMS, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Cleanup plugin data.
 */
if ( is_multisite() ) {
	$tracesig_sites = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $tracesig_sites as $tracesig_blog_id ) {
		switch_to_blog( $tracesig_blog_id );
		delete_option( 'tracesig_pixel_data' );
		restore_current_blog();
	}
} else {
	delete_option( 'tracesig_pixel_data' );
}

// Clear any cached data.
wp_cache_flush();
