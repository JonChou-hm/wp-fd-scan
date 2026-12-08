<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://wildrobot.no
 * @since             1.0.0
 * @package           Wildrobot
 *
 * @wordpress-plugin
 * Plugin Name:       Wildrobot
 * Plugin URI:        https://wildrobot.no
 * Description:       Freight for Woocommerce
 * Version:           1.4.11
 * Requires at least: 5.1
 * Requires PHP:	  7.4
 * Author:            Robertosnap
 * Author URI:        https://www.robertosnap.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       wildrobot
 * Domain Path:       /languages
 * Requires Plugins: woocommerce
 */

// If this file is called directly, abort.
if (!defined("WPINC")) {
    die();
}

// Load constants first (defines WILDROBOT_VERSION, WILDROBOT_ENV, WILDROBOT_BACKEND_URL, etc.)
require_once plugin_dir_path(__FILE__) . "includes/constants.php";

// Load options functions
require_once plugin_dir_path(__FILE__) . "includes/options.php";

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-wildrobot-activator.php
 */
function wildrobot_activate_wildrobot()
{
    require_once plugin_dir_path(__FILE__) . "includes/activator.php";
    Wildrobot_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-wildrobot-deactivator.php
 */
function wildrobot_deactivate_wildrobot()
{
    require_once plugin_dir_path(__FILE__) . "includes/deactivator.php";
    Wildrobot_Deactivator::deactivate();
}

register_activation_hook(__FILE__, "wildrobot_activate_wildrobot");
register_deactivation_hook(__FILE__, "wildrobot_deactivate_wildrobot");

// Load dependencies after WooCommerce
add_action("plugins_loaded", "wildrobot_load_wildrobot_dependencies", 20);

function wildrobot_load_wildrobot_dependencies()
{
    /**
     * The core plugin class that is used to define internationalization,
     * admin-specific hooks, and public-facing site hooks.
     */
    require plugin_dir_path(__FILE__) . "includes/wildrobot.php";

    /**
     * Begins execution of the plugin.
     *
     * Since everything within the plugin is registered via hooks,
     * then kicking off the plugin from this point in the file does
     * not affect the page life cycle.
     *
     * @since    1.0.0
     */
    function run_wildrobot()
    {
        $plugin = new Wildrobot();
        $plugin->run();
    }
    run_wildrobot();
}
