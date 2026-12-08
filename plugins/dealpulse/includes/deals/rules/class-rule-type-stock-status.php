<?php
/**
 * Product stock status rule type.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product → Stock status.
 */
class WPEXT_Dealpulse_Rule_Type_Stock_Status extends WPEXT_Dealpulse_Abstract_Rule_Type {

	/**
	 * Get slug.
	 */
	public function get_slug() {
		return 'stock_status';
	}

	/**
	 * Get label.
	 */
	public function get_label() {
		return __( 'Stock status', 'dealpulse' );
	}

	/**
	 * Get group.
	 */
	public function get_group() {
		return __( 'Product', 'dealpulse' );
	}

	/**
	 * Get rule type.
	 */
	public function get_rule_type() {
		return 'Select';
	}

	/**
	 * Get possible values.
	 */
	public function get_possible_values() {
		return array(
			'instock'     => __( 'In stock', 'dealpulse' ),
			'outofstock'  => __( 'Out of stock', 'dealpulse' ),
			'onbackorder' => __( 'On backorder', 'dealpulse' ),
		);
	}

	/**
	 * Get order.
	 */
	public function get_order() {
		return 35;
	}

	/**
	 * Check if rule matches.
	 */
	public function is_match( $rule_data, $context = array() ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$expected = sanitize_key( $rule_data['condition'] ?? '' );
		$operator = $rule_data['operator'] ?? '==';

		return WPEXT_Dealpulse_Rule_Helpers::match_any_cart_product(
			$context,
			function ( $product_id ) use ( $expected, $operator ) {
				$product = wc_get_product( $product_id );
				if ( ! $product ) {
					return false;
				}

				$match = $product->get_stock_status( 'edit' ) === $expected;

				return '!=' === $operator ? ! $match : $match;
			}
		);
	}
}
