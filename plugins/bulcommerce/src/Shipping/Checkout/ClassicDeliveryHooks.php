<?php
/**
 * Where the classic checkout's delivery picker hangs, without reading it.
 *
 * ClassicDeliveryFields is 40 KB: the picker, the locality search, the office list, the validation
 * and the saving. All of it belongs to a checkout, and none of it to the shop's front page - which
 * read it anyway, because registering its hooks meant building it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Support\DefersHooks;

final class ClassicDeliveryHooks {

	use DefersHooks;

	public static function target(): string {
		return ClassicDeliveryFields::class;
	}

	/**
	 * assets() asks is_checkout() first and leaves; wp_enqueue_scripts fires everywhere.
	 *
	 * @return array<int,string>
	 */
	public static function only_on_checkout(): array {
		return array( 'assets' );
	}

	/** @return array<int,array{0:string,1:string,2?:int,3?:int}> hook, method, priority, arguments */
	public static function hooks(): array {
		return array(
			array( 'woocommerce_cart_shipping_packages', 'add_selection_to_packages' ),
			array( 'woocommerce_checkout_update_order_review', 'remember_selection' ),
			// Place-order: store the posted selection before WooCommerce recalculates totals.
			array( 'woocommerce_checkout_process', 'remember_posted_selection' ),
			array( 'woocommerce_review_order_after_shipping', 'render' ),
			array( 'woocommerce_review_order_after_shipping', 'render_note', 20 ),
			// The picker sits in the customer-details column, where the address would be; the order
			// table beside it is too narrow for a locality search and an office list.
			array( 'woocommerce_after_checkout_billing_form', 'render_slot' ),
			array( 'woocommerce_update_order_review_fragments', 'slot_fragment' ),
			// With the options in that section, the order table keeps one line: the chosen delivery and its price.
			array( 'woocommerce_locate_template', 'shipping_row_template', 20, 2 ),
			array( 'woocommerce_after_checkout_validation', 'validate', 20, 2 ),
			array( 'woocommerce_checkout_create_order', 'save', 20, 2 ),
			array( 'wp_enqueue_scripts', 'assets' ),
		);
	}

	/** The one hook that needs nothing of the class behind it, so it stays here. */
	public static function register_own(): void {
		// WooCommerce's newer "Shipment" heading is not translated everywhere yet: one package is simply the delivery.
		add_filter( 'woocommerce_shipping_package_name', static fn( $name, $index = 0 ) => 'Shipment' === $name ? __( 'Delivery', 'bulcommerce' ) : $name, 10, 2 );
	}
}
