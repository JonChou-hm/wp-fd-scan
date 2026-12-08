<?php
/**
 * Removes the plugin's saved settings when the plugin is deleted from the Plugins screen.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('webhd_settings');
