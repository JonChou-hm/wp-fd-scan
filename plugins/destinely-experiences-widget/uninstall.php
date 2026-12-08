<?php
/**
 * Uninstall Destinely Experiences Widget.
 *
 * @package DestinelyExperiencesWidget
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'destinely_widget_enabled' );
delete_option( 'destinely_hotel_id' );
delete_option( 'destinely_hotel_name' );

delete_site_option( 'destinely_widget_enabled' );
delete_site_option( 'destinely_hotel_id' );
delete_site_option( 'destinely_hotel_name' );
