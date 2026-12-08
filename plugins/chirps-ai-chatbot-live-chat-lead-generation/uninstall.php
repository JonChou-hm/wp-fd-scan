<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('chirps_ai_options');
delete_option('chirps_ai_connection_check');
// Local secrets are removed. The installation key can also be revoked in Chirps.
delete_option('chirps_ai_private_connection');
wp_clear_scheduled_hook('chirps_ai_sync_installation');
