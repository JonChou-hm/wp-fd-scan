<?php
/**
 * Remove everything CDNShark CDN stored. Runs when the plugin is deleted from
 * the Plugins screen (not on deactivation).
 *
 * @package CDNShark_CDN
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$cdnshark_cdn_options = array( 'cdnshark_cdn_settings', 'cdnshark_cdn_connection', 'cdnshark_cdn_log', 'cdnshark_cdn_edge_ips' );

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $cdnshark_cdn_site_id ) {
		switch_to_blog( $cdnshark_cdn_site_id );
		array_map( 'delete_option', $cdnshark_cdn_options );
		wp_clear_scheduled_hook( 'cdnshark_cdn_refresh_ips' );
		restore_current_blog();
	}
} else {
	array_map( 'delete_option', $cdnshark_cdn_options );
	wp_clear_scheduled_hook( 'cdnshark_cdn_refresh_ips' );
}
