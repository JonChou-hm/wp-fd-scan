<?php
/**
 * Plugin Name: gogofind Search
 * Plugin URI: https://gogofind.ai
 * Description: Ask in plain language, get live results as you type, and see what visitors search. Powered by gogofind.ai.
 * Version: 1.4.4
 * Author: GOGO KC
 * License: GPL2
 * Requires at least: 5.3
 * Requires PHP: 7.4
 * Text Domain: gogofind-search
 *
 * wordpress.org slug / permalink: gogofind-search
 * Install folder: wp-content/plugins/gogofind-search/
 *
 * Option keys (gogoget_*), shortcode [gogo_search], and block gogoget/search stay
 * stable so sites migrating from search-by-gogo-get keep Connect state and content.
 *
 * "Tested up to" lives only in README.txt (wordpress.org Plugin Check).
 */

if (!defined('ABSPATH')) {
    exit;
}

define('GOGOGET_PLUGIN_VERSION', '1.4.4');
define('GOGOGET_PLUGIN_FILE', __FILE__);
define('GOGOGET_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('GOGOGET_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Environment for API/CDN hosts.
 * - test: test.gogofind.ai + search-plugin-snippet-test (staging / Hostgator test site)
 * - production: gogofind.ai + search-plugin-snippet (wordpress.org SVN releases)
 *
 * Default is production so Directory installs hit prod APIs.
 * Staging override in wp-config.php (before this plugin loads):
 *   define('GOGOGET_ENV', 'test');
 */
if (!defined('GOGOGET_ENV')) {
    define('GOGOGET_ENV', 'production');
}

require_once GOGOGET_PLUGIN_DIR . 'includes/class-gogoget-env.php';
require_once GOGOGET_PLUGIN_DIR . 'includes/class-gogoget-options.php';
require_once GOGOGET_PLUGIN_DIR . 'includes/class-gogoget-api.php';
require_once GOGOGET_PLUGIN_DIR . 'includes/class-gogoget-content.php';
require_once GOGOGET_PLUGIN_DIR . 'includes/class-gogoget-connect.php';
require_once GOGOGET_PLUGIN_DIR . 'includes/class-gogoget-floating.php';
require_once GOGOGET_PLUGIN_DIR . 'includes/class-gogoget-shortcode.php';
require_once GOGOGET_PLUGIN_DIR . 'includes/class-gogoget-block.php';
require_once GOGOGET_PLUGIN_DIR . 'includes/class-gogoget-pitch.php';
require_once GOGOGET_PLUGIN_DIR . 'includes/class-gogoget-admin.php';
require_once GOGOGET_PLUGIN_DIR . 'includes/class-gogoget-plugin.php';

GogoGet_Plugin::instance();
