<?php
// Removes the connection key and settings when the plugin is deleted.
if (!defined('WP_UNINSTALL_PLUGIN')) exit;

foreach (['vistobi_bridge_token_hash', 'vistobi_bridge_token_prefix', 'vistobi_bridge_token_created', 'vistobi_bridge_token_owner', 'vistobi_bridge_connection_name'] as $vistobi_bridge_option) {
    delete_option($vistobi_bridge_option);
}
