<?php
/**
 * Plugin Name: Multipify SEO Boost
 * Description: SEO for WordPress and WooCommerce: metadata, on-page analysis, Schema, sitemaps, local and image SEO, redirects, 404 log, internal links, IndexNow and webmaster tools.
 * Version: 1.5.2
 * Author: Multipify
 * Author URI: https://multipify.eu/
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * Text Domain: multipify-seo-boost
 * Domain Path: /languages
 * License: GPLv2 or later
 */
if (!defined('ABSPATH')) exit;
 
// When Multipify SEO Boost Pro (a separate, complete plugin) is active, it replaces this plugin.
if (in_array('multipify-seo-boost-pro/multipify-seo-boost-pro.php', (array) get_option('active_plugins', []), true) || (is_multisite() && array_key_exists('multipify-seo-boost-pro/multipify-seo-boost-pro.php', (array) get_site_option('active_sitewide_plugins', [])))) return;


define('MPSEO_VERSION','1.5.2'); define('MPSEO_FILE',__FILE__); define('MPSEO_DIR',plugin_dir_path(__FILE__));
require_once MPSEO_DIR . 'bootstrap.php';
