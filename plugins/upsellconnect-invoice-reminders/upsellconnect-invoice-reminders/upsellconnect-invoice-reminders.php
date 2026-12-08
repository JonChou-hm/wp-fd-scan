<?php
/**
 * Plugin Name:       UpsellConnect Invoice & Payment Reminders for WooCommerce
 * Description:       PDF invoices for every order (attached to emails, downloadable in My Account) plus automatic payment reminders for unpaid orders, optionally written by AI.
 * Version:           1.0.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            UpsellConnect
 * Author URI:        https://upsellconnect.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       upsellconnect-invoice-reminders
 * WC requires at least: 7.0
 * WC tested up to:   9.4
 *
 * @package UpsellConnect_Invoice_Reminders
 */

defined( 'ABSPATH' ) || exit;

define( 'UPCIR_VERSION', '1.0.3' );
define( 'UPCIR_FILE', __FILE__ );

// Compatible with WooCommerce High-Performance Order Storage.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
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
					echo '<div class="notice notice-error"><p>' . esc_html__( 'UpsellConnect Invoice & Payment Reminders needs WooCommerce to be active.', 'upsellconnect-invoice-reminders' ) . '</p></div>';
				}
			);
			return;
		}
		require_once __DIR__ . '/includes/class-upcir-pdf.php';
		require_once __DIR__ . '/includes/class-upcir-invoice.php';
		require_once __DIR__ . '/includes/class-upcir-reminders.php';
		require_once __DIR__ . '/includes/class-upcir-admin.php';
		UPCIR_Invoice::init();
		UPCIR_Reminders::init();
		if ( is_admin() ) {
			UPCIR_Admin::init();
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'upcir_check_unpaid_orders' );
	}
);
