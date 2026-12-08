<?php
/*
Plugin Name: SNMCQ Quiz
Description: A simple plugin to create multiple-choice questions and store user responses.
Version: 1.0.1
Author: Shehzad Nizamani
Author URI: https://www.upwork.com/freelancers/~01c658391ac8d56596
License: GPL
*/

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Define plugin path
define('SNMCQS_PLUGIN_DIR', plugin_dir_path(__FILE__));

// Include necessary files
require_once SNMCQS_PLUGIN_DIR . 'includes/constants.php';
require_once SNMCQS_PLUGIN_DIR . 'includes/assets.php';
require_once SNMCQS_PLUGIN_DIR . 'includes/database.php';
require_once SNMCQS_PLUGIN_DIR . 'includes/admin-menu.php';
require_once SNMCQS_PLUGIN_DIR . 'includes/admin-pages.php';
require_once SNMCQS_PLUGIN_DIR . 'includes/shortcodes.php';
require_once SNMCQS_PLUGIN_DIR . 'includes/ajax-handlers.php';
