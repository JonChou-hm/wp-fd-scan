<?php
/**
 * Removes the plugin settings when the plugin is deleted from the Plugins screen.
 *
 * @package TickerPro
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $tickerpro_site_id ) {
		delete_blog_option( $tickerpro_site_id, 'tickerpro_settings' );
	}
} else {
	delete_option( 'tickerpro_settings' );
}

// Dismissed setup reminders; users are shared by all sites of a network.
delete_metadata( 'user', 0, 'tickerpro_notice_dismissed', '', true );
