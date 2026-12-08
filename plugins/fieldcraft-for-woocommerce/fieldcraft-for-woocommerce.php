<?php
/*
Plugin Name: WPC FieldCraft - Checkout Field Editor for WooCommerce
Plugin URI: https://wpclever.net/
Description: Edit WooCommerce checkout fields: add, remove, reorder, conditional logic, dynamic pricing, custom sections & drag-and-drop builder.
Author: WPClever
Author URI: https://wpclever.net
Text Domain: fieldcraft-for-woocommerce
Domain Path: /languages/
Requires Plugins: woocommerce
Version: 1.1.0
Requires at least: 5.9
WC requires at least: 3.0
WC tested up to: 11.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) || exit;

! defined( 'WPCCF_VERSION' ) && define( 'WPCCF_VERSION', '1.1.0' );
! defined( 'WPCCF_FILE' ) && define( 'WPCCF_FILE', __FILE__ );
! defined( 'WPCCF_URI' ) && define( 'WPCCF_URI', plugin_dir_url( __FILE__ ) );
! defined( 'WPCCF_DIR' ) && define( 'WPCCF_DIR', plugin_dir_path( __FILE__ ) );

// WPC Core
require_once __DIR__ . '/includes/wpc-core/wpc-core.php';
wpc_core_register( [
	'file'    => __FILE__,
	'version' => WPCCF_VERSION,
	'prefix'  => 'wpccf',
] );

if ( ! function_exists( 'wpccf_init' ) ) {
	add_action( 'plugins_loaded', 'wpccf_init', 11 );

	function wpccf_init() {
		if ( ! function_exists( 'WC' ) || ! version_compare( WC()->version, '3.0', '>=' ) ) {
			return null;
		}

		require_once 'includes/class-helper.php';
		require_once 'includes/class-conditions.php';
		require_once 'includes/class-pricing.php';
		require_once 'includes/class-export-import.php';
		require_once 'includes/class-frontend.php';
		require_once 'includes/class-block-checkout.php';
		require_once 'includes/class-backend.php';

		// Instantiate all classes
		Wpccf_Helper::instance();
		Wpccf_Conditions::instance();
		Wpccf_Pricing::instance();
		Wpccf_Export_Import::instance();
		Wpccf_Frontend::instance();
		Wpccf_Backend::instance();

		// Register Block Checkout fields when Block checkout is active
		if ( Wpccf_Block_Checkout::is_block_checkout() ) {
			Wpccf_Block_Checkout::instance();
		}
	}
}

// Install default fields on activation
register_activation_hook( __FILE__, 'wpccf_activate' );

if ( ! function_exists( 'wpccf_activate' ) ) {
	function wpccf_activate() {
		require_once 'includes/class-helper.php';
		Wpccf_Helper::install_defaults();
	}
}
