<?php
/**
 * Option keys + helpers.
 *
 * @package AgenizedChatWidget
 */

namespace AgenizedChatWidget;

if (!defined('ABSPATH')) {
	exit;
}

final class Options {
	// Settings.
	public const OPT_API_BASE_URL = 'agenized_chat_widget_api_base_url';
	public const OPT_WIDGET_API_BASE_URL = 'agenized_chat_widget_widget_api_base_url';
	public const OPT_PORTAL_BASE_URL = 'agenized_chat_widget_portal_base_url';
	public const OPT_WIDGET_SCRIPT_URL = 'agenized_chat_widget_widget_script_url';
	public const OPT_SIGNUP_URL = 'agenized_chat_widget_signup_url';
	public const OPT_WC_ACTION_CONNECTION_ID = 'agenized_chat_widget_wc_action_connection_id';
	public const OPT_WC_KEY_ID = 'agenized_chat_widget_wc_key_id';
	public const OPT_OAUTH_CLIENT_ID = 'agenized_chat_widget_oauth_client_id';
	public const OPT_OAUTH_CLIENT_SECRET = 'agenized_chat_widget_oauth_client_secret';
	public const OPT_OAUTH_SCOPES = 'agenized_chat_widget_oauth_scopes';

	// OAuth token storage.
	public const OPT_ACCESS_TOKEN = 'agenized_chat_widget_access_token';
	public const OPT_REFRESH_TOKEN = 'agenized_chat_widget_refresh_token';
	public const OPT_TOKEN_EXPIRES_AT = 'agenized_chat_widget_token_expires_at'; // unix timestamp (seconds)

	// Channel selection.
	public const OPT_CHANNEL_ID = 'agenized_chat_widget_channel_id';
	public const OPT_CHANNEL_PUBLIC_KEY = 'agenized_chat_widget_channel_public_key';
	public const OPT_ENABLE_WIDGET = 'agenized_chat_widget_enable_widget';
	/** Secret for POST /v1/webhooks/order (must match channel orders_webhook_secret in portal). */
	public const OPT_ORDERS_WEBHOOK_SECRET = 'agenized_chat_widget_orders_webhook_secret';
	public const OPT_ENABLE_CONTEXT_EVENTS = 'agenized_chat_widget_enable_context_events';
	public const OPT_ENABLE_ORDER_WEBHOOKS = 'agenized_chat_widget_enable_order_webhooks';

	public static function get_string(string $key, string $default = ''): string {
		$val = get_option($key, $default);
		if (!is_string($val)) {
			return $default;
		}
		return trim($val);
	}

	public static function update_string(string $key, string $value): void {
		update_option($key, trim($value), false);
	}

	public static function get_bool(string $key, bool $default = false): bool {
		$val = get_option($key, $default ? '1' : '0');
		if (is_bool($val)) {
			return $val;
		}
		if (is_int($val)) {
			return $val === 1;
		}
		if (is_string($val)) {
			$val = strtolower(trim($val));
			return in_array($val, ['1', 'true', 'yes', 'on'], true);
		}
		return $default;
	}

	public static function update_bool(string $key, bool $value): void {
		update_option($key, $value ? '1' : '0', false);
	}

	public static function delete(string $key): void {
		delete_option($key);
	}
}


