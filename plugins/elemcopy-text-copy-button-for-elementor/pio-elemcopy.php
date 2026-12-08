<?php
/**
 *  The plugin index.
 *
 * @link              https://pluginable.dev/
 * @since             1.0.2
 * @package           Pio_Elemcopy
 *
 * @wordpress-plugin
 * Plugin Name:       ElemCopy - Text Copy Button for Elementor
 * Plugin URI:        https://pluginable.dev/?ref=elemcopy-button
 * Description:       A simple Elementor button widget that lets users copy text to the clipboard with a single click. Enhance user experience with fast, one-click copy functionality.
 * Version:           1.0.2
 * Author:            Pluginable.dev
 * Author URI:        https://pluginable.dev/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       elemcopy-text-copy-button-for-elementor
 * Domain Path:       /languages
 * Requires Plugins:  elementor
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Currently plugin version.
 */
define( 'PIO_ELEMCOPY_VERSION', '1.0.2' );

define( 'PIO_ELEMCOPY_PLUGIN_SLUG', plugin_basename( __FILE__ ) );

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-pio-elemcopy-activator.php
 */
function pio_elemcopy_button_activate() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-pio-elemcopy-activator.php';
	Pio_Elemcopy_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-pio-elemcopy-deactivator.php
 */
function pio_elemcopy_button_deactivate() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-pio-elemcopy-deactivator.php';
	Pio_Elemcopy_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'pio_elemcopy_button_activate' );
register_deactivation_hook( __FILE__, 'pio_elemcopy_button_deactivate' );

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path( __FILE__ ) . 'includes/class-pio-elemcopy.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function pio_elemcopy_button_run() {
	if ( ! defined( 'ELEMCOPY_PRO_VERSION' ) ) {
		$plugin = new Pio_Elemcopy();
		$plugin->run();
	}
}
pio_elemcopy_button_run();
