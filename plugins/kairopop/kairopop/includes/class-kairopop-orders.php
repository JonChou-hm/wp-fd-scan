<?php
/**
 * Stamps orders with the campaign that brought the shopper (docs/baglanti-sozlesmesi.md §5.4).
 *
 * The storefront runtime keeps its cart attributes (aip_campaign_id, aip_vid,
 * aip_lift_<campaign id>) in the WooCommerce session; at checkout each
 * aip_<name> becomes order meta _kairopop_<name>, which the order webhooks carry.
 *
 * @package Kairopop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checkout hooks.
 */
class Kairopop_Orders {

	const SESSION_KEY = 'kairopop_cart';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'stamp_classic' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( __CLASS__, 'stamp' ) );
	}

	/**
	 * Classic checkout: the order is already saved.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function stamp_classic( $order ) {
		if ( self::stamp( $order ) ) {
			$order->save();
		}
	}

	/**
	 * Copies the session's cart attributes onto the order; the Store API saves it afterwards.
	 *
	 * @param WC_Order $order Order.
	 * @return bool Whether anything was added.
	 */
	public static function stamp( $order ) {
		if ( ! $order instanceof WC_Order || ! function_exists( 'WC' ) || ! WC()->session ) {
			return false;
		}
		$stamped = false;
		foreach ( self::meta_for( WC()->session->get( self::SESSION_KEY ) ) as $key => $value ) {
			$order->update_meta_data( $key, $value );
			$stamped = true;
		}
		return $stamped;
	}

	/**
	 * Order meta for cart attributes.
	 *
	 * @param mixed $attributes name => value from the session.
	 * @return array<string,string>
	 */
	public static function meta_for( $attributes ) {
		$meta = array();
		foreach ( is_array( $attributes ) ? $attributes : array() as $name => $value ) {
			$name = (string) $name;
			if ( ! preg_match( '/^aip_[a-z0-9_\-]{1,64}$/', $name ) || ! is_scalar( $value ) ) {
				continue;
			}
			$meta[ '_kairopop_' . substr( $name, 4 ) ] = substr( sanitize_text_field( (string) $value ), 0, 128 );
		}
		return $meta;
	}
}
