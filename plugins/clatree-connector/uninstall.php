<?php

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$clatree_option_names = [
    'site_id',
    'api_secret',
    'event_log',
    'detected_links',
    'detected_methods',
    'detected_fields',
    'reported_visibility',
    'last_known_version',
    'last_stuck_ids',
    'last_txn_report',
    'version_snapshot',
    'activation_redirect',
    'connection_notice',
    'legacy_credentials_cleared',
    'dashboard_base_url',
    'deleted_test_orders',
    'test_identity_hash',
    'monitoring_ips',
    'last_contact',
    'last_cron_run',
];

$clatree_retired_option_names = [
    'release_public_key',
];

$clatree_option_names = array_merge($clatree_option_names, $clatree_retired_option_names);

$clatree_cron_hooks = [
    'hourly_integrity_scan',
    'test_order_recovery',
    'cancel_test_order',
    'delete_test_order',
];

$clatree_transients = [
    'update_check',
    'baked_key_refused',
];

$clatree_transient_prefixes = [
    'replay_',
    'order_run_',
];

$clatree_prefixes = ['clatree_', 'attele_', 'guardfos_'];

$clatree_clean_site = function () use (
    $clatree_option_names,
    $clatree_cron_hooks,
    $clatree_transients,
    $clatree_transient_prefixes,
    $clatree_prefixes
) {
    global $wpdb;

    foreach ($clatree_prefixes as $prefix) {
        foreach ($clatree_option_names as $name) {
            delete_option($prefix.$name);
        }

        foreach ($clatree_transients as $name) {
            delete_transient($prefix.$name);
        }

        foreach ($clatree_cron_hooks as $hook) {
            if (function_exists('wp_unschedule_hook')) {
                wp_unschedule_hook($prefix.$hook);
            } else {
                wp_clear_scheduled_hook($prefix.$hook);
            }
        }

        foreach ($clatree_transient_prefixes as $transient_prefix) {
            foreach (['_transient_', '_transient_timeout_'] as $wp_prefix) {
                $like = $wpdb->esc_like($wp_prefix.$prefix.$transient_prefix).'%';

                $wpdb->query(
                    $wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like)
                );
            }
        }
    }
};

if (! is_multisite()) {
    $clatree_clean_site();

    return;
}

$clatree_offset = 0;
$clatree_batch = 100;

do {
    $clatree_site_ids = get_sites([
        'fields' => 'ids',
        'number' => $clatree_batch,
        'offset' => $clatree_offset,
    ]);

    foreach ($clatree_site_ids as $clatree_site_id) {
        switch_to_blog($clatree_site_id);
        $clatree_clean_site();
        restore_current_blog();
    }

    $clatree_offset += $clatree_batch;
} while (count($clatree_site_ids) === $clatree_batch);
