<?php
/**
 * Plugin Name:       B2BKit - Advanced Wholesale Suit
 * Description:       A complete B2B Commerce Operating System for WooCommerce.
 * Version:           1.1.3
 * Author:            DominoPress
 * Author URI:        https://dominopress.com
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       b2bkit-advanced-wholesale-suite-by-dominopress
 * Domain Path:       /languages
 * Requires at least: 5.0
 * Requires PHP:      7.2
 * WC requires at least: 5.0
 * WC tested up to:   10.6
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Define plugin constants.
define( 'B2BKIT_VERSION', '1.1.3' );
define( 'B2BKIT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'B2BKIT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'B2BKIT_PLUGIN_FILE', __FILE__ );

// Declare WooCommerce HPOS compatibility
add_action( 'before_woocommerce_init', function() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

// Require the autoloader.
require_once B2BKIT_PLUGIN_DIR . 'includes/Core/Autoloader.php';
\B2BKit\Core\Autoloader::register();

/**
 * Activate the plugin.
 */
function activate_b2bkit() {
	require_once B2BKIT_PLUGIN_DIR . 'includes/Core/Activator.php';
	\B2BKit\Core\Activator::activate();
}

/**
 * Deactivate the plugin.
 */
function deactivate_b2bkit() {
	require_once B2BKIT_PLUGIN_DIR . 'includes/Core/Deactivator.php';
	\B2BKit\Core\Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'activate_b2bkit' );
register_deactivation_hook( __FILE__, 'deactivate_b2bkit' );

/**
 * Begins execution of the plugin.
 */
function run_b2bkit() {
	$plugin = new \B2BKit\Core\Plugin();
	$plugin->run();
}

// Ensure WooCommerce is active before fully loading.
add_action( 'plugins_loaded', function() {
	if ( class_exists( 'WooCommerce' ) ) {
		run_b2bkit();
	} else {
		add_action( 'admin_notices', function() {
			echo '<div class="error"><p><strong>B2BKit</strong> requires WooCommerce to be installed and active.</p></div>';
		});
	}
} );
