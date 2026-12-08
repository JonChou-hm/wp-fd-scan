<?php
/**
 * Plugin Name:       FlowAtlas UK Order Map
 * Plugin URI:        https://flowatlas.co.uk/about?src=woo_plugin
 * Description:       Zero-PII UK order postcode heatmap, ONS Census 2021 Lookalike Ad Postcodes, and Pop-up Store Location Finder for WooCommerce and WordPress. All features are free.
 * Version:           1.2.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            FlowAtlas UK
 * Author URI:        https://flowatlas.co.uk
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       flowatlas-uk-order-map
 * WC requires at least: 7.0
 * WC tested up to:   9.4
 *
 * @package FlowAtlas_UK_Order_Map
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FLOWUKOR_VERSION', '1.2.0' );
define( 'FLOWUKOR_PLUGIN_FILE', __FILE__ );
define( 'FLOWUKOR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FLOWUKOR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'FLOWUKOR_COMMERCE_API_BASE', 'https://shopify.siteflow.vip' );
define( 'FLOWUKOR_SITE_URL', 'https://flowatlas.co.uk' );

require_once FLOWUKOR_PLUGIN_DIR . 'includes/class-flowukor-activator.php';
require_once FLOWUKOR_PLUGIN_DIR . 'includes/class-flowukor-uk-postcode.php';
require_once FLOWUKOR_PLUGIN_DIR . 'includes/class-flowukor-order-aggregator.php';
require_once FLOWUKOR_PLUGIN_DIR . 'includes/class-flowukor-api-client.php';
require_once FLOWUKOR_PLUGIN_DIR . 'includes/class-flowukor-ajax-controller.php';
require_once FLOWUKOR_PLUGIN_DIR . 'includes/class-flowukor-admin-page.php';

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				__FILE__,
				true
			);
		}
	}
);

/**
 * Activation hook: create zero-PII local tables and default options.
 */
register_activation_hook( __FILE__, array( 'Flowukor_Activator', 'activate' ) );

/**
 * Check whether WooCommerce is active.
 *
 * @return bool
 */
function flowukor_is_woocommerce_active() {
	return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_orders' );
}

/**
 * Compliance disclaimer shown next to every score.
 *
 * @return string
 */
function flowukor_disclaimer() {
	return __( 'Scores are reference retail signals, not professional footfall surveys.', 'flowatlas-uk-order-map' );
}

/**
 * Create or update the local tables after activation, upgrades and on each site of a network.
 */
add_action( 'admin_init', array( 'Flowukor_Activator', 'maybe_upgrade' ) );

/**
 * Bootstrap admin page and AJAX controller.
 * Works gracefully even when WooCommerce is not active (Demo Mode + Pop-up Finder).
 */
add_action(
	'plugins_loaded',
	function () {
		$api_client      = new Flowukor_Api_Client();
		$aggregator      = new Flowukor_Order_Aggregator();
		$ajax_controller = new Flowukor_Ajax_Controller( $aggregator, $api_client );
		$admin_page      = new Flowukor_Admin_Page( $api_client );

		$ajax_controller->register_hooks();
		$admin_page->register_hooks();
	}
);
