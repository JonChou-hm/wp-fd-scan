<?php  
/**
 * Plugin Name: Kids English Alphabet
 * Description: This plugin teaches kids the English alphabet with video pronunciation.
 * Version:     1.0.1
 * Author:      MD.Muslim
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Text Domain: kids-english-alphabet
 * Domain Path: /languages
 */

// Exit if accessed directly for security
if (!defined('ABSPATH')) {
     exit();
}

/**
 * Define plugin directory path and URL constants
 */
define('KIDSENAL_PATH', plugin_dir_path(__FILE__));
define('KIDSENAL_URL', plugin_dir_url(__FILE__));

/**
 * Include the main plugin class file
 */
require_once KIDSENAL_PATH . 'includes/class-kids-english-alphabet.php';

/**
 * Initialize the plugin by creating an instance of the main class
 */
new kidsenal_kids_english_alphabet();
