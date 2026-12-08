<?php
/**
 * WooCommerce feature compatibility declarations.
 *
 * @package AppWizards\OrdersToGoogleSheets
 */

namespace AppWizards\OrdersToGoogleSheets;

defined( 'ABSPATH' ) || exit;

/**
 * Declares HPOS and Cart/Checkout Blocks compatibility.
 */
class Compat {

	/**
	 * Runs on before_woocommerce_init.
	 */
	public static function declare() {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', OTGS_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', OTGS_FILE, true );
	}

	/**
	 * Whether WooCommerce is active and new enough.
	 *
	 * @return bool
	 */
	public static function woocommerce_ok() {
		return class_exists( 'WooCommerce' )
			&& defined( 'WC_VERSION' )
			&& version_compare( WC_VERSION, '9.0', '>=' );
	}

	/**
	 * Admin notice when WooCommerce is missing or too old.
	 */
	public static function missing_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			sprintf(
				/* translators: 1: plugin name, 2: minimum WooCommerce version */
				esc_html__( '%1$s requires WooCommerce %2$s or newer to be installed and active.', 'app-wizards-order-sync' ),
				'<strong>App Wizards Order Sync for Google Sheets and WooCommerce</strong>',
				'9.0'
			)
		);
	}
}
