<?php
/**
 * WooCommerce mini-cart fragment helpers (card quick-add + agent cart tools).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Cart_Fragments
 */
class Kinedio_Cart_Fragments {

	/**
	 * Tools that mutate the cart when they return {ok:true}.
	 *
	 * @var string[]
	 */
	private static $cart_mutating_tools = array(
		'add_to_cart',
		'modify_cart_item',
		'clear_cart',
	);

	/**
	 * Collect WooCommerce mini-cart fragments to refresh storefront widgets after a cart change.
	 *
	 * Seeds the same default mini-cart fragment as WC_AJAX::get_refreshed_fragments() so theme
	 * filters (e.g. Storefront cart count) merge with an up-to-date dropdown/list, not just the badge.
	 *
	 * @return array<string,string> Selector => HTML.
	 */
	public static function get_refreshed() {
		$defaults = array();

		if ( function_exists( 'woocommerce_mini_cart' ) && function_exists( 'WC' ) && WC()->cart ) {
			ob_start();
			woocommerce_mini_cart();
			$mini_cart = ob_get_clean();
			if ( is_string( $mini_cart ) ) {
				$defaults['div.widget_shopping_cart_content'] = '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>';
			}
		}

		// WooCommerce core filter, intentionally invoked so other extensions can contribute cart fragments; not a plugin-owned hook.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$fragments = apply_filters( 'woocommerce_add_to_cart_fragments', $defaults );
		if ( ! is_array( $fragments ) ) {
			return array();
		}
		$out = array();
		foreach ( $fragments as $selector => $html ) {
			if ( ! is_string( $selector ) || '' === $selector ) {
				continue;
			}
			$out[ $selector ] = (string) $html;
		}
		return $out;
	}

	/**
	 * Build optional client payload (fragments + cart_hash) after an agent turn that changed the cart.
	 *
	 * @param array<int,array<string,mixed>> $tool_trace Agent loop tool trace.
	 * @return array{fragments?:array<string,string>,cart_hash?:string}
	 */
	public static function build_client_payload_from_tool_trace( array $tool_trace ) {
		if ( ! self::trace_includes_successful_cart_mutation( $tool_trace ) ) {
			return array();
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return array();
		}

		$out       = array(
			'cart_hash' => (string) WC()->cart->get_cart_hash(),
		);
		$fragments = self::get_refreshed();
		if ( ! empty( $fragments ) ) {
			$out['fragments'] = $fragments;
		}
		return $out;
	}

	/**
	 * Whether the tool trace includes a successful cart mutation.
	 *
	 * @param array<int,array<string,mixed>> $tool_trace Agent loop tool trace.
	 * @return bool
	 */
	private static function trace_includes_successful_cart_mutation( array $tool_trace ) {
		foreach ( $tool_trace as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}
			$tool = isset( $step['tool'] ) ? (string) $step['tool'] : '';
			if ( ! in_array( $tool, self::$cart_mutating_tools, true ) ) {
				continue;
			}
			if ( ! empty( $step['error'] ) ) {
				continue;
			}
			$result = isset( $step['result'] ) && is_array( $step['result'] ) ? $step['result'] : array();
			if ( ! empty( $result['ok'] ) ) {
				return true;
			}
		}
		return false;
	}
}
