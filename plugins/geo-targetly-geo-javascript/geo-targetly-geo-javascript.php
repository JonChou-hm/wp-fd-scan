<?php
/*
 * Plugin Name: Geo Targetly Geo Javascript
 * Description: Inject javascript to website based on user location
 * Version: 1.0.2
 * Author: Geo Targetly
 * Author URI: https://geotargetly.com
 * License: GPL2+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Contributors: geotargetly
 */
namespace GeoTargetly\GeoJavascript;
if (!defined('ABSPATH')) {
  exit();
}
require_once __DIR__ . '/php/shared/autoload.php';
require_once __DIR__ . '/php/wordpress/autoload.php';

register_wp_menu('Geo Javascript', function () {
  include __DIR__ . '/templates/settings_description.php';
});
register_wp_settings();

inject_script();

register_wp_installation(__FILE__);
