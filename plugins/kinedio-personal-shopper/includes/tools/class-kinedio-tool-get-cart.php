<?php
/**
 * Tool: get_cart
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Get_Cart
 */
class Kinedio_Tool_Get_Cart extends Kinedio_Tool_Abstract {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'get_cart';
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'Return current WooCommerce cart lines and totals for this session.';
	}

	/**
	 * Schema.
	 *
	 * @return array
	 */
	public function get_input_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			// stdClass → JSON {} ; an empty array() would serialize as [] and Anthropic rejects it (properties must be an object).
			'properties'           => new stdClass(),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function execute( array $input ) {
		if ( ! WC()->cart ) {
			return array(
				'ok'    => false,
				'error' => 'no_cart',
			);
		}
		$cart  = WC()->cart;
		$lines = array();
		$pos   = 1;
		foreach ( $cart->get_cart() as $key => $item ) {
			$product = isset( $item['data'] ) ? $item['data'] : null;
			if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
				continue;
			}
			$lines[] = array(
				'line_key'        => (string) $key,
				'position'        => $pos,
				'product_id'      => (int) ( $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id() ),
				'variation_id'    => $product->is_type( 'variation' ) ? (int) $product->get_id() : null,
				'name'            => $product->get_name(),
				'quantity'        => isset( $item['quantity'] ) ? (int) $item['quantity'] : 1,
				'line_total_html' => wp_strip_all_tags( wc_price( isset( $item['line_total'] ) ? $item['line_total'] : 0 ) ),
				'url'             => $product->get_permalink(),
			);
			++$pos;
		}

		return array(
			'ok'            => true,
			'items'         => $lines,
			'subtotal_html' => wp_strip_all_tags( $cart->get_cart_subtotal() ),
			'total_html'    => wp_strip_all_tags( $cart->get_cart_total() ),
			'item_count'    => $cart->get_cart_contents_count(),
			'cart_url'      => wc_get_cart_url(),
			'checkout_url'  => wc_get_checkout_url(),
		);
	}
}
