<?php
/*
Plugin Name: Foodii.si
Description: Foodii.si je preprost in enostaven vtičnik za upravljanje rezervacij v restavracijah neposredno z vaše WordPress strani.
Version: 1.0.1
Author: beedevs, zjedzmy
Author URI: https://www.bee-group.pl
Tags: rezervacije, rezervacija, restavracija, hrana
Requires at least: 5.0
Tested up to: 6.8
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/


if (!defined('ABSPATH')) {
    exit;
}

define('FOODIISI_PATH', plugin_dir_path(__FILE__));
define('FOODIISI_URL', plugin_dir_url(__FILE__));

require_once FOODIISI_PATH . 'includes/foodiisi-includes.php';

function foodiisi_init() {
    Foodiisi_Includes::init();
}
add_action('plugins_loaded', 'foodiisi_init');
