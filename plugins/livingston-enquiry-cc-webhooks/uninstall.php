<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package LivingstonEnquiryCCWebhooks
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eccw_settings' );
delete_option( 'eccw_last_webhook' );
