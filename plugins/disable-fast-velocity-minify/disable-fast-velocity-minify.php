<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://www.linkedin.com/in/devendrasinghbhandari/
 * @since             1.0.0
 * @package           Disable_Fast_Velocity_Minify
 *
 * @wordpress-plugin
 * Plugin Name:       Disable Fast Velocity Minify
 * Plugin URI:        https://devendrabhandari.in/
 * Description:       Disable fast velocity minify from post, page, and custom post types.
 * Version:           1.0.0
 * Author:            Devendra Singh Bhandari
 * Author URI:        https://www.linkedin.com/in/devendrasinghbhandari/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       disable-fast-velocity-minify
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
define( 'DISABLE_FAST_VELOCITY_MINIFY_VERSION', '1.0.0' );

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-disable-fast-velocity-minify-activator.php
 */
function activate_disable_fast_velocity_minify() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-disable-fast-velocity-minify-activator.php';
	Disable_Fast_Velocity_Minify_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-disable-fast-velocity-minify-deactivator.php
 */
function deactivate_disable_fast_velocity_minify() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-disable-fast-velocity-minify-deactivator.php';
	Disable_Fast_Velocity_Minify_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'activate_disable_fast_velocity_minify' );
register_deactivation_hook( __FILE__, 'deactivate_disable_fast_velocity_minify' );

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path( __FILE__ ) . 'includes/class-disable-fast-velocity-minify.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function run_disable_fast_velocity_minify() {

	$plugin = new Disable_Fast_Velocity_Minify();
	$plugin->run();

}
run_disable_fast_velocity_minify();
