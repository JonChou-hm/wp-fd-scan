<?php
/**
 * Plugin Name:          Category Accordion for WooCommerce
 * Plugin URI:           https://www.themepoints.com/woo-accordion
 * Description:          Display WooCommerce product categories and subcategories as an accessible expand/collapse accordion with a block, shortcode or widget.
 * Version:              2.0.0
 * Requires at least:    5.8
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 7.0
 * Author:               Themepoints
 * Author URI:           https://themepoints.com
 * License:              GPL v2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          category-accordion-for-woocommerce
 *
 * @package CategoryAccordionForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TPCAFW_VERSION', '2.0.0' );
define( 'TPCAFW_FILE', __FILE__ );
define( 'TPCAFW_DIR', plugin_dir_path( __FILE__ ) );
define( 'TPCAFW_URL', plugin_dir_url( __FILE__ ) );

// Declare compatibility with WooCommerce HPOS and the Cart/Checkout blocks.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TPCAFW_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', TPCAFW_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', 'tpcafw_bootstrap' );

/**
 * Load the plugin once WooCommerce is available.
 */
function tpcafw_bootstrap() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'tpcafw_missing_woocommerce_notice' );
		return;
	}

	require_once TPCAFW_DIR . 'includes/class-tpcafw-options.php';
	require_once TPCAFW_DIR . 'includes/class-tpcafw-tree.php';
	require_once TPCAFW_DIR . 'includes/class-tpcafw-renderer.php';
	require_once TPCAFW_DIR . 'includes/class-tpcafw-widget.php';
	require_once TPCAFW_DIR . 'includes/class-tpcafw-block.php';
	require_once TPCAFW_DIR . 'includes/class-tpcafw-settings.php';

	Tpcafw_Tree::init();
	Tpcafw_Block::init();
	Tpcafw_Settings::init();

	add_action(
		'widgets_init',
		function () {
			register_widget( 'Tpcafw_Category_Accordion_Widget' );
		}
	);
}

/**
 * Admin notice shown when WooCommerce is not active.
 */
function tpcafw_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Category Accordion for WooCommerce requires WooCommerce to be installed and activated.', 'category-accordion-for-woocommerce' ) . '</p></div>';
}
