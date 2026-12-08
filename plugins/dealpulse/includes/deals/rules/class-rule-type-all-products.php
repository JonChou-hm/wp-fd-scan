<?php
/**
 * All products rule (lite).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product → All Products.
 */
class WPEXT_Dealpulse_Rule_Type_All_Products extends WPEXT_Dealpulse_Abstract_Rule_Type {

	/**
	 * Get slug.
	 */
	public function get_slug() {
		return 'general_all_products';
	}

	/**
	 * Get label.
	 */
	public function get_label() {
		return __( 'All Products', 'dealpulse' );
	}

	/**
	 * Get group.
	 */
	public function get_group() {
		return __( 'Product', 'dealpulse' );
	}

	/**
	 * Get fields.
	 */
	public function get_fields() {
		return array();
	}

	/**
	 * Get operators.
	 */
	public function get_operators() {
		return array();
	}

	/**
	 * Get summary.
	 */
	public function get_summary( $rule = array() ) {
		return __( 'Deal applies to all products in your store.', 'dealpulse' );
	}

	/**
	 * Get order.
	 */
	public function get_order() {
		return 10;
	}

	/**
	 * Check if rule matches.
	 */
	public function is_match( $rule_data, $context = array() ) {
		return WPEXT_Dealpulse_Rule_Helpers::match_any_cart_product(
			$context,
			function ( $product_id ) {
				return WPEXT_Dealpulse_Rule_Helpers::is_wc_product( $product_id );
			}
		);
	}
}
