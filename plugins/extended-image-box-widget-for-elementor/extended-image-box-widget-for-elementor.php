<?php
/**
 * Plugin Name: Extended Image Box Widget for Elementor
 * Plugin URI: https://github.com/ajaykasam1/Image-Box-Widget-for-Elementor
 * Description: Enhanced Image Box widget for Elementor with title position control, optional description, independent links, and button customization.
 * Version: 1.1.0
 * Author: Ajay Kumar
 * Author URI: https://github.com/ajaykasam1/
 * Text Domain: extended-image-box-widget-for-elementor
 * Requires at least: 5.8
 * Tested up to: 6.9
 * Requires Plugins: elementor
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */


namespace EIBWE\ExtendedImageBox;


if ( ! defined( 'ABSPATH' ) ) {
    exit;
}



/**
 * Enqueue styles
 */
function eibwe_register_styles() {
    wp_register_style(
        'eibwe-style',
        plugins_url( 'assets/css/image-box-extended.css', __FILE__ ),
        array(),
        '1.0.0'
    );
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\eibwe_register_styles' );

/**
 * Register Elementor widget
 */
function eibwe_register_widget( $widgets_manager ) {

    if ( ! did_action( 'elementor/loaded' ) ) {
        return;
    }

    require_once __DIR__ . '/includes/widget-image-box-extended.php';

    $widgets_manager->register(
        new \EIBWE\ExtendedImageBox\Widget_Image_Box_Extended()
    );
}
add_action( 'elementor/widgets/register', __NAMESPACE__ . '\\eibwe_register_widget' );
