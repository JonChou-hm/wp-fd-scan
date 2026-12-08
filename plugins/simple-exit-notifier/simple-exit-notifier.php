<?php
/**
 * Plugin Name:        Simple Exit Notifier
 * Plugin URI:         https://wordpress.org/plugins/simple-exit-notifier/
 * Description:        Display a notification when a user clicks on an external link.
 * Version:            2.0.2
 * Requires at least:  6.0.0
 * Tested up to:       7.1
 * Requires PHP:       7.4
 * Author:             CHRS Interactive
 * Author URI:         https://www.chrsinteractive.com/
 * Text Domain:        simple-exit-notifier
 * License:            GPLv2 or later
 *
 * @package SimpleExitNotifier
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define constants.
define( 'CHRSSEN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CHRSSEN_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'CHRSSEN_VERSION', '2.0.2' );

// Include necessary files.
require_once CHRSSEN_PLUGIN_PATH . 'includes/class-simple-exit-notifier-init.php';
require_once CHRSSEN_PLUGIN_PATH . 'includes/class-simple-exit-notifier-admin.php';
require_once CHRSSEN_PLUGIN_PATH . 'includes/class-simple-exit-notifier-frontend.php';

// Initialize the plugin.
add_action( 'plugins_loaded', [ 'CHRSSEN_Init', 'init' ] );
