<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$omni_options = [
    'omni_mode',
    'omni_api_url',
    'omni_merchant_id',
    'omni_store_id',
    'omni_live_api_key',
    'omni_staging_api_key',
    'omni_api_key',
    'omni_staging_key',
    'omni_webhook_secret',
    'omni_claim_token',
    'omni_claim_url',
    'omni_welcome_dismissed',
    'omni_seen_plugin_version',
    'omni_sync_settings',
    'omni_gold_sync_entitled',
];

foreach ($omni_options as $omni_opt) {
    delete_option($omni_opt);
}

delete_transient('omni_active_store_wide_promo');
delete_transient('omni_pull_in_progress');
