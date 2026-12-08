<?php
/**
 * Turns plain arrays (built by Potatos_Extract from a WooCommerce order or user) into the payloads PotatOS expects.
 *
 * PURE: no WordPress or WooCommerce calls, so tests/mapper-test.php can run it with plain PHP. Money is handled in
 * whole cents (integers) to avoid float drift. Messages here are English codes' defaults; the sync layer translates
 * them by code.
 *
 * @package PotatOS_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Potatos_Mapper {

	/** Statuses that are never sent (drafts and the bin). */
	const NEVER_STATUSES = array( 'checkout-draft', 'auto-draft', 'trash' );

	/**
	 * Cut a string to a length (in characters) after trimming.
	 *
	 * @param mixed $value  Anything stringable.
	 * @param int   $length Maximum characters.
	 * @return string
	 */
	public static function cut( $value, $length ) {
		$value = trim( (string) $value );
		if ( function_exists( 'mb_substr' ) ) {
			return trim( mb_substr( $value, 0, $length, 'UTF-8' ) );
		}
		return trim( substr( $value, 0, $length ) );
	}

	/**
	 * Money string ("1234.5") to whole cents.
	 *
	 * @param mixed $value Number or numeric string.
	 * @return int
	 */
	public static function cents( $value ) {
		if ( '' === $value || null === $value ) {
			return 0;
		}
		return (int) round( ( (float) $value ) * 100 );
	}

	/**
	 * Cents to "123.45".
	 *
	 * @param int $cents Amount in cents.
	 * @return string
	 */
	public static function money( $cents ) {
		$sign = $cents < 0 ? '-' : '';
		$abs  = abs( (int) $cents );
		return $sign . intdiv( $abs, 100 ) . '.' . str_pad( (string) ( $abs % 100 ), 2, '0', STR_PAD_LEFT );
	}

	/**
	 * WooCommerce status to PotatOS status.
	 *
	 * @param string $status Status without the "wc-" prefix.
	 * @return string
	 */
	public static function status( $status ) {
		switch ( $status ) {
			case 'pending':
			case 'on-hold':
				return 'pending';
			case 'processing':
				return 'processing';
			case 'completed':
				return 'completed';
			case 'cancelled':
			case 'refunded':
			case 'failed':
				return 'cancelled';
			default:
				return 'processing';
		}
	}

	/**
	 * Payment status.
	 *
	 * @param array $o Order array.
	 * @return string
	 */
	public static function payment_status( array $o ) {
		$status = isset( $o['status'] ) ? $o['status'] : '';
		$total  = self::cents( isset( $o['total'] ) ? $o['total'] : 0 );
		$refund = self::cents( isset( $o['total_refunded'] ) ? $o['total_refunded'] : 0 );
		if ( 'refunded' === $status || ( $total > 0 && $refund >= $total ) ) {
			return 'refunded';
		}
		$method = isset( $o['payment_method_id'] ) ? $o['payment_method_id'] : '';
		if ( 'cod' === $method ) {
			// WooCommerce sets a paid date on COD orders at "processing"; cash is only in hand once completed.
			return 'completed' === $status ? 'paid' : 'unpaid';
		}
		return ! empty( $o['date_paid'] ) ? 'paid' : 'unpaid';
	}

	/**
	 * First non-empty value.
	 *
	 * @param array  $a    Array.
	 * @param string $key  Key.
	 * @return string
	 */
	private static function get( $a, $key ) {
		return isset( $a[ $key ] ) ? trim( (string) $a[ $key ] ) : '';
	}

	/**
	 * Name from an address array.
	 *
	 * @param array $a Address array.
	 * @return string
	 */
	private static function person( $a ) {
		return trim( self::get( $a, 'first_name' ) . ' ' . self::get( $a, 'last_name' ) );
	}

	/**
	 * Address array to the PotatOS address object.
	 *
	 * @param array $a Address array with address_1, address_2, city, state, state_name, postcode, country.
	 * @return array
	 */
	public static function address( array $a ) {
		$line1 = self::get( $a, 'address_1' );
		$line2 = self::get( $a, 'address_2' );
		if ( '' !== $line2 ) {
			$line1 = '' !== $line1 ? $line1 . ', ' . $line2 : $line2;
		}
		$region = self::get( $a, 'state_name' );
		if ( '' === $region ) {
			$region = self::get( $a, 'state' );
		}
		return array(
			'line1'       => self::cut( $line1, 200 ),
			'city'        => self::cut( self::get( $a, 'city' ), 200 ),
			'region'      => self::cut( $region, 200 ),
			'postal_code' => self::cut( self::get( $a, 'postcode' ), 200 ),
			'country'     => self::cut( self::get( $a, 'country' ), 200 ),
		);
	}

	/**
	 * Build the order payload.
	 *
	 * @param array $o Order array (see tests/mapper-test.php for the shape).
	 * @return array {action: send|skip|never, code, message, payload}
	 */
	public static function order( array $o ) {
		$type   = isset( $o['type'] ) ? $o['type'] : 'shop_order';
		$status = isset( $o['status'] ) ? $o['status'] : '';
		if ( 'shop_order' !== $type || in_array( $status, self::NEVER_STATUSES, true ) ) {
			return array( 'action' => 'never', 'code' => 'never', 'message' => 'Not an order that is sent.', 'payload' => null );
		}

		$billing  = isset( $o['billing'] ) && is_array( $o['billing'] ) ? $o['billing'] : array();
		$shipping = isset( $o['shipping'] ) && is_array( $o['shipping'] ) ? $o['shipping'] : array();

		$phone = self::get( $billing, 'phone' );
		if ( '' === $phone ) {
			$phone = self::get( $shipping, 'phone' );
		}
		if ( '' === $phone ) {
			return self::skip( 'phone_required', 'No phone number on this order: PotatOS knows customers by phone' );
		}

		// Items.
		$items       = array();
		$items_cents = 0;
		$discount    = self::cents( isset( $o['discount_total'] ) ? $o['discount_total'] : 0 );
		$raw_items   = isset( $o['items'] ) && is_array( $o['items'] ) ? $o['items'] : array();
		foreach ( $raw_items as $it ) {
			$qty = isset( $it['quantity'] ) ? (int) $it['quantity'] : 0;
			if ( $qty < 1 ) {
				continue;
			}
			$sub   = self::cents( isset( $it['subtotal'] ) ? $it['subtotal'] : 0 );
			$unit  = (int) round( $sub / $qty );
			$line  = array(
				'name'       => self::cut( self::get( $it, 'name' ), 200 ),
				'quantity'   => $qty,
				'unit_price' => self::money( max( 0, $unit ) ),
			);
			if ( '' === $line['name'] ) {
				$line['name'] = '-';
			}
			$variant = self::cut( self::get( $it, 'variant' ), 100 );
			if ( '' !== $variant ) {
				$line['variant'] = $variant;
			}
			$sku = self::cut( self::get( $it, 'sku' ), 64 );
			if ( '' !== $sku ) {
				$line['sku'] = $sku;
			}
			$items[]      = $line;
			$items_cents += max( 0, $unit ) * $qty;
		}
		$fees = isset( $o['fees'] ) && is_array( $o['fees'] ) ? $o['fees'] : array();
		foreach ( $fees as $fee ) {
			$amount = self::cents( isset( $fee['total'] ) ? $fee['total'] : 0 );
			if ( $amount > 0 ) {
				$name = self::cut( self::get( $fee, 'name' ), 200 );
				$items[]      = array(
					'name'       => '' !== $name ? $name : '-',
					'quantity'   => 1,
					'unit_price' => self::money( $amount ),
				);
				$items_cents += $amount;
			} elseif ( $amount < 0 ) {
				$discount += -$amount;
			}
		}

		if ( 0 === count( $items ) ) {
			return self::skip( 'no_items', 'This order has no lines.' );
		}
		if ( count( $items ) > 100 ) {
			return self::skip( 'too_many_items', 'This order has more than 100 lines: PotatOS takes at most 100.' );
		}
		if ( $discount > $items_cents ) {
			return self::skip( 'discount_too_large', 'The discount is larger than the items.' );
		}

		$shipping_fee = max( 0, self::cents( isset( $o['shipping_total'] ) ? $o['shipping_total'] : 0 ) );
		$tax          = max( 0, self::cents( isset( $o['total_tax'] ) ? $o['total_tax'] : 0 ) );
		$computed     = $items_cents - $discount + $shipping_fee + $tax;
		$woo_total    = self::cents( isset( $o['total'] ) ? $o['total'] : 0 );

		// Customer.
		$name = self::person( $billing );
		if ( '' === $name ) {
			$name = self::person( $shipping );
		}
		if ( '' === $name ) {
			$name = self::get( $billing, 'company' );
		}
		if ( '' === $name ) {
			$name = isset( $o['fallback_name'] ) && '' !== $o['fallback_name'] ? $o['fallback_name'] : 'Customer';
		}
		$customer = array(
			'name'  => self::cut( $name, 100 ),
			'phone' => self::cut( $phone, 50 ),
		);
		$email = self::get( $billing, 'email' );
		if ( '' !== $email ) {
			$customer['email'] = self::cut( $email, 200 );
		}
		$ship_addr = ( '' !== self::get( $shipping, 'address_1' ) ) ? $shipping : $billing;
		$customer['address'] = self::address( $ship_addr );

		// Order.
		$number = isset( $o['number'] ) && '' !== (string) $o['number'] ? (string) $o['number'] : (string) $o['id'];
		$method = self::get( $o, 'payment_method_title' );
		if ( '' === $method ) {
			$method = self::get( $o, 'payment_method_id' );
		}
		$payload = array(
			'id'             => (string) $o['id'],
			'number'         => self::cut( $number, 40 ),
			'placed_at'      => gmdate( 'Y-m-d\TH:i:s\Z', (int) ( isset( $o['date_created'] ) ? $o['date_created'] : time() ) ),
			'status'         => self::status( $status ),
			'payment_status' => self::payment_status( $o ),
			'payment_method' => self::cut( $method, 60 ),
			'currency'       => strtoupper( self::get( $o, 'currency' ) ),
			'customer'       => $customer,
			'items'          => $items,
			'shipping_fee'   => self::money( $shipping_fee ),
			'discount'       => self::money( $discount ),
			'tax'            => self::money( $tax ),
			'tax_inclusive'  => false,
			'note'           => self::cut( self::get( $o, 'customer_note' ), 1000 ),
		);
		// PotatOS refuses a total that differs by more than 0.01 from its own sum; leave it out then.
		if ( abs( $computed - $woo_total ) <= 1 ) {
			$payload['total'] = self::money( $woo_total );
		}

		return array( 'action' => 'send', 'code' => '', 'message' => '', 'payload' => $payload );
	}

	/**
	 * Build the customer payload for a registered user.
	 *
	 * @param array $u User array: first_name, last_name, display_name, email, billing (address array), fallback_name.
	 * @return array {action: send|skip, code, message, payload}
	 */
	public static function customer( array $u ) {
		$billing = isset( $u['billing'] ) && is_array( $u['billing'] ) ? $u['billing'] : array();
		$phone   = self::get( $billing, 'phone' );
		if ( '' === $phone ) {
			return array( 'action' => 'skip', 'code' => 'phone_required', 'message' => '', 'payload' => null );
		}
		$name = self::person( $billing );
		if ( '' === $name ) {
			$name = self::person( $u );
		}
		if ( '' === $name ) {
			$name = self::get( $billing, 'company' );
		}
		if ( '' === $name ) {
			$name = self::get( $u, 'display_name' );
		}
		if ( '' === $name ) {
			$name = isset( $u['fallback_name'] ) && '' !== $u['fallback_name'] ? $u['fallback_name'] : 'Customer';
		}
		$payload = array(
			'name'    => self::cut( $name, 100 ),
			'phone'   => self::cut( $phone, 50 ),
			'address' => self::address( $billing ),
		);
		$email = self::get( $billing, 'email' );
		if ( '' === $email ) {
			$email = self::get( $u, 'email' );
		}
		if ( '' !== $email ) {
			$payload['email'] = self::cut( $email, 200 );
		}
		return array( 'action' => 'send', 'code' => '', 'message' => '', 'payload' => $payload );
	}

	/**
	 * A skip answer.
	 *
	 * @param string $code    Code.
	 * @param string $message English message.
	 * @return array
	 */
	private static function skip( $code, $message ) {
		return array( 'action' => 'skip', 'code' => $code, 'message' => $message, 'payload' => null );
	}
}
