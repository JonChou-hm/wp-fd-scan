<?php
/**
 * Cart integration for PersoNailit.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connects a product's configured elements to the cart and the order.
 *
 * Split into three collaborators, each with its own responsibility:
 *
 * - PersoNailit_Cart_Validation:  validates the submission on add to
 *                                 cart (shares state between the two
 *                                 WooCommerce filters that run in
 *                                 sequence within the same request).
 * - PersoNailit_Cart_Order_Data:  shows the elements in the cart/
 *                                 thumbnail and saves them as order
 *                                 item meta.
 * - PersoNailit_Cart_Pricing:     price (base + extras + combo), combo
 *                                 weight/dimensions for shipping, and
 *                                 combo stock revalidation.
 *
 * This class now only instantiates the three and registers WooCommerce
 * hooks directly on them — it knows nothing about specific element
 * types, nor about each collaborator's internals.
 */
class PersoNailit_Cart {

	public function __construct() {

		$validation = new PersoNailit_Cart_Validation();
		$order_data = new PersoNailit_Cart_Order_Data();
		$pricing    = new PersoNailit_Cart_Pricing();

		// Validates (and processes) the elements before allowing the add to cart.
		add_filter(
			'woocommerce_add_to_cart_validation',
			array( $validation, 'validate_add_to_cart' ),
			10,
			3
		);

		// Saves the already-validated result on the cart item.
		add_filter(
			'woocommerce_add_cart_item_data',
			array( $validation, 'add_personailit_data' ),
			10,
			2
		);

		// Shows it in the cart.
		add_filter(
			'woocommerce_get_item_data',
			array( $order_data, 'display' ),
			10,
			2
		);

		// Ensures the correct price (unit and subtotal) — combo and/or
		// extras — in the HTML shown in the cart, checkout, and
		// especially the mini-cart/side cart, which is often rendered
		// (via AJAX) without 'woocommerce_before_calculate_totals'
		// having run yet. Without these two filters,
		// PersoNailit_Cart_Pricing::filter_cart_item_price() and
		// filter_cart_item_subtotal() are never called and the
		// template always shows the product's original price.
		add_filter(
			'woocommerce_cart_item_price',
			array( $pricing, 'filter_cart_item_price' ),
			10,
			3
		);

		add_filter(
			'woocommerce_cart_item_subtotal',
			array( $pricing, 'filter_cart_item_subtotal' ),
			10,
			3
		);

		// Replaces the product thumbnail in the cart with the chosen
		// element's image (box/color), when it has one.
		add_filter(
			'woocommerce_cart_item_thumbnail',
			array( $order_data, 'cart_item_thumbnail' ),
			10,
			2
		);

		// Saves it on the order.
		add_action(
			'woocommerce_checkout_create_order_line_item',
			array( $order_data, 'order_meta' ),
			10,
			4
		);

		// Adds the elements' extra price (e.g. a color with an
		// additional cost) to the cart item's price.
		add_action(
			'woocommerce_before_calculate_totals',
			array( $pricing, 'apply_elements_price' )
		);

		// The shipping rate cache cleanup (when apply_elements_price()
		// detected a weight/dimensions override) can only happen AFTER
		// WooCommerce calculates the totals — get_shipping_packages()
		// reads each item's 'line_total', which only exists from this
		// point on. See
		// PersoNailit_Cart_Pricing::clear_cached_shipping_rates_after_totals().
		add_action(
			'woocommerce_after_calculate_totals',
			array( $pricing, 'clear_cached_shipping_rates_after_totals' )
		);

		// Revalidates a combo's stock at checkout, not just at the
		// "Add to cart" moment — the store owner may mark a combo as
		// sold out after it's already in someone's cart (abandoned
		// cart, multiple tabs, etc.), and checkout should never rely
		// solely on the validation done on entry.
		// 'woocommerce_check_cart_items' covers the cart page;
		// 'woocommerce_checkout_process' covers checkout itself
		// proceeding (this is where WooCommerce blocks payment if
		// there's an unresolved wc_add_notice( ..., 'error' )).
		add_action(
			'woocommerce_check_cart_items',
			array( $pricing, 'check_cart_combinations_stock' )
		);

		add_action(
			'woocommerce_checkout_process',
			array( $pricing, 'check_cart_combinations_stock' )
		);
	}
}
