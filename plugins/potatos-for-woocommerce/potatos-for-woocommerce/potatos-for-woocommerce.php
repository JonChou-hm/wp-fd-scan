<?php
/**
 * Plugin Name:       PotatOS for WooCommerce
 * Description:       Automatically copies new and updated WooCommerce orders and customers to your PotatOS account (CRM and Inbox), and can add the PotatOS website chat to your shop.
 * Version:           1.0.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * Author:            PotatOS
 * Author URI:        https://potatos.app
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       potatos-for-woocommerce
 * Domain Path:       /languages
 *
 * @package PotatOS_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'POTATOS_WC_VERSION', '1.0.2' );
define( 'POTATOS_WC_FILE', __FILE__ );
define( 'POTATOS_WC_DIR', plugin_dir_path( __FILE__ ) );

// HPOS (custom order tables) and the cart/checkout blocks both work: only WC_Order methods are used.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);


// Deactivation: stop every scheduled job.
register_deactivation_hook(
	__FILE__,
	function () {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'potatos' );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'PotatOS for WooCommerce needs WooCommerce to be installed and active.', 'potatos-for-woocommerce' ) . '</p></div>';
					}
				}
			);
			return;
		}
		require_once POTATOS_WC_DIR . 'includes/class-potatos-settings.php';
		require_once POTATOS_WC_DIR . 'includes/class-potatos-client.php';
		require_once POTATOS_WC_DIR . 'includes/class-potatos-mapper.php';
		require_once POTATOS_WC_DIR . 'includes/class-potatos-extract.php';
		require_once POTATOS_WC_DIR . 'includes/class-potatos-sync.php';
		require_once POTATOS_WC_DIR . 'includes/class-potatos-admin.php';
		require_once POTATOS_WC_DIR . 'includes/class-potatos-chat.php';
		Potatos_Sync::init();
		Potatos_Admin::init();
		Potatos_Chat::init();
		// The potatos.app download carries its own update check; the WordPress.org copy has no such file
		// (build.sh --wporg leaves it out) and is updated by WordPress.org.
		if ( file_exists( POTATOS_WC_DIR . 'includes/class-potatos-updater.php' ) ) {
			require_once POTATOS_WC_DIR . 'includes/class-potatos-updater.php';
			Potatos_Updater::init();
		}
	},
	20
);
