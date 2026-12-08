<?php
/**
 * Removes Media Size Manager's settings and cached data. Media files are never touched.
 *
 * @package FD3MediaSizeManager
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'fd3msm_disabled_image_sizes' );
delete_option( 'fd3msm_disable_big_image_threshold' );
delete_post_meta_by_key( '_fd3msm_usage' );
