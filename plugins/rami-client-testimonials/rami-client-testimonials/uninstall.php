<?php
/**
 * Uninstall handler for Rami Client Testimonials.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'rct_carousel_settings' );
delete_option( 'rct_identifier_migration_complete' );
delete_option( 'ct' . '_carousel_settings' );