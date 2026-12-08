<?php
/**
 * Plugin Name:       Bahader Edit Order After Checkout for WooCommerce
 * Plugin URI:        https://bahaderlabs.com/edit-order
 * Description:       Let customers fix their shipping address or cancel their order for a short time after checkout, and hold the order until the window closes.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            SB IT Services
 * Author URI:        https://shahidbahader.dev
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bahader-edit-order-after-checkout-for-woocommerce
 * WC requires at least: 8.2
 * WC tested up to:   11.2
 *
 * @package Bahader_Edit_Order
 */

defined( 'ABSPATH' ) || exit;

define( 'BAHADER_OE_VERSION', '1.0.0' );
define( 'BAHADER_OE_FILE', __FILE__ );
define( 'BAHADER_OE_PATH', plugin_dir_path( __FILE__ ) );
define( 'BAHADER_OE_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare compatibility with HPOS (custom order tables) and the Cart/Checkout blocks.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BAHADER_OE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BAHADER_OE_FILE, true );
		}
	}
);

/**
 * Boot the plugin once WooCommerce is loaded.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					// Only on the Plugins screen, where the plugin is managed.
					$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
					if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Bahader Edit Order After Checkout needs WooCommerce to be installed and active.', 'bahader-edit-order-after-checkout-for-woocommerce' ) . '</p></div>';
				}
			);
			return;
		}

		require_once BAHADER_OE_PATH . 'includes/class-bahader-oe-window.php';
		require_once BAHADER_OE_PATH . 'includes/class-bahader-oe-settings.php';
		require_once BAHADER_OE_PATH . 'includes/class-bahader-oe-status.php';
		require_once BAHADER_OE_PATH . 'includes/class-bahader-oe-frontend.php';
		require_once BAHADER_OE_PATH . 'includes/class-bahader-oe-admin.php';

		Bahader_OE_Settings::init();
		Bahader_OE_Status::init();
		Bahader_OE_Frontend::init();
		Bahader_OE_Admin::init();
	}
);

/**
 * On deactivation, release held orders and remove scheduled releases.
 */
register_deactivation_hook(
	__FILE__,
	function () {
		if ( class_exists( 'WooCommerce' ) ) {
			require_once BAHADER_OE_PATH . 'includes/class-bahader-oe-window.php';
			require_once BAHADER_OE_PATH . 'includes/class-bahader-oe-status.php';
			Bahader_OE_Status::deactivate();
		}
	}
);

/**
 * Add a Settings link on the Plugins screen.
 */
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=advanced&section=bahader-oe' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'bahader-edit-order-after-checkout-for-woocommerce' ) . '</a>' );
		return $links;
	}
);
