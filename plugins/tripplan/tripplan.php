<?php
/**
 * TripPlan.com Plugin for WordPress
 *
 * @package   TripPlan
 * @author    TripPlan.com
 * @license   GPL-3.0+
 * @link      https://tripplan.com
 *
 * @wordpress-plugin
 * Plugin Name:       TripPlan
 * Plugin URI:        https://tripplan.com
 * Description:       Embed trip calculators on your site to enhance your travel-related content and offer added value to your visitors.
 * Version:           2.1.1
 * Author:            checklistcom
 * Author URI:        https://tripplan.com
 * Text Domain:       tripplan
 * License:           GPL-3.0+
 * License URI:       http://www.gnu.org/licenses/gpl-3.0.txt
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

// Define plugin constants
define('TRIPPLAN_VERSION', '2.1.1');
define('TRIPPLAN_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('TRIPPLAN_PLUGIN_URL', plugin_dir_url(__FILE__));
define('TRIPPLAN_WEBSITE_URL', 'https://tripplan.com');
define('TRIPPLAN_API_URL', 'https://app.tripplan.com/api/calculators');
define('TRIPPLAN_APP', 'https://app.tripplan.com');
define('TRIPPLAN_CALCULATORS_URL', 'https://tripplan.com/');

/**
 * The code that runs during plugin activation.
 */
function activate_tripplan() {
    require_once TRIPPLAN_PLUGIN_DIR . 'includes/class-tripplan-activator.php';
    TripPlan_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 */
function deactivate_tripplan() {
    require_once TRIPPLAN_PLUGIN_DIR . 'includes/class-tripplan-deactivator.php';
    TripPlan_Deactivator::deactivate();
}

register_activation_hook(__FILE__, 'activate_tripplan');
register_deactivation_hook(__FILE__, 'deactivate_tripplan');

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require TRIPPLAN_PLUGIN_DIR . 'includes/class-tripplan.php';

/**
 * Begins execution of the plugin.
 */
function run_tripplan() {
    $plugin = new TripPlan();
    $plugin->run();
}
run_tripplan();
