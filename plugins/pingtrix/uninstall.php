<?php
/**
 * Uninstall: removes settings and the log only if the user opted in.
 *
 * @package Pingtrix
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_unschedule_hook( 'pingtrix_send' );

$pingtrix_settings = get_option( 'pingtrix_settings', array() );

if ( is_array( $pingtrix_settings ) && ! empty( $pingtrix_settings['delete_on_uninstall'] ) ) {
	delete_option( 'pingtrix_settings' );
	delete_option( 'pingtrix_log' );
}
