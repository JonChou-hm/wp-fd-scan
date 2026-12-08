<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Settings, credentials and the backup list are removed. Backup FILES are deliberately
// left on disk (and in cloud storage): deleting a plugin must never destroy backups.
foreach ([
    'swpb_settings',
    'swpb_backups',
    'swpb_destinations',
    'swpb_job',
    'swpb_job_cancel',
    'swpb_next_run',
    'swpb_worker_lock',
    'swpb_api_key_hash',
    'swpb_api_key_hint',
    'swpb_api_key_created',
    'swpb_api_key_last_used',
    'swpb_cron_key',
    'swpb_webhook',
    'swpb_size_report',
    'swpb_size_scan',
] as $swpb_option) {
    delete_option($swpb_option);
}

wp_clear_scheduled_hook('swpb_heartbeat');
