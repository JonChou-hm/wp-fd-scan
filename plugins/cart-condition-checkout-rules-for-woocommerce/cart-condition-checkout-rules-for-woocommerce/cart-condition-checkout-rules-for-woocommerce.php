<?php
/**
 * Plugin Name:       Cart Condition Checkout Rules for WooCommerce
 * Description:       Hide shipping methods and payment gateways, or add fees, based on cart conditions. Works with the WooCommerce Cart and Checkout blocks, classic checkout and HPOS.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            codconfirmchat
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cart-condition-checkout-rules-for-woocommerce
 * WC requires at least: 8.0
 *
 * @package CartConditionCheckoutRules
 */

defined( 'ABSPATH' ) || exit;

define( 'CARTCOCH_VERSION', '1.0.0' );
define( 'CARTCOCH_FILE', __FILE__ );
define( 'CARTCOCH_DIR', plugin_dir_path( __FILE__ ) );
define( 'CARTCOCH_URL', plugin_dir_url( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CARTCOCH_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CARTCOCH_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		require_once CARTCOCH_DIR . 'includes/class-cartcoch-rules.php';
		require_once CARTCOCH_DIR . 'includes/class-cartcoch-conditions.php';
		require_once CARTCOCH_DIR . 'includes/class-cartcoch-engine.php';
		CARTCOCH_Engine::init();
		if ( is_admin() ) {
			require_once CARTCOCH_DIR . 'includes/class-cartcoch-admin.php';
			CARTCOCH_Admin::init();
		}
	}
);
