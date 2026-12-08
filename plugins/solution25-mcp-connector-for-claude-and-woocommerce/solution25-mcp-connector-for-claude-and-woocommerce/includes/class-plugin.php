<?php
/**
 * Starts the plugin once WordPress and WooCommerce are loaded.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/**
	 * Hooks the plugin into WordPress.
	 */
	public static function boot(): void {
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );
		add_action( 'plugins_loaded', array( self::class, 'init' ) );
		register_activation_hook( S25_AIC_FILE, array( Connections::class, 'clear_uninstalled' ) );
		Key_User::register();
	}

	/**
	 * Tells WooCommerce the plugin works with High-Performance Order Storage
	 * and the cart and checkout blocks. The plugin never reads order tables
	 * itself and adds nothing to the storefront; the gateway uses the REST API.
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', S25_AIC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', S25_AIC_FILE, true );
		}
	}

	/**
	 * Narrows the REST API for key users and registers the admin page when
	 * WooCommerce is active.
	 */
	public static function init(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		Rest_Guard::register();
		Stored_Texts::register();

		if ( is_admin() ) {
			Admin_Page::register();
		}
	}
}
