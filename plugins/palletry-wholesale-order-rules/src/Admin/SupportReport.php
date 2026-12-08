<?php
/**
 * Plain-text support report for the forum.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Collects what is needed to reproduce a problem. Leaves out the site address and customer data.
 * Shown for copying only: the plugin never sends it anywhere.
 */
final class SupportReport {

	/**
	 * Report text.
	 *
	 * @return string
	 */
	public static function text(): string {
		global $wp_version;

		$checkout_id = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'checkout' ) : 0;
		$cart_id     = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'cart' ) : 0;
		$hpos        = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		$lines = array(
			'### Palletry Wholesale Order Rules support report',
			'Plugin: ' . WSOR_VERSION . ( defined( 'WSORP_VERSION' ) ? ' | Pro: ' . WSORP_VERSION : '' ),
			'WordPress: ' . $wp_version . ' | WooCommerce: ' . ( defined( 'WC_VERSION' ) ? WC_VERSION : 'not active' ) . ' | PHP: ' . PHP_VERSION,
			'Theme: ' . wp_get_theme()->get( 'Name' ) . ( wp_is_block_theme() ? ' (block theme)' : '' ),
			'Cart: ' . ( $cart_id > 0 && has_block( 'woocommerce/cart', $cart_id ) ? 'block' : 'classic' ) . ' | Checkout: ' . ( $checkout_id > 0 && has_block( 'woocommerce/checkout', $checkout_id ) ? 'block' : 'classic' ),
			'HPOS: ' . ( $hpos ? 'on' : 'off' ) . ' | Prices in cart: ' . get_option( 'woocommerce_tax_display_cart' ) . ' tax | Currency: ' . get_option( 'woocommerce_currency' ),
			'',
			'Active plugins:',
		);

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = get_plugins();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( isset( $plugins[ $file ] ) ) {
				$lines[] = '- ' . $plugins[ $file ]['Name'] . ' ' . $plugins[ $file ]['Version'];
			}
		}

		$lines[] = '';
		$lines[] = 'Rules: ' . wp_json_encode( get_option( 'wsor_rules', array() ) );
		if ( false !== get_option( 'wsor_pro_rules', false ) ) {
			$lines[] = 'Pro rules: ' . wp_json_encode( get_option( 'wsor_pro_rules', array() ) );
		}

		return implode( "\n", $lines );
	}
}
