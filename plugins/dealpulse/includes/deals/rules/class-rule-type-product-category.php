<?php
/**
 * Product Category rule (Lite).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product → Category.
 */
class WPEXT_Dealpulse_Rule_Type_Product_Category extends WPEXT_Dealpulse_Abstract_Rule_Type {

	/**
	 * Get slug.
	 */
	public function get_slug() {
		return 'product_category';
	}

	/**
	 * Get label.
	 */
	public function get_label() {
		return __( 'Category', 'dealpulse' );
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
		return 'product_cat';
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
			return __( 'Select product categories.', 'dealpulse' );
		}

		$ids   = array_map( 'trim', explode( ',', $condition ) );
		$ids   = array_filter( $ids, 'is_numeric' );
		$names = array();
		foreach ( $ids as $term_id ) {
			$term = get_term( (int) $term_id );
			if ( $term && ! is_wp_error( $term ) ) {
				$names[] = $term->name;
			}
		}

		if ( ! empty( $names ) ) {
			return implode( ', ', $names );
		}

		return __( 'Select product categories.', 'dealpulse' );
	}

	/**
	 * Get order.
	 */
	public function get_order() {
		return 25;
	}

	/**
	 * Check if rule matches.
	 */
	public function is_match( $rule_data, $context = array() ) {
		$term_ids = WPEXT_Dealpulse_Rule_Helpers::parse_ids( $rule_data['condition'] ?? '' );
		$operator = $rule_data['operator'] ?? 'any';

		// Category archive pages without a product in context: check the queried term.
		// With a product_id (each product in the loop, cart line, price filter) always
		// match on that product's own terms.
		$has_product = WPEXT_Dealpulse_Rule_Helpers::get_product_id_from_context( $context ) > 0;
		if ( ! $has_product && function_exists( 'is_product_category' ) && is_product_category() ) {
			$current_term = get_queried_object();
			if ( $current_term instanceof WP_Term && 'product_cat' === $current_term->taxonomy ) {
				$current_id = (int) $current_term->term_id;

				// Selected parent categories → child pages match
				// (e.g. select "Clothing" → visiting "T-shirts" matches).
				$ancestor_ids = get_ancestors( $current_id, 'product_cat', 'taxonomy' );
				$match_ids     = array_values( array_unique( array_merge( array( $current_id ), $ancestor_ids ) ) );
				$matches       = ! empty( array_intersect( $term_ids, $match_ids ) );

				if ( 'none' === $operator ) {
					return ! $matches;
				}
				if ( 'all' === $operator ) {
					return count( $term_ids ) === 1 && $matches;
				}

				return $matches;
			}
		}

		return WPEXT_Dealpulse_Rule_Helpers::match_any_cart_product(
			$context,
			function ( $product_id ) use ( $term_ids, $operator ) {
				return WPEXT_Dealpulse_Rule_Helpers::product_matches_terms( $product_id, $term_ids, 'product_cat', $operator );
			}
		);
	}
}
