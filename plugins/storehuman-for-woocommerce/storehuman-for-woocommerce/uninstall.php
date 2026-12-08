<?php
/**
 * Removes the plugin settings when it is deleted from WordPress.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
foreach ( array( 'storehuman_woo_key', 'storehuman_woo_mode', 'storehuman_woo_format' ) as $storehuman_option ) {
	delete_option( $storehuman_option );
}
