<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package ChatInCart
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'chatincart_settings' );
delete_transient( 'chatincart_activation_redirect' );
