<?php
/**
 * Fired when the plugin is uninstalled.
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

// If uninstall not called from WordPress, exit.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Clean up plugin options
delete_option('dialogpay_auth_secret_key');
delete_option('dialogpay_token_state');
delete_option('dialogpay_token_generation');
delete_option('dialogpay_webhook_url');
delete_option('dialogpay_webhook_secret');
delete_option('dialogpay_abandoned_cart_db_version');

// Clean up plugin transients
delete_transient('dialogpay_products_cache');
delete_transient('dialogpay_categories_cache');
delete_transient('dialogpay_flush_rewrite_rules');
delete_transient('dialogpay_wc_missing_notice');
delete_transient('dialogpay_wc_active_notice');

// Remove customer session tokens (P7) and the legacy never-expiring token.
delete_metadata('user', 0, 'dialogpay_session_token_hash', '', true);
delete_metadata('user', 0, 'dialogpay_session_token_expires', '', true);
delete_metadata('user', 0, 'dialogpay_session_token', '', true);
