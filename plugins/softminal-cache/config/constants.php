<?php

if (!defined('ABSPATH')) {
    exit;
}

// Plugin Basic Information
define('SOFTMINAL_CACHE_VERSION', '1.3.2');
define('SOFTMINAL_CACHE_DIR', plugin_dir_path(dirname(__FILE__)));
define('SOFTMINAL_CACHE_URL', plugin_dir_url(dirname(__FILE__)));
define('SOFTMINAL_CACHE_PLUGIN_BASE', plugin_basename(dirname(__DIR__) . '/softminal-cache.php'));
define('SOFTMINAL_CACHE_PLUGIN_NAME', 'softminal-cache');

// Database Tables (framework Model prepends $wpdb->prefix . this)
define('SOFTMINAL_CACHE_TABLE_PREFIX', 'smch_');

// REST API
define('SOFTMINAL_CACHE_API_VERSION', 'v1');
define('SOFTMINAL_CACHE_API_NAMESPACE', 'softminal-cache/v1');

// Secrets — read from wp-config.php defines, never hardcode.
// if (!defined('SOFTMINAL_CACHE_EXAMPLE_SECRET')) {
//     define('SOFTMINAL_CACHE_EXAMPLE_SECRET', '');
// }
