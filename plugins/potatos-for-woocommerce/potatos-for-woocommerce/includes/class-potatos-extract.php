<?php
/**
 * Reads a WooCommerce order or WordPress user into the plain arrays Potatos_Mapper expects.
 * Uses only WC_Order methods (never post meta), so HPOS and the old post storage both work.
 *
 * @package PotatOS_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Potatos_Extract {

	/**
	 * Add the state's name (not just its code) to an address array.
	 *
	 * @param array $addr Address array.
	 * @return array
	 */
	private static function with_state_name( array $addr ) {
		$addr['state_name'] = '';
		if ( ! empty( $addr['country'] ) && ! empty( $addr['state'] ) && function_exists( 'WC' ) && WC()->countries ) {
			$states = WC()->countries->get_states( $addr['country'] );
			if ( is_array( $states ) && isset( $states[ $addr['state'] ] ) ) {
				$addr['state_name'] = html_entity_decode( (string) $states[ $addr['state'] ], ENT_QUOTES, 'UTF-8' );
			}
		}
		return $addr;
	}

	/**
	 * The order's visible item meta ("Size: Large") as one text.
	 *
	 * @param WC_Order_Item_Product $item Item.
	 * @return string
	 */
	private static function variant( $item ) {
		$parts = array();
		foreach ( $item->get_formatted_meta_data() as $meta ) {
			$value = trim( wp_strip_all_tags( (string) $meta->display_value ) );
			if ( '' !== $value ) {
				$parts[] = $value;
			}
		}
		return implode( ' / ', $parts );
	}

	/**
	 * Order to the mapper's array.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order object.
	 * @return array
	 */
	public static function order( $order ) {
		$created  = $order->get_date_created();
		$shipping = self::with_state_name( (array) $order->get_address( 'shipping' ) );
		if ( empty( $shipping['phone'] ) && method_exists( $order, 'get_shipping_phone' ) ) {
			$shipping['phone'] = $order->get_shipping_phone();
		}
		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : false;
			$items[] = array(
				'name'     => $item->get_name(),
				'variant'  => self::variant( $item ),
				'sku'      => $product ? $product->get_sku() : '',
				'quantity' => (int) $item->get_quantity(),
				'subtotal' => $item->get_subtotal(),
			);
		}
		$fees = array();
		foreach ( $order->get_items( 'fee' ) as $fee ) {
			$fees[] = array(
				'name'  => $fee->get_name(),
				'total' => $fee->get_total(),
			);
		}
		return array(
			'id'                   => $order->get_id(),
			'type'                 => $order->get_type(),
			'status'               => $order->get_status(),
			'number'               => $order->get_order_number(),
			'date_created'         => $created ? $created->getTimestamp() : time(),
			'currency'             => $order->get_currency(),
			'payment_method_id'    => $order->get_payment_method(),
			'payment_method_title' => $order->get_payment_method_title(),
			'customer_note'        => $order->get_customer_note(),
			'date_paid'            => (bool) $order->get_date_paid(),
			'total'                => $order->get_total(),
			'total_refunded'       => $order->get_total_refunded(),
			'discount_total'       => $order->get_discount_total(),
			'shipping_total'       => $order->get_shipping_total(),
			'total_tax'            => $order->get_total_tax(),
			'billing'              => (array) $order->get_address( 'billing' ),
			'shipping'             => $shipping,
			'items'                => $items,
			'fees'                 => $fees,
			'fallback_name'        => __( 'Customer', 'potatos-for-woocommerce' ),
		);
	}

	/**
	 * User to the mapper's array.
	 *
	 * @param int $user_id User ID.
	 * @return array|null Null when the user is gone.
	 */
	public static function user( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! class_exists( 'WC_Customer' ) ) {
			return null;
		}
		$customer = new WC_Customer( $user_id );
		return array(
			'first_name'    => $user->first_name,
			'last_name'     => $user->last_name,
			'display_name'  => $user->display_name,
			'email'         => $user->user_email,
			'billing'       => self::with_state_name( (array) $customer->get_billing() ),
			'fallback_name' => __( 'Customer', 'potatos-for-woocommerce' ),
		);
	}
}
