<?php
/**
 * Removes only this plugin's own settings. Conversations and the HTchat account
 * live in HTchat and are never touched.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$htchat_token = get_option( 'htchat_connection_token', '' );
if ( $htchat_token ) {
	require_once __DIR__ . '/htchat.php';
	if ( class_exists( 'HTchat_API' ) ) {
		HTchat_API::disconnect(); // Revoke the connection on HTchat as well.
	}
}

delete_option( 'htchat_settings' );
delete_option( 'htchat_connection_token' );
delete_option( 'htchat_woo_push_cursor' );
wp_clear_scheduled_hook( 'htchat_woo_push' );
delete_transient( 'htchat_status_cache' );
delete_transient( 'htchat_activation_redirect' );
