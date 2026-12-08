<?php
/*
Plugin Name: Wpshe Enhance
Description: Enhance WordPress performance, security, media handling, and content management with practical optimization switches.
Version: 1.0
Author: 陌小雨
Author URI: https://dedewp.com
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: wpshe-enhance
Domain Path: /languages
*/

if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly.
}

define('WPSHE_ENHANCE_PLUGIN_URL', plugins_url('', __FILE__));
define('WPSHE_ENHANCE_PLUGIN_DIR', plugin_dir_path(__FILE__));


/**
 * composer autoload.
 */
// require_once WPSHE_ENHANCE_PLUGIN_DIR . 'vendor/autoload.php';


require_once WPSHE_ENHANCE_PLUGIN_DIR . '/setting.php';
require_once WPSHE_ENHANCE_PLUGIN_DIR . '/inc/functions.php';
