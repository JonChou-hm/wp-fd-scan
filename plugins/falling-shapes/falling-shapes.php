<?php
/*
Plugin Name: Falling Shapes
Description: Festive falling snowflakes, hearts, confetti, leaves, stars or your own images, with a live preview on the settings page.
Version: 2.1
Author: Sahan Ranasingha
Author URI: https://sahanranasingha.me
Plugin URI: https://sahanranasingha.me/portfolio/falling-shapes-plugin/
Requires at least: 5.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: falling-shapes
*/

if (!defined('ABSPATH')) {
    exit;
}

define('FALLING_SHAPES_VERSION', '2.1');
define('FALLING_SHAPES_URL', plugin_dir_url(__FILE__));
define('FALLING_SHAPES_BASENAME', plugin_basename(__FILE__));

require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/frontend.php';

if (is_admin()) {
    require_once __DIR__ . '/includes/admin.php';
}
