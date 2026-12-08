<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package ProtoXen_Comment_Control
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete main options.
delete_option( 'protoxen_comment_control_settings' );
delete_option( 'protoxen_comment_control_blocked_spam_count' );
delete_site_option( 'protoxen_comment_control_settings' );
delete_site_option( 'protoxen_comment_control_blocked_spam_count' );

// Clean legacy options.
delete_option( 'comment_control_settings' );
delete_option( 'comment_control_blocked_spam_count' );
delete_site_option( 'comment_control_settings' );
delete_site_option( 'comment_control_blocked_spam_count' );

// Clean up any remaining transients if created by speed checks.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_pxcc_%' OR option_name LIKE '_transient_timeout_pxcc_%' OR option_name LIKE '_transient_cctl_%' OR option_name LIKE '_transient_timeout_cctl_%'" );
