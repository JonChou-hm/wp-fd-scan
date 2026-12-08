<?php
// Runs only on actual uninstall (delete), not on deactivate — WordPress
// calls this file directly rather than loading the plugin, so it must not
// assume any of the plugin's other functions/constants exist.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('visitor_visual_settings');
