<?php
/**
 * Plugin Name:          Peg FX
 * Plugin URI:           https://pegfx.fyi
 * Description:          Shows and charges prices in the visitor's local currency, chosen by location or a switcher, at an exchange rate you set.
 * Version:              0.2.0
 * Requires at least:    6.7
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * Author:               Peg FX
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          pegfx
 * WC requires at least: 9.8
 * WC tested up to:      11.2
 *
 * @package PegFX
 */

defined( 'ABSPATH' ) || exit;

define( 'PEGFX_VERSION', '0.2.0' );
define( 'PEGFX_FILE', __FILE__ );
define( 'PEGFX_DIR', plugin_dir_path( __FILE__ ) );
define( 'PEGFX_URL', plugin_dir_url( __FILE__ ) );

require_once PEGFX_DIR . 'src/class-autoloader.php';
\PegFX\Autoloader::register( PEGFX_DIR . 'src' );

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PEGFX_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PEGFX_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( \PegFX\Plugin::class, 'boot' ) );
