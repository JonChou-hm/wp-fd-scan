<?php
/**
 * Plugin Name:          DisputeGuard
 * Plugin URI:           https://disputeguard.com/integrations/woocommerce
 * Description:          Fight WooCommerce chargebacks automatically. Syncs orders and customer activity to DisputeGuard and answers runtime evidence requests when a dispute lands.
 * Version:              1.0.1
 * Author:               DisputeGuard
 * Author URI:           https://disputeguard.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          disputeguard
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 *
 * @package DisputeGuard\WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'DISPUTEGUARD_WC_VERSION', '1.0.1' );
define( 'DISPUTEGUARD_WC_FILE', __FILE__ );
define( 'DISPUTEGUARD_WC_PATH', plugin_dir_path( __FILE__ ) );
define( 'DISPUTEGUARD_WC_URL', plugin_dir_url( __FILE__ ) );

require_once DISPUTEGUARD_WC_PATH . 'src/Autoloader.php';
\DisputeGuard\WooCommerce\Autoloader::register( 'DisputeGuard\\WooCommerce\\', DISPUTEGUARD_WC_PATH . 'src/' );

/*
 * Declare compatibility with WooCommerce features (HPOS and Cart/Checkout blocks).
 * Must run on `before_woocommerce_init`, before WooCommerce finishes loading.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DISPUTEGUARD_WC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', DISPUTEGUARD_WC_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( \DisputeGuard\WooCommerce\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \DisputeGuard\WooCommerce\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \DisputeGuard\WooCommerce\Plugin::class, 'boot' ), 20 );
