<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://jointmedia.de
 * @since             1.0.4
 * @package           C2spdf
 *
 * @wordpress-plugin
 * Plugin Name:       Click2selectPDF
 * Plugin URI:        https://click2selectpdf.jm-dev.com
 * Description:       The easiest way for users to collect the PDF files they are most interested in.
 * Version:           1.0.8
 * Author:            jointMedia Deutschland GmbH
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       click2selectpdf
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
define( 'C2SPDF_VERSION', '1.0.8' );

/**
 * Define the plugin path.
 */
define( 'C2SPDF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Define the plugin url.
 */
define( 'C2SPDF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * The file responsible for defining & loading all the constants.
 */
require_once plugin_dir_path( __FILE__ ) . 'includes/constants.php';

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-c2spdf-activator.php
 */
function c2spdf_activate() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-c2spdf-activator.php';
	C2spdf_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-c2spdf-deactivator.php
 */
function c2spdf_deactivate() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-c2spdf-deactivator.php';
	C2spdf_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'c2spdf_activate' );
register_deactivation_hook( __FILE__, 'c2spdf_deactivate' );

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path( __FILE__ ) . 'includes/class-c2spdf.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function process_c2spdf() {

	$plugin = new C2spdf();
	$plugin->run();

}
process_c2spdf();
