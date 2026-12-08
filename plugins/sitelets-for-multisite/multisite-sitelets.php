<?php

/**
 * Plugin Name: Sitelets for WP Multisite
 * Description: WP Multisite & Elementor Elements Content Control Plugin
 * Version:     1.0.0
 * Author:      SaaSy Brands LLC
 * Author URI:  https://www.sitelets.com
 * Text Domain: multisite-sitelets
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

define('MULTISITE_SITELETS_VERSION', '0.2');
define('MULTISITE_SITELETS_MINIMUM_ELEMENTOR_VERSION', '2.0.0');
define('MULTISITE_SITELETS_MINIMUM_PHP_VERSION', '7.0');

define('MULTISITE_SITELETS_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('MULTISITE_SITELETS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('MULTISITE_SITELETS_PLUGIN_FILE', __FILE__);

if(!defined('MULTISITE_SITELETS_CUSTOM_POST_TYPE'))
    define('MULTISITE_SITELETS_CUSTOM_POST_TYPE', 'sitelet_page');

define('MULTISITE_SITELETS_CUSTOM_MEDIA_TYPE', 'sitelet_attachment');

define('MULTISITE_SITELETS_FEEDBACK_URL', 'https://sitelets.com/wp-json/sitelet-feedback-api/v1/submit');
define('MULTISITE_SITELETS_NOTIFICATION_URL', 'https://sitelets.com/wp-json/sender/v1/notifications');


if(is_main_site(get_current_blog_id()))
    define('MULTISITE_SITELETS_MODE', 'admin');
else
    define('MULTISITE_SITELETS_MODE', 'sitelet');

require_once( __DIR__ . '/elementor-sitelets.php' );

require_once( __DIR__ . '/edd-licensing.php' );

require_once( __DIR__ . '/admin-menus.php' );

require_once( __DIR__ . '/sitelet-media-library.php' );

require_once( __DIR__ . '/global_content.php' );
