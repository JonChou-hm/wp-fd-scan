<?php
/**
 * Product type rule.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product → Type.
 */
class WPEXT_Dealpulse_Rule_Type_Product_Type extends WPEXT_Dealpulse_Abstract_Rule_Type {

	/**
	 * Get slug.
	 */
	public function get_slug() {
		return 'product_type';
	}

	/**
	 * Get label.
	 */
	public function get_label() {
		return __( 'Product type', 'dealpulse' );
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
		return 'Search';
	}

	/**
	 * Get search taxonomy.
	 */
	public function get_search_taxonomy() {
		return 'product_type';
	}

	/**
	 * Get operators.
	 */
	public function get_operators() {
		return array(
			array(
				'value' => 'any',
				'label' => __( 'matches any of', 'dealpulse' ),
			),
			array(
				'value' => 'none',
				'label' => __( 'matches none of', 'dealpulse' ),
			),
			array(
				'value' => 'all',
				'label' => __( 'matches all of', 'dealpulse' ),
			),
		);
	}

	/**
	 * Get summary.
	 */
	public function get_summary( $rule = array() ) {
		$condition = isset( $rule['condition'] ) ? $rule['condition'] : '';
		if ( '' === $condition ) {
			return __( 'Select product types.', 'dealpulse' );
		}

		$ids   = array_map( 'trim', explode( ',', $condition ) );
		$ids   = array_filter( $ids, 'is_numeric' );
		$names = array();
		foreach ( $ids as $term_id ) {
			$term = get_term( (int) $term_id, 'product_type' );
			if ( $term && ! is_wp_error( $term ) ) {
				$names[] = $term->name;
			}
		}

		if ( ! empty( $names ) ) {
			return implode( ', ', $names );
		}

		return __( 'Select product types.', 'dealpulse' );
	}

	/**
	 * Get order.
	 */
	public function get_order() {
		return 22;
	}

	/**
	 * Check if rule matches.
	 */
	public function is_match( $rule_data, $context = array() ) {
		$term_ids = WPEXT_Dealpulse_Rule_Helpers::parse_ids( $rule_data['condition'] ?? '' );
		$operator = $rule_data['operator'] ?? 'any';

		// Legacy rules saved with is / is not.
		if ( '==' === $operator ) {
			$operator = 'any';
		} elseif ( '!=' === $operator ) {
			$operator = 'none';
		}

		return WPEXT_Dealpulse_Rule_Helpers::match_any_cart_product(
			$context,
			function ( $product_id ) use ( $term_ids, $operator ) {
				return WPEXT_Dealpulse_Rule_Helpers::product_matches_terms(
					$product_id,
					$term_ids,
					'product_type',
					$operator
				);
			}
		);
	}
}
