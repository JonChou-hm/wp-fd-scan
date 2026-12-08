<?php
/*
Plugin Name: Paysquad
Description: Paysquad is a payment option that lets groups pay together. Customers can start a Paysquad at checkout and share a link to split the cost with others.
Version: 1.2.0
Author: Paysquad Development Team
Author URI: https://paysquad.co
Requires at least: 6.5
Requires PHP: 8.1
Requires Plugins: woocommerce
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html
*/

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Paysquad payment gateway for WooCommerce.
 */
class WC_Paysquad_Payments {
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'includes' ), 0 );

		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'add_gateway' ) );

		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'paysquad_gateway_block_support' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'paysquad_admin_scripts' ) );
	}

	public static function includes() {
		if ( class_exists( 'WC_Payment_Gateway' ) ) {
			require_once 'includes/paysquad-gateway.php';

			require_once 'includes/webhooks.php';
			require_once 'includes/class-configuration.php';
			require_once 'includes/paysquad-helper.php';
			require_once 'includes/orders-scheduled-action.php';

			WC_Paysquad_Webhook::init();
			Paysquad_OrdersScheduledAction::init();
		}
	}

	public static function add_gateway( $gateways ) {

		$gateways[] = 'WC_Gateway_Paysquad';

		return $gateways;
	}

	public static function paysquad_admin_scripts() {
		wp_enqueue_script( 'paysquad-admin-script', plugin_dir_url( __FILE__ ) . 'js/paysquad-admin.js', array( 'jquery' ), '1.1.0', true );
		wp_enqueue_style( 'paysquad-admin-style', plugin_dir_url( __FILE__ ) . 'css/paysquad-admin.css', ver: '1.1.0' );
	}

	/**
	 * Custom function to register a payment method type
	 */
	public static function paysquad_gateway_block_support() {
		// Check if the required class exists
		if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}
		// Include the custom Blocks Checkout class
		require_once plugin_dir_path( __FILE__ ) . 'includes/paysquad-block-checkout.php';
		// Hook the registration function to the 'woocommerce_blocks_payment_method_type_registration' action
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
				// Register an instance of WC_Phonepe_Blocks
				$payment_method_registry->register( new WC_PaySquad_Blocks() );
			}
		);
	}

	/**
	 * Plugin url.
	 *
	 * @return string
	 */
	public static function plugin_url() {
		return untrailingslashit( plugins_url( '/', __FILE__ ) );
	}

	/**
	 * Plugin url.
	 *
	 * @return string
	 */
	public static function plugin_abspath() {
		return trailingslashit( plugin_dir_path( __FILE__ ) );
	}

}

WC_Paysquad_Payments::init();
