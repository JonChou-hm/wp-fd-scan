<?php
/**
 * YITH WooCommerce Product Bundles compatibility.
 *
 * Plugin: YITH WooCommerce Product Bundles (free and premium)
 * URL:    https://wordpress.org/plugins/yith-woocommerce-product-bundles/
 *
 * DealPulse prices cart lines through the product getters,
 * which would override the price YITH sets on items inside a bundle
 * (`bundled_by` cart key). Items inside a bundle are therefore excluded from
 * deal discounts with `wpext_dealpulse_skip_discounts`; the bundle product
 * itself keeps its deal.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * YITH Product Bundles compatibility.
 */
class WPEXT_Dealpulse_Compatibility_YITH_Product_Bundles extends WPEXT_Dealpulse_Compatibility {

	/**
	 * Product objects that are bundled cart items, keyed by spl_object_id().
	 *
	 * @var array<int, true>
	 */
	private $bundled = array();

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'YITH_WCPB' ) || defined( 'YITH_WCPB_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		// After YITH (priority 10) has prepared the item.
		add_filter( 'woocommerce_add_cart_item', array( $this, 'mark_bundled_item' ), 20, 1 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'mark_bundled_item' ), 20, 1 );
		add_filter( 'wpext_dealpulse_skip_discounts', array( $this, 'skip_bundled_item' ), 10, 2 );
	}

	/**
	 * Remember cart items that belong to a bundle.
	 *
	 * @param array<string, mixed> $cart_item Cart item.
	 * @return array<string, mixed>
	 */
	public function mark_bundled_item( $cart_item ) {
		if ( is_array( $cart_item ) && ! empty( $cart_item['bundled_by'] ) && isset( $cart_item['data'] ) && $cart_item['data'] instanceof WC_Product ) {
			$this->bundled[ spl_object_id( $cart_item['data'] ) ] = true;
		}

		return $cart_item;
	}

	/**
	 * Skip deal discounts for products inside a bundle.
	 *
	 * @param bool       $skip    Current value.
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public function skip_bundled_item( $skip, $product = null ) {
		if ( $skip || ! $product instanceof WC_Product ) {
			return $skip;
		}

		return isset( $this->bundled[ spl_object_id( $product ) ] );
	}
}
