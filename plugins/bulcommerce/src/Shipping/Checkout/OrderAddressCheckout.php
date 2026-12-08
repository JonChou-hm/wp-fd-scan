<?php
/**
 * Saves the delivery of orders whose courier method uses WooCommerce's own
 * address fields, on the classic and the block checkout.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\ShippingModule;

final class OrderAddressCheckout {

	public function register(): void {
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save' ), 30 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'save' ), 30 );
	}

	/** @param \WC_Order $order */
	public function save( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			$method_id = (string) $item->get_method_id();
			if ( ShippingModule::method_uses_wc_address( $method_id ) && preg_match( '/^bulcom_([a-z0-9]+)_/', $method_id, $m ) ) {
				$order->update_meta_data( Delivery::ORDER_META, self::delivery_from_order( $order, $m[1] )->to_array() );
				return;
			}
		}
	}

	/** The delivery as the order's address is now (also used when the waybill is created, after admin edits). */
	public static function delivery_from_order( \WC_Order $order, string $courier ): Delivery {
		$shipping = $order->has_shipping_address();
		$line     = trim( ( $shipping ? $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() : $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ) );
		$country  = strtoupper( (string) ( $shipping ? $order->get_shipping_country() : $order->get_billing_country() ) );
		$state    = (string) ( $shipping ? $order->get_shipping_state() : $order->get_billing_state() );
		$states   = function_exists( 'WC' ) && WC()->countries ? (array) WC()->countries->get_states( $country ) : array();
		return new Delivery(
			$courier,
			ShipmentRequest::TO_ADDRESS,
			0,
			(string) ( $shipping ? $order->get_shipping_city() : $order->get_billing_city() ),
			(string) ( $shipping ? $order->get_shipping_postcode() : $order->get_billing_postcode() ),
			'',
			'',
			$line,
			$country,
			html_entity_decode( (string) ( $states[ $state ] ?? $state ), ENT_QUOTES, 'UTF-8' )
		);
	}
}
