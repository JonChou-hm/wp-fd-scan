<?php
/**
 * Fires when the plugin is deleted via the WordPress admin. Drops the
 * plugin's custom tables and removes the custom capability.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/popup-control.php';

if (class_exists('PopupControl\\Database\\Schema')) {
    \PopupControl\Database\Schema::uninstall();
}
