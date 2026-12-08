<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package CheckedLabRecallFeed
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'widget_checkedlab_recalls' );
