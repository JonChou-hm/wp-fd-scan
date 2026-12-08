<?php
/**
 * Wires the plugin into WordPress and WooCommerce.
 *
 * @package Super5_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the hooks.
 */
final class Super5_Side_Cart_Plugin {

	/**
	 * Adds the plugin's hooks. Runs once, when the main file loads.
	 */
	public static function init(): void {
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_compatibility' ) );
		add_action( 'after_setup_theme', array( __CLASS__, 'boot' ), 99 );

		// The free-shipping minimum is cached; forget it whenever shipping settings change.
		$clear = array( 'Super5_Side_Cart_Cart', 'clear_free_shipping_cache' );
		add_action( 'woocommerce_update_options_shipping', $clear );
		add_action( 'woocommerce_shipping_zone_method_added', $clear );
		add_action( 'woocommerce_shipping_zone_method_deleted', $clear );
		add_action( 'woocommerce_shipping_zone_method_status_toggled', $clear );
		add_action( 'woocommerce_delete_shipping_zone', $clear );
		add_action( 'added_option', array( 'Super5_Side_Cart_Cart', 'maybe_clear_on_option' ) );
		add_action( 'updated_option', array( 'Super5_Side_Cart_Cart', 'maybe_clear_on_option' ) );

		add_action( 'plugins_loaded', array( __CLASS__, 'load_admin' ) );
	}

	/**
	 * Adds the settings screen once plugins have loaded, and only with WooCommerce active
	 * (WordPress 6.4 does not enforce "Requires Plugins" yet).
	 */
	public static function load_admin(): void {
		if ( is_admin() && function_exists( 'WC' ) ) {
			Super5_Side_Cart_Admin::init();
		}
	}

	/**
	 * Declares support for WooCommerce's order tables (HPOS) and the Cart and Checkout blocks.
	 */
	public static function declare_compatibility(): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SUPER5_SIDE_CART_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SUPER5_SIDE_CART_FILE, true );
		}
	}

	/**
	 * Whether the active theme already ships the Super5 side cart (the theme version this
	 * plugin grew from). Then the plugin stays out of the front end, so the two never clash.
	 *
	 * @return bool
	 */
	public static function theme_has_side_cart(): bool {
		/**
		 * Filters whether the theme already has its own Super5 side cart.
		 *
		 * @param bool $has Whether the theme defines s5_mc_enabled().
		 */
		return (bool) apply_filters( 'super5_side_cart_theme_conflict', function_exists( 's5_mc_enabled' ) );
	}

	/**
	 * Starts the front end, after the theme has loaded (so the check above can see it).
	 */
	public static function boot(): void {
		if ( ! function_exists( 'WC' ) || self::theme_has_side_cart() ) {
			return;
		}
		Super5_Side_Cart_Frontend::init();
		Super5_Side_Cart_Ajax::init();
	}
}
