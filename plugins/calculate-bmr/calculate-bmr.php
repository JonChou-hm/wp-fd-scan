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
 * @package           Calculate_Bmr
 *
 * @wordpress-plugin
 * Plugin Name:       Calculate BMR and BMI
 * Plugin URI:        https://www.calculator.io/bmr-calculator/
 * Description:       This is a Plugin for Calculating BMR And BMI.
 * Version:           1.6.1
 * Requires PHP: 7.0
 * Author:            BMR Calculator
 * Author URI:        https://www.calculator.io/bmr-calculator/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       calculate-bmr
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer
 * Rename this for your plugin and update it as you release new versions.
 */
define( 'CALCULATE_BMR_VERSION', '1.6.1' );

//desine plugin url
define( 'CALCULATE_BMR_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-calculate-bmr-activator.php
 */
function calculate_bmr_activate() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-calculate-bmr-activator.php';
	//Calculate_Bmr_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-calculate-bmr-deactivator.php
 */
function calculate_bmr_deactivate() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-calculate-bmr-deactivator.php';
	//Calculate_Bmr_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'calculate_bmr_activate' );
register_deactivation_hook( __FILE__, 'calculate_bmr_deactivate' );

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path( __FILE__ ) . 'includes/class-calculate-bmr.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/review-notice.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function calculate_bmr_run() {

	$plugin = new Calculate_Bmr();
	$plugin->run();

}
calculate_bmr_run();


//Register constants

function calculate_bmr_shortcode(){
	ob_start();
    include plugin_dir_path(__FILE__)."/public/partials/calculate-bmr-public-display.php";
    $content = ob_get_contents();
    ob_end_clean();
	return $content;
}
add_shortcode('bmr_shortcode', 'calculate_bmr_shortcode');

function calculate_bmr_bmi_shortcode(){	
	
	ob_start();
    include plugin_dir_path(__FILE__)."/public/partials/calculate-bmi-public-display.php";
    $content = ob_get_contents();
    ob_end_clean();
	return $content;
}
add_shortcode('bmi_shortcode', 'calculate_bmr_bmi_shortcode');


/**
 * Gutenberg blocks: one per calculator. Same markup as the shortcodes.
 */
function calculate_bmr_register_blocks() {
	if ( ! function_exists( 'register_block_type' ) ) {
		return; // WordPress < 5.0: the shortcodes still work.
	}
	wp_register_style( 'bmr-css-file', plugin_dir_url( __FILE__ ) . 'public/css/calculate-bmr-public.css', array(), CALCULATE_BMR_VERSION );
	wp_register_style( 'bmi-css-file', plugin_dir_url( __FILE__ ) . 'public/css/calculate-bmi-public.css', array(), CALCULATE_BMR_VERSION );
	register_block_type(
		__DIR__ . '/blocks/bmr-calculator',
		array(
			'render_callback' => function () {
				return calculate_bmr_shortcode();
			},
		)
	);
	register_block_type(
		__DIR__ . '/blocks/bmi-calculator',
		array(
			'render_callback' => function () {
				return calculate_bmr_bmi_shortcode();
			},
		)
	);
	wp_set_script_translations( 'calculate-bmr-bmr-calculator-editor-script', 'calculate-bmr' );
	wp_set_script_translations( 'calculate-bmr-bmi-calculator-editor-script', 'calculate-bmr' );
}
add_action( 'init', 'calculate_bmr_register_blocks' );
