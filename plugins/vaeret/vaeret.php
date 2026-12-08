<?php
/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://profiles.wordpress.org/avivvaeret/
 * @since             1.0.0
 * @package           Været
 *
 * @wordpress-plugin
 * Plugin Name:       Været
 * Plugin URI:        https://www.vaeret1.com/widgets
 * Description:       Beautiful Norwegian weather forecasting widget
 * Version:           2.0.0
 * Requires at least: 4.0
 * Requires PHP:      5.6
 * Author:            avivvaeret
 * Author URI:        https://profiles.wordpress.org/avivvaeret/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       vaeret
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define('VAERET_VERSION', '2.0.0');

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-vaeret-activator.php
 */
function activate_vaeret()
{
    require_once plugin_dir_path(__FILE__) . 'includes/class-vaeret-activator.php';
    Vaeret_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-vaeret-deactivator.php
 */
function deactivate_vaeret()
{
    require_once plugin_dir_path(__FILE__) . 'includes/class-vaeret-deactivator.php';
    Vaeret_Deactivator::deactivate();
}

register_activation_hook(__FILE__, 'activate_vaeret');
register_deactivation_hook(__FILE__, 'deactivate_vaeret');

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path(__FILE__) . 'includes/class-vaeret.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function run_vaeret()
{

    $plugin = new Vaeret();
    $plugin->run();

}

run_vaeret();

/**
 * Shared renderer, shortcode, block, classic widget and admin page.
 */
require_once plugin_dir_path(__FILE__) . 'includes/vaeret-render.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-vaeret-widget.php';
require_once plugin_dir_path(__FILE__) . 'includes/vaeret-admin-page.php';

/**
 * Translations.
 */
function vaeret_load_textdomain() {
	load_plugin_textdomain( 'vaeret', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );
}
add_action( 'plugins_loaded', 'vaeret_load_textdomain' );
