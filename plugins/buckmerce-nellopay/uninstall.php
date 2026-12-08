<?php

/**
 * Uninstall is deliberately conservative:
 * - the plugin's scheduled actions are always removed;
 * - settings, webhook history and tables are deleted only when the
 *   merchant enabled "Uninstall cleanup";
 * - payment records stored on WooCommerce orders are never deleted;
 * - nothing owned by another plugin is touched.
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

if (function_exists('as_unschedule_all_actions')) {
    foreach (array('buckmerce_nellopay_process_events', 'buckmerce_nellopay_reconcile', 'buckmerce_nellopay_reconcile_continue') as $bmnp_hook) {
        as_unschedule_all_actions($bmnp_hook, array(), 'buckmerce-nellopay');
    }
}

$bmnp_settings = get_option('woocommerce_buckmerce_nellopay_settings', array());
if (! is_array($bmnp_settings) || 'yes' !== ($bmnp_settings['delete_data_on_uninstall'] ?? 'no')) {
    return;
}

foreach (
    array(
        'woocommerce_buckmerce_nellopay_settings',
        'buckmerce_nellopay_schema_version',
        'buckmerce_nellopay_last_reconciliation',
        'buckmerce_nellopay_last_reconciliation_error',
        'buckmerce_nellopay_last_connection_test',
        'buckmerce_nellopay_last_checkout_error',
        'buckmerce_nellopay_payment_alerts',
        'buckmerce_nellopay_last_webhook',
        'buckmerce_nellopay_last_webhook_rejection',
    ) as $bmnp_option
) {
    delete_option($bmnp_option);
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Opt-in uninstall cleanup of plugin-owned data only.

// Transients created by the plugin use its own "bmnp_" prefix. Resolve exact
// names first so delete_transient() also clears any persistent object cache.
foreach (array('_transient_bmnp_', '_transient_timeout_bmnp_') as $bmnp_prefix) {
    $bmnp_names = $wpdb->get_col(
        $wpdb->prepare(
            'SELECT option_name FROM %i WHERE option_name LIKE %s',
            $wpdb->options,
            $wpdb->esc_like($bmnp_prefix) . '%'
        )
    );
    foreach (is_array($bmnp_names) ? $bmnp_names : array() as $bmnp_name) {
        if (is_string($bmnp_name) && str_starts_with($bmnp_name, '_transient_bmnp_')) {
            delete_transient(substr($bmnp_name, strlen('_transient_')));
        }
    }
}

// Table names derive only from the trusted WordPress prefix and fixed suffixes of the plugin.
foreach (array('buckmerce_nellopay_events', 'buckmerce_nellopay_payment_locks') as $bmnp_table_suffix) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Merchant opted in to removing plugin-owned tables.
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . $bmnp_table_suffix));
}
