<?php
/**
 * Plugin Name:          MenoBridge for WooCommerce
 * Description:          Adds the MenoBridge menopause chat to your shop. It suggests your own products, with Add to basket.
 * Version:              1.2.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               MenoBridge
 * Author URI:           https://www.men0bridge.com/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          menobridge-for-woocommerce
 * Domain Path:          /languages
 * WC requires at least: 8.8
 * WC tested up to:      11.3
 *
 * @package MenoBridge_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/constants.php';
require_once __DIR__ . '/includes/class-connection.php';
require_once __DIR__ . '/includes/class-settings-page.php';
require_once __DIR__ . '/includes/class-storefront.php';
require_once __DIR__ . '/includes/class-store-api.php';
require_once __DIR__ . '/includes/class-order-marker.php';

/* HPOS and the block cart and checkout: the plugin reads no order table and only adds one line meta. */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MENOBRIDGE_WC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MENOBRIDGE_WC_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'MenoBridge_WC_Connection', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MenoBridge_WC_Connection', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		MenoBridge_WC_Connection::boot();
		MenoBridge_WC_Settings_Page::boot();
		MenoBridge_WC_Storefront::boot();
		MenoBridge_WC_Store_Api::boot();
		MenoBridge_WC_Order_Marker::boot();
	}
);
