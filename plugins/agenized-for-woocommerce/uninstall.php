<?php
/**
 * Uninstall cleanup.
 *
 * @package AgenizedChatWidget
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

// Safety-first default: preserve plugin data unless explicitly requested.
// To force full cleanup, set one of:
// - define('AGENIZED_DELETE_DATA_ON_UNINSTALL', true); in wp-config.php
// - option agenized_chat_widget_delete_data_on_uninstall = '1'
$agenized_should_delete_data = false;
if (defined('AGENIZED_DELETE_DATA_ON_UNINSTALL') && AGENIZED_DELETE_DATA_ON_UNINSTALL) {
	$agenized_should_delete_data = true;
}
if (!$agenized_should_delete_data) {
	$agenized_delete_option = get_option('agenized_chat_widget_delete_data_on_uninstall', '0');
	$agenized_should_delete_data = is_string($agenized_delete_option) && $agenized_delete_option === '1';
}
if (!$agenized_should_delete_data) {
	return;
}

delete_option('agenized_chat_widget_api_base_url');
delete_option('agenized_chat_widget_widget_api_base_url');
delete_option('agenized_chat_widget_portal_base_url');
delete_option('agenized_chat_widget_widget_script_url');
delete_option('agenized_chat_widget_signup_url');
delete_option('agenized_chat_widget_oauth_client_id');
delete_option('agenized_chat_widget_oauth_client_secret');
delete_option('agenized_chat_widget_oauth_scopes');
delete_option('agenized_chat_widget_access_token');
delete_option('agenized_chat_widget_refresh_token');
delete_option('agenized_chat_widget_token_expires_at');
delete_option('agenized_chat_widget_channel_id');
delete_option('agenized_chat_widget_channel_public_key');
delete_option('agenized_chat_widget_enable_widget');
delete_option('agenized_chat_widget_wc_action_connection_id');
delete_option('agenized_chat_widget_wc_key_id');
delete_option('agenized_chat_widget_orders_webhook_secret');
delete_option('agenized_chat_widget_enable_context_events');
delete_option('agenized_chat_widget_enable_order_webhooks');

global $wpdb;
if (isset($wpdb) && $wpdb instanceof wpdb) {
	$agenized_prefix_like = $wpdb->esc_like('_transient_agenized_') . '%';
	$agenized_timeout_like = $wpdb->esc_like('_transient_timeout_agenized_') . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $agenized_prefix_like, $agenized_timeout_like));
}
