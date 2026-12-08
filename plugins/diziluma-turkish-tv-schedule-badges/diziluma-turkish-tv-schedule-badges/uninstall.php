<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Cleans up saved widget configuration options left by the plugin.
 *
 * @package DiziLuma_Turkish_TV_Schedule
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'widget_diziluma_schedule_widget' );
