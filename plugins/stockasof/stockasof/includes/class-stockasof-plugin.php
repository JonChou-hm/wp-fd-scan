<?php
/**
 * Wires the plugin into WordPress and WooCommerce.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Boot: hooks for recording, the daily check and the admin pages.
 */
class StockAsOf_Plugin {

	/**
	 * Tells WooCommerce that StockAsOf works with its order tables (HPOS) and its cost of goods.
	 */
	public static function declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', STOCKASOF_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cost_of_goods_sold', STOCKASOF_FILE, true );
		}
	}

	/**
	 * Starts everything once WooCommerce is loaded.
	 */
	public static function boot() {
		if ( ! function_exists( 'wc_get_product' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'needs_woocommerce' ) );
			return;
		}
		StockAsOf_Installer::maybe_upgrade();
		StockAsOf_Recorder::hooks();
		StockAsOf_Scheduler::hooks();
		if ( is_admin() ) {
			StockAsOf_Admin::hooks();
		}
		/**
		 * Fires when StockAsOf has started, for add-ons.
		 */
		do_action( 'stockasof_loaded' );
	}

	/**
	 * A notice for when WooCommerce is not active.
	 */
	public static function needs_woocommerce() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'StockAsOf needs WooCommerce. Activate WooCommerce to record your stock.', 'stockasof' ) . '</p></div>';
	}
}
