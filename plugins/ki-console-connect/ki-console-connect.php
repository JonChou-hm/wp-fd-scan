<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plugin Name: KI-Console Connect
 * Description: Detects AI crawler visits server-side. Ships with the full AI crawler list and works offline; connect a KI-Console account to keep the list updated automatically.
 * Version: 0.5.8
 * Author: Alpasana GmbH
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ki-console-connect
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if (!defined('KICC_VERSION')) {
    define('KICC_VERSION', '0.5.8');
}

if (!defined('KICC_PLUGIN_FILE')) {
    define('KICC_PLUGIN_FILE', __FILE__);
}

if (!defined('KICC_PLUGIN_DIR')) {
    define('KICC_PLUGIN_DIR', plugin_dir_path(__FILE__));
}

if (!defined('KICC_PLUGIN_URL')) {
    define('KICC_PLUGIN_URL', plugin_dir_url(__FILE__));
}

if (!defined('KICC_TEXT_DOMAIN')) {
    define('KICC_TEXT_DOMAIN', 'ki-console-connect');
}

if (!defined('KICC_CATALOG_URL')) {
    define('KICC_CATALOG_URL', 'https://ki-console.com/ki-crawler-catalog.json');
}

if (!defined('KICC_API_URL')) {
    define('KICC_API_URL', 'https://ki-console.com/api.php');
}

if (!defined('KICC_OPTION_SETTINGS')) {
    define('KICC_OPTION_SETTINGS', 'kicc_settings');
}

if (!defined('KICC_OPTION_API_TOKEN')) {
    define('KICC_OPTION_API_TOKEN', 'kicc_api_token');
}

if (!defined('KICC_OPTION_CATALOG')) {
    define('KICC_OPTION_CATALOG', 'kicc_catalog');
}

if (!defined('KICC_OPTION_LOCAL_COUNTS')) {
    define('KICC_OPTION_LOCAL_COUNTS', 'kicc_local_counts');
}

if (!defined('KICC_OPTION_SEEN_CATALOG_VERSION')) {
    define('KICC_OPTION_SEEN_CATALOG_VERSION', 'kicc_seen_catalog_version');
}

if (!defined('KICC_OPTION_ENTITLEMENTS')) {
    define('KICC_OPTION_ENTITLEMENTS', 'kicc_entitlements');
}

if (!defined('KICC_OPTION_LLMS_CACHE')) {
    define('KICC_OPTION_LLMS_CACHE', 'kicc_llms_cache');
}

if (!defined('KICC_OPTION_OPTIMIZER')) {
    define('KICC_OPTION_OPTIMIZER', 'kicc_optimizer');
}

if (!defined('KICC_TRANSIENT_CATALOG')) {
    define('KICC_TRANSIENT_CATALOG', 'kicc_catalog_cache');
}

if (!defined('KICC_CRON_HOOK')) {
    define('KICC_CRON_HOOK', 'kicc_refresh_catalog');
}

if (!defined('KICC_CONNECT_CRON_HOOK')) {
    define('KICC_CONNECT_CRON_HOOK', 'kicc_refresh_connect');
}

if (!defined('KICC_HOURLY_LIMIT')) {
    // Hartes Obergrenzen-Limit für Tracking-Aktionen pro Stunde und Site.
    // Schützt die Kundenseite vor UA-Spoofing-Fluten (DB-Write/Outbound-DoS)
    // und entspricht dem serverseitigen Rate-Limit von track.php.
    define('KICC_HOURLY_LIMIT', 200);
}

require_once KICC_PLUGIN_DIR . 'includes/class-kicc-catalog.php';
require_once KICC_PLUGIN_DIR . 'includes/class-kicc-tracker.php';
require_once KICC_PLUGIN_DIR . 'includes/class-kicc-api.php';
require_once KICC_PLUGIN_DIR . 'includes/class-kicc-connect.php';
require_once KICC_PLUGIN_DIR . 'includes/class-kicc-optimizer.php';
require_once KICC_PLUGIN_DIR . 'includes/class-kicc-admin.php';

register_activation_hook(__FILE__, array('KICC_Catalog', 'activate'));
register_deactivation_hook(__FILE__, array('KICC_Catalog', 'deactivate'));
register_activation_hook(__FILE__, array('KICC_Connect', 'activate'));
register_deactivation_hook(__FILE__, array('KICC_Connect', 'deactivate'));
register_activation_hook(__FILE__, array('KICC_Optimizer', 'activate'));
register_deactivation_hook(__FILE__, array('KICC_Optimizer', 'deactivate'));

add_action('plugins_loaded', 'kicc_bootstrap');

/**
 * Bootstraps plugin services after WordPress has loaded plugins.
 */
function kicc_bootstrap()
{
    KICC_Catalog::init();
    KICC_Connect::migrate_legacy_api_token();
    KICC_Tracker::init();
    KICC_Connect::init();
    KICC_Optimizer::init();
    KICC_Admin::init();
}
