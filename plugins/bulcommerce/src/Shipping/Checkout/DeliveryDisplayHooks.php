<?php
/**
 * Where the delivery options' own look hangs, without reading it.
 *
 * DeliveryDisplay is 30 KB of how a courier's row is drawn - its logo, its wording, the note under
 * it. Nothing outside a cart or a checkout ever asks for any of it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Support\DefersHooks;

final class DeliveryDisplayHooks {

	use DefersHooks;

	public static function target(): string {
		return DeliveryDisplay::class;
	}

	/**
	 * Both begin with on_checkout(); their hooks fire on every page of the shop.
	 *
	 * @return array<int,string>
	 */
	public static function only_on_checkout(): array {
		return array( 'assets', 'body_class' );
	}

	/** @return array<int,array{0:string,1:string,2?:int,3?:int}> hook, method, priority, arguments */
	public static function hooks(): array {
		return array(
			array( 'woocommerce_cart_shipping_method_full_label', 'label', 20, 2 ),
			array( 'woocommerce_after_shipping_rate', 'after_rate', 10, 2 ),
			array( 'body_class', 'body_class' ),
			array( 'wp_enqueue_scripts', 'assets' ),
			array( 'rest_post_dispatch', 'untexturize_block_rates', 10, 3 ),
		);
	}
}
