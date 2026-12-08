<?php
/**
 * Plugin Name: ProdScribe AI – Product Descriptions for WooCommerce
 * Description: Generates product descriptions using AI for WooCommerce products.
 * Version: 1.2.0
 * Author: Shubham Gate
 * Text Domain: prodscribe-ai-for-woocommerce
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 6.9
 * Requires Plugins: woocommerce
 */

use Automattic\WooCommerce\Utilities\FeaturesUtil;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Define plugin constants.
define( 'PRODSCRIBE_AI_VERSION', '1.2.0' );
define( 'PRODSCRIBE_AI_PATH', plugin_dir_path( __FILE__ ) );
define( 'PRODSCRIBE_AI_URL', plugin_dir_url( __FILE__ ) );

// Autoloader for includes.
spl_autoload_register( function ( $class ) {
	$prefix = 'ProdScribe_AI\\';
	$base_dir = PRODSCRIBE_AI_PATH . 'includes/';

	$len = strlen( $prefix );
	if ( strncmp( $prefix, $class, $len ) !== 0 ) {
		return;
	}

	$relative_class = substr( $class, $len );
	$file = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

	if ( file_exists( $file ) ) {
		require $file;
	}
});


add_action( 'before_woocommerce_init', function () {
	if ( class_exists( FeaturesUtil::class ) ) {

		// High-Performance Order Storage (HPOS)
		FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			__FILE__,
			true
		);

		// Cart & Checkout Blocks
		FeaturesUtil::declare_compatibility(
			'cart_checkout_blocks',
			__FILE__,
			true
		);
	}
} );

// Initialize the plugin.
function ProdScribe_AI_run_prodscribe_ai() {
	$plugin = new \ProdScribe_AI\Core\Plugin();
	$plugin->run();
}
ProdScribe_AI_run_prodscribe_ai();
