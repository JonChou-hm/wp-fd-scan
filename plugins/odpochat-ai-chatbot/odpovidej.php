<?php
/**
 * Plugin Name: Odpochat AI Chatbot
 * Description: An AI chatbot for your website in a few clicks - answers customers 24/7, learns from your site's content, and helps boost conversions. No-code setup, managed right inside WordPress.
 * Version: 1.62.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: Odpochat.com
 * Author URI: https://odpochat.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: odpovidej
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ODPOVIDEJ_PLUGIN_VERSION', '1.62.0');
define('ODPOVIDEJ_PLUGIN_FILE', __FILE__);
define('ODPOVIDEJ_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ODPOVIDEJ_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once ODPOVIDEJ_PLUGIN_DIR . 'includes/class-odpovidej-i18n.php';
require_once ODPOVIDEJ_PLUGIN_DIR . 'includes/class-odpovidej-options.php';
require_once ODPOVIDEJ_PLUGIN_DIR . 'includes/class-odpovidej-api-client.php';
require_once ODPOVIDEJ_PLUGIN_DIR . 'includes/class-odpovidej-sitemap-discovery.php';
require_once ODPOVIDEJ_PLUGIN_DIR . 'includes/class-odpovidej-loader.php';
require_once ODPOVIDEJ_PLUGIN_DIR . 'includes/class-odpovidej-admin.php';

function odpovidej_plugin_boot(): void
{
    Odpovidej_Options::init();

    $api_client = new Odpovidej_Api_Client();
    $loader = new Odpovidej_Loader();
    $admin = new Odpovidej_Admin($api_client, new Odpovidej_Sitemap_Discovery());

    $loader->init();
    $admin->init();
}

odpovidej_plugin_boot();
