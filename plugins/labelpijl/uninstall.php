<?php
/**
 * Remove plugin settings on uninstall. Product meta is kept so labels are not lost by accident.
 *
 * @package Labelpijl
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'labelpijl_settings' );
