<?php
/**
 * "Is this request a checkout at all" - the one question the deferred checkout hooks ask first.
 *
 * Three of the hooks those classes need fire on every page of the shop: wp_enqueue_scripts, the body
 * classes, and wp itself. Each of the methods behind them begins by asking this and leaving at once
 * when the answer is no - but the asking happened inside 90 KB of code that had to be read to ask
 * it. The question lives here instead, where it costs nothing, and the classes are read only when it
 * is answered yes.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

final class OnCheckout {

	/** The checkout page, classic or block. */
	public static function now(): bool {
		return function_exists( 'is_checkout' ) && ( is_checkout() || ( is_singular() && has_block( 'woocommerce/checkout' ) ) );
	}
}
