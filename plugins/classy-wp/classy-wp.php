<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * . This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              http://classy.org
 * @since             1.0.0
 * @package           Classy_WP
 *
 * @wordpress-plugin
 * Plugin Name:       Classy WP
 * Plugin URI:        https://support.classy.org/s/article/add-an-embedded-donation-form-to-wordpress
 * Description:       Classy Provides World-Class Online And Mobile Fundraising Software For Nonprofits. Trusted By More Than 4,000 Of The World's Top Nonprofits. Get Started Now! International Fundraising. Crowdfunding. Custom Donation Site. Donor Management.
 * Version:           1.0.0
 * Author:            Classy.org
 * Author URI:        http://classy.org/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       classy-wp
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
define( 'CLASSY_WP_VERSION', '1.0.0' );


/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path( __FILE__ ) . 'includes/class-classy-wp.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function classy_wp_run() {

	$plugin = new Classy_WP();
	$plugin->run();

}
classy_wp_run();
