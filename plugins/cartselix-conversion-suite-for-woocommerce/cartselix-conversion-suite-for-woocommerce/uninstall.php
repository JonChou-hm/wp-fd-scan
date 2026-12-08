<?php
/**
 * Uninstall handler for Cartselix Conversion Suite for WooCommerce.
 *
 * @package Cartselix_Suite
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'cartselix_suite_settings' );
delete_option( 'cartselix_captured_leads' );
delete_transient( 'cartselix_recent_orders' );
wp_clear_scheduled_hook( 'cartselix_send_review_email' );
