<?php
/**
 * Uninstall Faview - Virtual Reviews for WooCommerce.
 *
 * @package WooVR
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wvr_data' );
delete_option( 'villatheme_woo-virtual-reviews_dismiss_notices' );
delete_option( 'villatheme_woo-virtual-reviews_wp_reviewed' );
delete_option( 'villatheme_woo-virtual-reviews_start_use' );
