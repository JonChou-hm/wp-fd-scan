<?php
/**
 * Uninstall One Day, One Image plugin.
 *
 * @package ODOI_Daily_Image_Block
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'odoi_settings' );
delete_option( 'odoi_cache_buster' );
