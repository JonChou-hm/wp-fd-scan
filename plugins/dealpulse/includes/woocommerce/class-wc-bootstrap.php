<?php
/**
 * WooCommerce integration bootstrap.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads WC modules when WooCommerce is active.
 */
class WPEXT_Dealpulse_WC_Bootstrap {

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		require_once WPEXT_DEALPULSE_PATH . 'includes/woocommerce/class-discount-module.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/woocommerce/class-inventory-module.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/woocommerce/class-inventory-stock-bridge.php';

		require_once WPEXT_DEALPULSE_PATH . 'includes/woocommerce/class-product-deal-meta.php';

		WPEXT_Dealpulse_Product_Deal_Meta::init();
		WPEXT_Dealpulse_Discount_Module::init();
		WPEXT_Dealpulse_Inventory_Module::init();
		WPEXT_Dealpulse_Inventory_Stock_Bridge::init();
	}
}
