<?php

/**
 * Runs when the plugin is deleted from the WordPress Plugins screen.
 * What gets removed is defined in app/Install.php (TABLES, OPTIONS).
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/vendor/autoload.php';

SoftminalCache\App\Install::uninstall();
