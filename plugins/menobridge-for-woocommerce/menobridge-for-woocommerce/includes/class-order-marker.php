<?php
/**
 * The order marker (decision 7): a line added from the chat carries
 * _menobridge_source = chat, labelled for the owner and hidden from the
 * shopper by its leading underscore.
 *
 * @package MenoBridge_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Marks basket lines the chat added, and the order lines made from them.
 * The value is the word chat and nothing else: no conversation, no shopper,
 * nothing about her health (Global Constraints).
 */
final class MenoBridge_WC_Order_Marker {

	const CART_KEY = 'menobridge_source';
	const META_KEY = '_menobridge_source';
	const VALUE    = 'chat';

	/**
	 * Hooks the Store API, the checkout and the owner's order screen.
	 */
	public static function boot() {
		add_filter( 'woocommerce_store_api_add_to_cart_data', array( __CLASS__, 'mark_cart_item' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'mark_order_line' ), 10, 3 );
		add_filter( 'woocommerce_order_item_display_meta_key', array( __CLASS__, 'display_key' ), 10, 2 );
		add_filter( 'woocommerce_order_item_display_meta_value', array( __CLASS__, 'display_value' ), 10, 2 );
	}

	/**
	 * A Store API add carrying X-MenoBridge-Source: chat (cart-bridge.js)
	 * becomes a basket line of its own (D31).
	 *
	 * @param array           $data    The add-to-cart data.
	 * @param WP_REST_Request $request The Store API request.
	 * @return array
	 */
	public static function mark_cart_item( $data, $request ) {
		if ( is_array( $data ) && $request instanceof WP_REST_Request && self::VALUE === $request->get_header( 'x-menobridge-source' ) ) {
			$data['cart_item_data'] = isset( $data['cart_item_data'] ) && is_array( $data['cart_item_data'] ) ? $data['cart_item_data'] : array();
			$data['cart_item_data'][ self::CART_KEY ] = self::VALUE;
		}
		return $data;
	}

	/**
	 * Copies the mark to the order line. A set, not an add: block checkout
	 * runs this again on every draft of the order.
	 *
	 * @param WC_Order_Item_Product $item          The order line.
	 * @param string                $cart_item_key The basket line's key.
	 * @param array                 $values        The basket line.
	 */
	public static function mark_order_line( $item, $cart_item_key, $values ) {
		if ( is_array( $values ) && isset( $values[ self::CART_KEY ] ) && self::VALUE === $values[ self::CART_KEY ] ) {
			$item->update_meta_data( self::META_KEY, self::VALUE );
		}
	}

	/**
	 * The label on the owner's order screen.
	 *
	 * @param string $display_key The label.
	 * @param object $meta        The meta row.
	 * @return string
	 */
	public static function display_key( $display_key, $meta ) {
		return is_object( $meta ) && isset( $meta->key ) && self::META_KEY === $meta->key ? __( 'Source', 'menobridge-for-woocommerce' ) : $display_key;
	}

	/**
	 * The value on the owner's order screen.
	 *
	 * @param string $display_value The value.
	 * @param object $meta          The meta row.
	 * @return string
	 */
	public static function display_value( $display_value, $meta ) {
		return is_object( $meta ) && isset( $meta->key ) && self::META_KEY === $meta->key ? __( 'Added via MenoBridge chat', 'menobridge-for-woocommerce' ) : $display_value;
	}
}
