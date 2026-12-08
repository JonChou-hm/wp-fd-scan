<?php
/**
 * Cloak uninstall: removes everything Cloak stored (settings, key fingerprint, state, activity log,
 * old-header sightings and any refreshed Cloudflare list), on every site of a multisite network too.
 * Anything you added to wp-config.php is yours to remove.
 *
 * @package Clearcomet_Cloak_For_MCP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$blindpig_options = array( 'blindpig_settings', 'blindpig_key', 'blindpig_state', 'blindpig_log', 'blindpig_legacy', 'blindpig_ranges' );
$blindpig_sites   = ( function_exists( 'is_multisite' ) && is_multisite() ) ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( 0 );

foreach ( $blindpig_sites as $blindpig_site_id ) {
	if ( $blindpig_site_id ) {
		switch_to_blog( (int) $blindpig_site_id );
	}
	foreach ( $blindpig_options as $blindpig_option ) {
		delete_option( $blindpig_option );
	}
	if ( $blindpig_site_id ) {
		restore_current_blog();
	}
}
