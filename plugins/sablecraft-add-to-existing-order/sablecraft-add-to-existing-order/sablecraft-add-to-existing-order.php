<?php
/**
 * Plugin Name:          Sablecraft Add to Existing Order for WooCommerce
 * Plugin URI:           https://sablecraft.co.uk/plugins/add-to-existing-order/
 * Description:          Lets customers add a new order to one they placed earlier that hasn't shipped yet, so both go out in one parcel. Adds an "Add to existing order" shipping option for WooCommerce.
 * Version:              1.2.1
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 * Author:               Sablecraft
 * Author URI:           https://sablecraft.co.uk
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          sablecraft-add-to-existing-order
 * Domain Path:          /languages
 *
 * @package Sablecraft_Add_To_Existing_Order
 */

defined( 'ABSPATH' ) || exit;

define( 'SABLECRAFT_ATEO_VERSION', '1.2.1' );
define( 'SABLECRAFT_ATEO_FILE', __FILE__ );
define( 'SABLECRAFT_ATEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'SABLECRAFT_ATEO_URL', plugin_dir_url( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', 'sablecraft_ateo_missing_woocommerce_notice' );
			return;
		}
		require_once SABLECRAFT_ATEO_DIR . 'includes/class-sablecraft-ateo.php';
		require_once SABLECRAFT_ATEO_DIR . 'includes/class-sablecraft-ateo-admin.php';
		Sablecraft_ATEO::init();
		Sablecraft_ATEO_Admin::init();
	},
	20
);

add_action(
	'woocommerce_shipping_init',
	static function () {
		require_once SABLECRAFT_ATEO_DIR . 'includes/class-sablecraft-ateo-shipping-method.php';
	}
);

add_filter(
	'woocommerce_shipping_methods',
	static function ( $methods ) {
		$methods['add_to_existing_order'] = 'Sablecraft_ATEO_Shipping_Method';
		return $methods;
	}
);

/**
 * Shown when WooCommerce isn't active.
 */
function sablecraft_ateo_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	// Plugins screen only: this is where the problem gets fixed, so there is no need to show it anywhere else.
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'plugins' !== $screen->id ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'Sablecraft Add to Existing Order needs WooCommerce to be installed and active.', 'sablecraft-add-to-existing-order' ) . '</p></div>';
}
