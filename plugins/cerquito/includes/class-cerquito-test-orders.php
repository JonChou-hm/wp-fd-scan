<?php
/**
 * Test orders: the store owner can flag one of their own orders as a Cerquito test.
 *
 * WooCommerce has no "test order" field (Shopify does), and a test order that the owner pays by
 * hand looks exactly like a real one. So the flag is explicit: order meta `_cerquito_test` = "yes",
 * set from the order screen with the order action "Mark as Cerquito test order" (and removed with
 * "Remove the Cerquito test mark"). A payment method is NEVER read as a test signal (cash on
 * delivery and bank transfer are real ways to pay in Mexico).
 *
 * The flag travels to Cerquito in the order payload (`meta_data`). Cerquito does not send a flagged
 * order to a print shop unless the store's connection allows test orders (a setting on Cerquito's
 * side, off by default), the same rule it applies to Shopify test orders.
 *
 * Security: WooCommerce verifies its own nonce and the user's capability before it runs an order
 * action; this class checks the capability again and only ever touches the order that action names.
 *
 * @package Cerquito_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cerquito_Test_Orders {

	const META   = '_cerquito_test';
	const MARK   = 'cerquito_mark_test';
	const UNMARK = 'cerquito_unmark_test';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ), 20, 1 );
		add_action( 'woocommerce_order_action_' . self::MARK, array( __CLASS__, 'mark' ), 10, 1 );
		add_action( 'woocommerce_order_action_' . self::UNMARK, array( __CLASS__, 'unmark' ), 10, 1 );
	}

	/**
	 * Is this order flagged as a Cerquito test?
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_test( $order ) {
		return $order instanceof WC_Order && 'yes' === (string) $order->get_meta( self::META );
	}

	/**
	 * Add the action to the "Order actions" box, only on orders that contain a Cerquito product
	 * of a connected store.
	 *
	 * @param array $actions Existing actions (slug => label).
	 * @return array
	 */
	public static function order_actions( $actions ) {
		if ( ! is_array( $actions ) || ! Cerquito_Settings::is_connected() || ! current_user_can( 'edit_shop_orders' ) ) {
			return $actions;
		}
		$order = isset( $GLOBALS['theorder'] ) ? $GLOBALS['theorder'] : null;
		if ( ! ( $order instanceof WC_Order ) || ! Cerquito_Products::order_has_cerquito_items( $order ) ) {
			return $actions;
		}
		if ( self::is_test( $order ) ) {
			$actions[ self::UNMARK ] = __( 'Remove the Cerquito test mark', 'cerquito' );
		} else {
			$actions[ self::MARK ] = __( 'Mark as Cerquito test order', 'cerquito' );
		}
		return $actions;
	}

	/**
	 * Order action: flag the order as a test.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function mark( $order ) {
		self::set( $order, true );
	}

	/**
	 * Order action: remove the flag.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function unmark( $order ) {
		self::set( $order, false );
	}

	/**
	 * Set or clear the flag, leave a private note, and tell Cerquito so it re-reads the order.
	 *
	 * @param WC_Order $order Order.
	 * @param bool     $test  True to flag, false to clear.
	 */
	private static function set( $order, $test ) {
		if ( ! current_user_can( 'edit_shop_orders' ) || ! ( $order instanceof WC_Order ) || ! Cerquito_Products::order_has_cerquito_items( $order ) ) {
			return;
		}
		if ( self::is_test( $order ) === $test ) {
			return;
		}
		if ( $test ) {
			$order->update_meta_data( self::META, 'yes' );
			$order->add_order_note( __( 'Marked as a Cerquito test order: Cerquito will not send it to a print shop unless test orders are allowed for this store.', 'cerquito' ) );
		} else {
			$order->delete_meta_data( self::META );
			$order->add_order_note( __( 'Cerquito test mark removed: Cerquito treats this order as a real one again.', 'cerquito' ) );
		}
		$order->save();
		Cerquito_Settings::log( 'info', $test ? 'test_flag_set' : 'test_flag_cleared', '#' . $order->get_order_number() );
		Cerquito_Webhooks::notify_updated( $order->get_id() );
	}
}
