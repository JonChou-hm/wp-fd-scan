<?php
/**
 * WooCommerce feature compatibility.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Declares support for HPOS and the Cart and Checkout blocks.
 *
 * The plugin never reads or writes order data, so HPOS support needs no extra code.
 * Prices and validation run through WC_Cart and Store API hooks, which the blocks use.
 */
final class Compatibility {

	/**
	 * Declares compatibility. Hooked to before_woocommerce_init.
	 *
	 * @param string $plugin_file Main plugin file.
	 * @return void
	 */
	public static function declare( string $plugin_file ): void {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', $plugin_file, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', $plugin_file, true );
	}
}
