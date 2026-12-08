<?php
/**
 * Leave nothing behind.
 *
 * @package MeetAdmiralConversionTrackingForGoogleAds
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'admiral_tag' );
delete_option( 'admiral_ctga_business' );
