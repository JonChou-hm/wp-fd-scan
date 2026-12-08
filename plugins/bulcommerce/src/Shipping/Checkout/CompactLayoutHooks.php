<?php
/**
 * Where the one-column checkout layout hangs, without reading it.
 *
 * CompactLayout is 20 KB about the shape of the checkout: which fields it shows, how the address is
 * filled in from the delivery choice, the country it starts on. A page that is not a checkout has no
 * use for any of it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Support\DefersHooks;

final class CompactLayoutHooks {

	use DefersHooks;

	public static function target(): string {
		return CompactLayout::class;
	}

	/**
	 * All three leave at once off a checkout, and all three hang on hooks that fire everywhere. preselect_country is also hung on the Store API's own hook, which is not gated: that one only ever fires on a checkout request.
	 *
	 * @return array<int,string>
	 */
	public static function only_on_checkout(): array {
		return array( 'assets', 'body_class', 'preselect_country' );
	}

	/** @return array<int,array{0:string,1:string,2?:int,3?:int}> hook, method, priority, arguments */
	public static function hooks(): array {
		return array(
			array( 'woocommerce_checkout_fields', 'fields', 50 ),
			array( 'woocommerce_checkout_create_order', 'fill_address', 30 ),
			// Block checkout: after the delivery was validated and stored (priority 4).
			array( 'woocommerce_store_api_checkout_update_order_from_request', 'fill_address', 30 ),
			array( 'update_user_metadata', 'keep_account_address', 10, 3 ),
			array( 'wp_enqueue_scripts', 'assets', 20 ),
			array( 'body_class', 'body_class' ),
			array( 'pre_option_woocommerce_shipping_cost_requires_address', 'rates_without_address' ),
			array( 'wp', 'preselect_country', 20 ),
			array( 'woocommerce_store_api_checkout_update_order_from_request', 'preselect_country', 1 ),
			array( 'woocommerce_checkout_posted_data', 'posted_country', 20 ),
			// Inside the order review, so it is rewritten every time the checkout refreshes.
			array( 'woocommerce_review_order_after_shipping', 'address_hint', 30 ),
		);
	}
}
