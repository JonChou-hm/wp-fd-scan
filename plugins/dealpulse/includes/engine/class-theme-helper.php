<?php
/**
 * Theme hook positions for timer/bar injection.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps element positions to WooCommerce hooks.
 */
class WPEXT_Dealpulse_Theme_Helper {

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		// Positions resolved by components at render time.
	}

	/**
	 * Summary.
	 * @param string $position Position slug from elements schema.
	 * @return array{hook: string, priority: int}
	 */
	public static function get_single_product_hook( $position ) {
		$map = array(
			'above_title'       => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 4,
			),
			'below_title'       => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 6,
			),
			'below_rating'      => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 11,
			),
			'above_price'       => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 9,
			),
			'below_price'       => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 15,
			),
			'below_short_desc'  => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 21,
			),
			'below_cart'        => array(
				'hook'     => 'woocommerce_after_add_to_cart_button',
				'priority' => 10,
			),
			'below_add_to_cart' => array(
				'hook'     => 'woocommerce_after_add_to_cart_button',
				'priority' => 10,
			),
			'none'              => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 999,
			),
		);

		$default = $map['below_price'];
		$hook    = isset( $map[ $position ] ) ? $map[ $position ] : $default;

		return apply_filters( 'wpext_dealpulse_single_product_hook', $hook, $position );
	}

	/**
	 * Resolve the product being viewed on a single product page.
	 *
	 * @return WC_Product|null
	 */
	public static function get_viewing_product() {
		if ( ! is_product() || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product_id = get_queried_object_id();
		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			return null;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return null;
		}

		return $product;
	}

	/**
	 * Summary.
	 * @return int
	 */
	public static function get_viewing_product_id() {
		$product = self::get_viewing_product();

		return $product ? (int) $product->get_id() : 0;
	}
}
