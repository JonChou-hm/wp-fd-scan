<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @since             1.0.0
 * @package           Drift HI
 *
 * @wordpress-plugin
 * Plugin Name:       Drift Human Interface 
 * Description:       Painel administrativo do Wordpress feito para os clientes da DriftWeb, focado em boas práticas de UI e UX
 * Version:           1.0.0
 * Author:            <a href='driftweb.com.br' target='_blank'>Drift Web</a>
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       drift-hi
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define( 'DRIFT_HI_VERSION', '1.0.0' );
define( 'DRIFT_HI_ROOT_PATH', plugin_dir_path(__FILE__) );
define( 'DRIFT_HI_ROOT_URL', plugin_dir_url(__FILE__) );
define( 'DRIFT_HI_ADMIN_PATH', plugin_dir_path(__FILE__) . 'admin/');
define( 'DRIFT_HI_PUBLIC_PATH', plugin_dir_path(__FILE__) . 'public/');

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-driftweb-emails-confirmados-activator.php
 */
function activate_drift_hi() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-drift-hi-activator.php';
	Drift_HI_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-driftweb-emails-confirmados-deactivator.php
 */
function deactivate_drift_hi() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-drift-hi-deactivator.php';
	Drift_HI_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'activate_drift_hi' );
register_deactivation_hook( __FILE__, 'deactivate_drift_hi' );

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path( __FILE__ ) . 'includes/class-drift-hi.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function run_drift_hi() {

	$plugin = new Drift_HI();
	$plugin->run();

}

/**
 * Gets the absolute path to this plugin directory
 *
 * @since    1.0.0
 */
function drift_hi_plugin_path() {

	return untrailingslashit( plugin_dir_path( __FILE__ ) );
	
}

run_drift_hi();