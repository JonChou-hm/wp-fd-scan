<?php
/**
 * Removes the plugin's two settings when it is deleted from the Plugins screen.
 *
 * @package BooknTalk
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'bookntalk_username' );
delete_option( 'bookntalk_branding' );

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_bookntalk\_events\_%' OR option_name LIKE '\_transient\_timeout\_bookntalk\_events\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
