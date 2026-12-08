<?php
/**
 * Plugin Name:       Clicks Site Monitoring and Audit Logs
 * Plugin URI:        https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * Description:       A unified monitoring, logging, and audit-trail plugin for WordPress.
 * Version:           1.0.0
 * Author:            sykologicist
 * Author URI:        https://clicks.com.pk
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       clicks-site-monitoring-audit-logs
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Define constants.
 */
define( 'CLSM_VERSION', '1.0.0' );
define( 'CLSM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CLSM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CLSM_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * The code that runs during plugin activation.
 */
function clsm_activate() {
	require_once CLSM_PLUGIN_DIR . 'includes/class-clsm-activator.php';
	CLSM_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 */
function clsm_deactivate() {
	require_once CLSM_PLUGIN_DIR . 'includes/class-clsm-deactivator.php';
	CLSM_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'clsm_activate' );
register_deactivation_hook( __FILE__, 'clsm_deactivate' );

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require_once CLSM_PLUGIN_DIR . 'includes/class-clsm-plugin.php';

/**
 * Begins execution of the plugin.
 */
function clsm_run() {
	$plugin = CLSM_Plugin::get_instance();
	$plugin->run();
}
clsm_run();

