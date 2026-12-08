<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * and defines a function that starts the plugin.
 *
 * @link              http://southcorner.io/
 * @since             1.0.0
 * @package           Reservations
 *
 * @wordpress-plugin
 * Plugin Name:       Guestofy
 * Plugin URI:        https://guestofy.com/
 * Description:       A revolutionary reservation plugin for restaurants, theaters, opera etc.
 * Version:           2.2.4
 * Author:            Diginomy
 * Author URI:        https://diginomy.de/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       reservations
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define( 'GUESTOFY_VERSION', '2.2.4' );

define( 'GUESTOFY_ASSETS_DIR', plugin_dir_url( __FILE__ ) . 'assets/' );

require_once plugin_dir_path( __FILE__ ) . 'vendor/autoload.php';

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-plugin-name-activator.php
 */
function activate_reservations()
{
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-guestofy-install.php';
    Guestofy_Install::install();
}

register_activation_hook( __FILE__, 'activate_reservations' );

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path( __FILE__ ) . 'includes/class-guestofy.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function run_reservations()
{

    $plugin = new Guestofy();
    $plugin->run();

}
run_reservations();

if ( ! function_exists( 'g_fs' ) ) {
    // Create a helper function for easy SDK access.
    function g_fs() {
        global $g_fs;

        if ( ! isset( $g_fs ) ) {
            // Include Freemius SDK.
            require_once dirname(__FILE__) . '/freemius/start.php';

            $g_fs = fs_dynamic_init( array(
                'id'                  => '9429',
                'slug'                => 'guestofy-restaurant-reservations',
                'premium_slug'        => 'guestofy-basic',
                'type'                => 'plugin',
                'public_key'          => 'pk_8062dd93fb7173d6ac4286dad5799',
                'is_premium'          => false,
                'has_addons'          => true,
                'has_paid_plans'      => false,
                'menu'                => array(
                    'slug'           => 'rv-dashboard',
                    'contact'        => false,
                    'support'        => false,
                ),
            ) );
        }

        return $g_fs;
    }

    // Init Freemius.
    g_fs();
    // Signal that SDK was initiated.
    do_action( 'g_fs_loaded' );
}