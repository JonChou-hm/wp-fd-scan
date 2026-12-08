<?php
/**
 * Plugin Name: Similar Products for Elementor
 * Plugin URI: 
 * Description: Display similar products from the same subcategory on the product detail page using Elementor. 
 * Version:           	1.0.0
 * Requires at least: 	6.7
 * Requires PHP:      	7.4
 * Author:            	Khadija Har
 * Author URI:        	https://profiles.wordpress.org/khadijahr1/
 * License:           	GPLv3
 * License URI:       	https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:         similar-products-for-elementor 
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Load plugin textdomain for translations.
function similar_products_load_textdomain() {
    load_plugin_textdomain( 'similar-products-for-elementor', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );
}
add_action( 'plugins_loaded', 'similar_products_load_textdomain' );

// Register the widget.
function similar_products_elementor_register_widget( $widgets_manager ) {
    require_once( __DIR__ . '/widgets/similar-products-widget.php' );
    $widgets_manager->register( new \Similar_Products_Elementor_Widget() );
}
add_action( 'elementor/widgets/register', 'similar_products_elementor_register_widget' );


    
add_action( 'wp_enqueue_scripts', 'similar_products_enqueue_assets' );

function similar_products_enqueue_assets() {
    // Enregistrer le CSS
    wp_enqueue_style(
        'similar-products-style',
        plugin_dir_url( __FILE__ ) . 'assets/css/similar-products-widget.css',
        [],
        '1.0.0'
    );

    // Ajouter des styles dynamiques
    $dynamic_css = "
        ul.similar-products.columns-3 {
            grid-template-columns: repeat(3, 1fr);
        }
    ";
    wp_add_inline_style( 'similar-products-style', $dynamic_css );
}