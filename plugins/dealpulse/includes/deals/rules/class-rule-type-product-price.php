<?php
/**
 * Product price rule.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product → Price.
 */
class WPEXT_Dealpulse_Rule_Type_Product_Price extends WPEXT_Dealpulse_Abstract_Rule_Type {

	/**
	 * Get slug.
	 */
	public function get_slug() {
		return 'product_price';
	}

	/**
	 * Get label.
	 */
	public function get_label() {
		return __( 'Price', 'dealpulse' );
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
		return 'Number';
	}

	/**
	 * Get operators.
	 */
	public function get_operators() {
		return array(
			array(
				'value' => '==',
				'label' => __( 'is equal to', 'dealpulse' ),
			),
			array(
				'value' => '!=',
				'label' => __( 'is not equal to', 'dealpulse' ),
			),
			array(
				'value' => '>',
				'label' => __( 'is greater than', 'dealpulse' ),
			),
			array(
				'value' => '<',
				'label' => __( 'is less than', 'dealpulse' ),
			),
			array(
				'value' => '>=',
				'label' => __( 'is greater or equal to', 'dealpulse' ),
			),
			array(
				'value' => '<=',
				'label' => __( 'is less or equal to', 'dealpulse' ),
			),
		);
	}

	/**
	 * Get summary.
	 */
	public function get_summary( $rule = array() ) {
		$condition = isset( $rule['condition'] ) ? $rule['condition'] : '';
		if ( '' === $condition ) {
			return __( 'Enter a price.', 'dealpulse' );
		}

		if ( function_exists( 'wc_price' ) ) {
			return wc_price( (float) $condition );
		}

		return (string) $condition;
	}

	/**
	 * Get order.
	 */
	public function get_order() {
		return 32;
	}

	/**
	 * Check if rule matches.
	 */
	public function is_match( $rule_data, $context = array() ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$expected = (float) ( $rule_data['condition'] ?? 0 );
		if ( '' === (string) ( $rule_data['condition'] ?? '' ) ) {
			return false;
		}

		$operator = $rule_data['operator'] ?? '==';

		return WPEXT_Dealpulse_Rule_Helpers::match_any_cart_product(
			$context,
			function ( $product_id ) use ( $expected, $operator ) {
				$product = wc_get_product( $product_id );
				if ( ! $product ) {
					return false;
				}

				$price = self::get_rule_comparison_price( $product );
				if ( 'grouped' === $product->get_type() ) {
					$child_prices = array();
					foreach ( $product->get_children() as $child_id ) {
						$child = wc_get_product( $child_id );
						if ( $child ) {
							$child_price = self::get_rule_comparison_price( $child );
							if ( $child_price > 0 ) {
								$child_prices[] = $child_price;
							}
						}
					}
					$price = ! empty( $child_prices ) ? min( $child_prices ) : 0;
				}

				return WPEXT_Dealpulse_Rule_Helpers::compare( $price, $expected, $operator );
			}
		);
	}

	/**
	 * Read catalog price without triggering deal discount filters (prevents recursion).
	 *
	 * @param WC_Product $product Product.
	 * @return float
	 */
	private static function get_rule_comparison_price( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return 0.0;
		}

		$price = (float) $product->get_price( 'edit' );
		if ( $price > 0 ) {
			return $price;
		}

		$regular = (float) $product->get_regular_price( 'edit' );

		return $regular > 0 ? $regular : 0.0;
	}
}
