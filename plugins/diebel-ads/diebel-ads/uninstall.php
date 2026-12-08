<?php
/**
 * Removes everything Diebel Ads stored when the plugin is deleted.
 *
 * @package DiebelAds
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'diebel_ads_options' );
delete_transient( 'diebel_ads_connect_state' );
delete_transient( 'diebel_ads_site_status' );
