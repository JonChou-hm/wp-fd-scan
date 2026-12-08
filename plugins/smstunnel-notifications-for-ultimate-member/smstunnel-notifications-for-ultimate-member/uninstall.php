<?php
/**
 * Uninstall SMSTunnel Notifications for Ultimate Member
 *
 * @author NARBOWEB SRL <support@smstunnel.io>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('smstunnel_um_settings');
delete_option('smstunnel_um_last_texts');
delete_option('smstunnel_um_recent');

// How many texts of each kind each member got (the request keys); kept on the members' accounts.
delete_metadata('user', 0, 'smstunnel_um_texts', '', true);
