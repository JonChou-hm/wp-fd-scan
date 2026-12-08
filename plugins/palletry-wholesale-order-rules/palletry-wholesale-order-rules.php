<?php
/**
 * Plugin Name:          Palletry Wholesale Order Rules for WooCommerce
 * Description:          Minimum order quantities and amounts by customer role, plus a wholesale discount. Built for the Cart and Checkout blocks and HPOS.
 * Version:              0.2.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Abdelrahman Mohamed
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          palletry-wholesale-order-rules
 * WC requires at least: 8.3
 * WC tested up to:     11.1
 *
 * @package WholesaleOrderRules
 */

defined( 'ABSPATH' ) || exit;

define( 'WSOR_VERSION', '0.2.0' );
define( 'WSOR_FILE', __FILE__ );

require_once __DIR__ . '/includes/autoload.php';

register_activation_hook( __FILE__, array( \WholesaleOrderRules\Integration\Activation::class, 'activate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		\WholesaleOrderRules\Integration\Compatibility::declare( WSOR_FILE );
	}
);

// Boot on init, not plugins_loaded: customer messages are translated while wiring, and WordPress 6.7+ warns when translations load before init.
add_action(
	'init',
	static function () {
		\WholesaleOrderRules\Integration\Plugin::boot( WSOR_FILE );
	},
	0
);
