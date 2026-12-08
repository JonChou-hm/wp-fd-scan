<?php
/**
 * Removes all data of the plugin when it is deleted.
 *
 * @package GruVer\Calendar
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$gruver_calendar_feeds = get_option( 'gruver_calendar_feeds', array() );
foreach ( is_array( $gruver_calendar_feeds ) ? $gruver_calendar_feeds : array() as $gruver_calendar_feed ) {
	if ( is_array( $gruver_calendar_feed ) && isset( $gruver_calendar_feed['key'] ) ) {
		delete_option( 'gruver_calendar_cache_' . sanitize_key( (string) $gruver_calendar_feed['key'] ) );
	}
}
delete_option( 'gruver_calendar_feeds' );
delete_option( 'gruver_calendar_options' );
delete_option( 'widget_gruver_calendar' );
wp_clear_scheduled_hook( 'gruver_calendar_refresh' );
