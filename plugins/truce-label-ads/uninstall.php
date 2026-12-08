<?php
/**
 * Uninstall handler for Truce Label Ads.
 *
 * Removes the single options row this plugin creates. No custom database
 * tables are used, so there is nothing else to clean up.
 *
 * @package TruceLabelAds
 */

// Exit if accessed directly or not during an uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$tlads_option = 'tlads_settings';

if ( is_multisite() ) {
	$tlads_sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $tlads_sites as $tlads_site_id ) {
		switch_to_blog( (int) $tlads_site_id );
		delete_option( $tlads_option );
		restore_current_blog();
	}
} else {
	delete_option( $tlads_option );
}
