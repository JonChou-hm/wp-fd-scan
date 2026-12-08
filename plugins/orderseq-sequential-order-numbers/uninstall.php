<?php
/**
 * Uninstall Handler
 *
 * Triggered automatically when the plugin is deleted via the WordPress Admin.
 * Cleans up options while defensively preserving historical merchant order records.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Clean up configuration options
delete_option('wc_son_start_number');
delete_option('wc_son_prefix');
delete_option('wc_son_suffix');
delete_option('wc_son_padding');
delete_option('wc_son_orders_only');
delete_option('wc_son_current_sequence');

// Note: Historical order metadata (_wc_son_order_number) is intentionally preserved
// to protect merchant invoice records and legal tax compliance history.
