<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package DisputeCraft
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'disputecraft_settings' );
