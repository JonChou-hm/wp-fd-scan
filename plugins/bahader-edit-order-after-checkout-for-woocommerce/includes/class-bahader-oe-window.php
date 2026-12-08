<?php
/**
 * Edit window rules and shared helpers.
 *
 * @package Bahader_Edit_Order
 */

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether an order can still be changed, and by whom.
 */
class Bahader_OE_Window {

	const META_ENDS    = '_bahader_oe_window_ends';
	const META_LOCKED  = '_bahader_oe_locked';
	const META_REQUEST = '_bahader_oe_address_request';

	/**
	 * Read a plugin option with a default.
	 *
	 * @param string $key     Option name without the bahader_oe_ prefix.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function opt( $key, $default = '' ) {
		return get_option( 'bahader_oe_' . $key, $default );
	}

	/**
	 * Whether a yes/no option is on.
	 *
	 * @param string $key     Option name without prefix.
	 * @param string $default Default 'yes' or 'no'.
	 * @return bool
	 */
	public static function on( $key, $default = 'yes' ) {
		return 'yes' === self::opt( $key, $default );
	}

	/**
	 * Window length in minutes (5 to 1440).
	 *
	 * @return int
	 */
	public static function minutes() {
		$minutes = (int) self::opt( 'window_minutes', 60 );
		return max( 5, min( 1440, $minutes ) );
	}

	/**
	 * Statuses in which customers may change an order.
	 *
	 * @return string[]
	 */
	public static function editable_statuses() {
		return (array) apply_filters( 'bahader_oe_editable_statuses', array( 'bahader-oe-open', 'processing', 'on-hold' ) );
	}

	/**
	 * Unix time when the window closes.
	 *
	 * @param WC_Order $order Order.
	 * @return int
	 */
	public static function ends_at( $order ) {
		$stored = (int) $order->get_meta( self::META_ENDS );
		if ( $stored > 0 ) {
			return $stored;
		}
		$created = $order->get_date_created();
		return $created ? $created->getTimestamp() + self::minutes() * MINUTE_IN_SECONDS : 0;
	}

	/**
	 * Store the window end on the order so later setting changes don't move it.
	 *
	 * @param WC_Order $order Order.
	 * @return int The stored end time.
	 */
	public static function stamp( $order ) {
		$ends = (int) $order->get_meta( self::META_ENDS );
		if ( $ends <= 0 ) {
			$ends = self::ends_at( $order );
			$order->update_meta_data( self::META_ENDS, $ends );
			$order->save();
		}
		return $ends;
	}

	/**
	 * Whether the edit window is open for this order.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_open( $order ) {
		if ( ! $order instanceof WC_Order || ! self::on( 'enabled' ) ) {
			return false;
		}
		if ( ! $order->has_status( self::editable_statuses() ) ) {
			return false;
		}
		if ( $order->get_meta( self::META_LOCKED ) ) {
			return false;
		}
		$open = time() < self::ends_at( $order );
		return (bool) apply_filters( 'bahader_oe_window_is_open', $open, $order );
	}

	/**
	 * Whether the current visitor may edit this order.
	 *
	 * Logged-in customers must own the order. Guest orders need the order key,
	 * the same credential WooCommerce uses for the order-received page.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $key   Order key supplied by the visitor.
	 * @return bool
	 */
	public static function user_can_edit( $order, $key = '' ) {
		$customer_id = (int) $order->get_customer_id();
		if ( $customer_id > 0 ) {
			return get_current_user_id() === $customer_id;
		}
		return '' !== $key && hash_equals( $order->get_order_key(), (string) $key );
	}

	/**
	 * Link to the page where the customer can make changes.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function edit_url( $order ) {
		$url = $order->get_customer_id() ? $order->get_view_order_url() : $order->get_checkout_order_received_url();
		return $url . '#bahader-oe-panel';
	}

	/**
	 * Close time formatted in the site's timezone.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function ends_label( $order ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), self::ends_at( $order ) );
	}

	/**
	 * Take a short lock on an order so two submissions can't change it at the same time.
	 * add_option() is atomic: it fails if the row already exists.
	 *
	 * @param int $order_id Order ID.
	 * @return bool True if the lock was taken.
	 */
	public static function lock( $order_id ) {
		$name = 'bahader_oe_lock_' . (int) $order_id;
		if ( add_option( $name, time(), '', 'no' ) ) {
			return true;
		}
		// Clear a lock left behind by a crashed request.
		$taken = (int) get_option( $name );
		if ( $taken && $taken < time() - 60 ) {
			delete_option( $name );
			return add_option( $name, time(), '', 'no' );
		}
		return false;
	}

	/**
	 * Release the order lock.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function unlock( $order_id ) {
		delete_option( 'bahader_oe_lock_' . (int) $order_id );
	}

	/**
	 * Email the store admin about an order.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $subject Subject line.
	 * @param string   $message Plain text message.
	 */
	public static function notify_admin( $order, $subject, $message ) {
		$to = apply_filters( 'bahader_oe_admin_email', get_option( 'admin_email' ), $order );
		if ( ! $to ) {
			return;
		}
		$link    = $order->get_edit_order_url();
		$message = $message . "\n\n" . sprintf(
			/* translators: %s: order admin URL */
			__( 'Open the order: %s', 'bahader-edit-order-after-checkout-for-woocommerce' ),
			$link
		);
		$mailer = WC()->mailer();
		$mailer->send( $to, $subject, $mailer->wrap_message( $subject, wpautop( esc_html( $message ) ) ) );
	}
}
