<?php
/**
 * Specific products rule (lite).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product → Products.
 */
class WPEXT_Dealpulse_Rule_Type_Product_Select extends WPEXT_Dealpulse_Abstract_Rule_Type {

	/**
	 * Get slug.
	 */
	public function get_slug() {
		return 'product_select';
	}

	/**
	 * Get label.
	 */
	public function get_label() {
		return __( 'Products', 'dealpulse' );
	}

	/**
	 * Get group.
	 */
	public function get_group() {
		return __( 'Product', 'dealpulse' );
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
	 * Get fields.
	 */
	public function get_fields() {
		return array(
			array(
				'key'         => 'condition',
				'type'        => 'product_select',
				'placeholder' => __( 'Select one or more products.', 'dealpulse' ),
			),
		);
	}

	/**
	 * Get summary.
	 */
	public function get_summary( $rule = array() ) {
		$condition = isset( $rule['condition'] ) ? $rule['condition'] : '';
		if ( '' === $condition ) {
			return __( 'Select one or more products.', 'dealpulse' );
		}

		$ids = array_map( 'trim', explode( ',', $condition ) );
		$ids = array_filter( $ids, 'is_numeric' );
		$cnt = count( $ids );

		if ( $cnt > 0 ) {
			$titles = array();
			foreach ( $ids as $pid ) {
				$titles[] = self::format_product_summary_label( (int) $pid );
			}
			return implode( ', ', $titles );
		}

		return __( 'Select one or more products.', 'dealpulse' );
	}

	/**
	 * Get order.
	 */
	public function get_order() {
		return 20;
	}

	/**
	 * Check if rule matches.
	 */
	public function is_match( $rule_data, $context = array() ) {
		$ids      = WPEXT_Dealpulse_Rule_Helpers::parse_ids( $rule_data['condition'] ?? '' );
		$operator = $rule_data['operator'] ?? 'any';

		if ( '==' === $operator ) {
			$operator = 'any';
		} elseif ( '!=' === $operator ) {
			$operator = 'none';
		}

		$product_id = WPEXT_Dealpulse_Rule_Helpers::get_product_id_from_context( $context );

		$has_prod   = $product_id > 0;
		$allow_cart = ! empty( $context['allow_no_product'] );
		$page       = isset( $context['page'] ) ? sanitize_key( (string) $context['page'] ) : '';
		if ( '' === $page && class_exists( 'WPEXT_Dealpulse_Schedule_Type_Registry' ) ) {
			$page = WPEXT_Dealpulse_Schedule_Type_Registry::detect_page_context();
		}
		$is_cart_page = $allow_cart && in_array( $page, array( 'cart', 'checkout' ), true );

		$matches_single = function ( $pid ) use ( $ids ) {
			return WPEXT_Dealpulse_Rule_Helpers::product_matches_ids( $pid, $ids );
		};

		if ( $has_prod ) {
			$match = $matches_single( $product_id );
			return 'none' === $operator ? ! $match : $match;
		}

		if ( ! $is_cart_page ) {
			return false;
		}

		$cart_ids = WPEXT_Dealpulse_Rule_Helpers::get_cart_product_ids( $context );

		if ( 'all' === $operator ) {
			$selected_parents = WPEXT_Dealpulse_Rule_Helpers::classify_selected_product_ids( $ids );
			$all_ids          = array_merge( $selected_parents['parents'], $selected_parents['variations'] );

			$matched = array();
			foreach ( $cart_ids as $cid ) {
				foreach ( $all_ids as $sid ) {
					if ( WPEXT_Dealpulse_Rule_Helpers::product_matches_ids( $cid, array( $sid ) ) ) {
						$matched[ $sid ] = true;
						break;
					}
				}
			}

			foreach ( $all_ids as $sid ) {
				if ( ! isset( $matched[ $sid ] ) ) {
					return false;
				}
			}

			return true;
		}

		$any_match = false;
		foreach ( $cart_ids as $cid ) {
			if ( $matches_single( $cid ) ) {
				$any_match = true;
				break;
			}
		}

		return 'none' === $operator ? ! $any_match : $any_match;
	}

	/**
	 * Summary.
	 * @param int $product_id Product or variation id.
	 * @return string
	 */
	private static function format_product_summary_label( $product_id ) {
		return WPEXT_Dealpulse_Rule_Helpers::format_product_display_label( $product_id );
	}
}
