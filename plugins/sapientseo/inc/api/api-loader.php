<?php
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/api-permissions.php';

$api_dir = plugin_dir_path(__FILE__);
$api_files = glob($api_dir . '*.php');

foreach ($api_files as $file) {
    if (basename($file) !== 'api-loader.php') {
        require_once $file;
    }
}