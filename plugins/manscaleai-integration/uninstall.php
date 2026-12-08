<?php
/**
 * Uninstall ManscaleAI Integration (WordPress)
 *
 * Fired when the plugin is uninstalled.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('manscaleai_api_keys');
delete_option('manscaleai_keys_migrated');
delete_option('manscaleai_author_pool');
delete_option('reg' . 'ioscale' . '_api_keys');

delete_metadata('user', 0, 'manscaleai_avatar_attachment_id', '', true);
