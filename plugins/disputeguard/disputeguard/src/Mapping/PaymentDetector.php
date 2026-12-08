<?php
/**
 * Detects the payment processor and processor identifiers for an order.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Mapping;

defined( 'ABSPATH' ) || exit;

/**
 * Gateway-aware extraction of OrderInput.payment (connect-protocol.md §3 "Payment identifiers").
 *
 * Only uses $order->get_payment_method(), get_payment_method_title(), get_transaction_id() and
 * get_meta() so it works with HPOS and with test doubles.
 */
class PaymentDetector {

	const FAMILY_STRIPE      = 'stripe';
	const FAMILY_WOOPAYMENTS = 'woopayments';
	const FAMILY_PAYPAL      = 'paypal';
	const FAMILY_SQUARE      = 'square';
	const FAMILY_BRAINTREE   = 'braintree';
	const FAMILY_AUTHNET     = 'authorize_net';
	const FAMILY_OTHER       = 'other';

	/**
	 * Gateway family for a WooCommerce gateway id.
	 *
	 * @param string $gateway_id Payment method id, e.g. "stripe", "stripe_sepa", "woocommerce_payments".
	 */
	public function family( string $gateway_id ): string {
		$id = strtolower( trim( $gateway_id ) );

		if ( '' === $id ) {
			return self::FAMILY_OTHER;
		}
		if ( 'woocommerce_payments' === $id || 0 === strpos( $id, 'woocommerce_payments_' ) ) {
			return self::FAMILY_WOOPAYMENTS;
		}
		if ( 'stripe' === $id || 0 === strpos( $id, 'stripe_' ) ) {
			return self::FAMILY_STRIPE;
		}
		if ( 0 === strpos( $id, 'ppcp' ) || in_array( $id, array( 'paypal', 'ppec_paypal', 'paypal_express', 'paypal_pro', 'paypal_pro_payflow' ), true ) ) {
			return self::FAMILY_PAYPAL;
		}
		if ( 0 === strpos( $id, 'square' ) ) {
			return self::FAMILY_SQUARE;
		}
		if ( 0 === strpos( $id, 'braintree' ) ) {
			return self::FAMILY_BRAINTREE;
		}
		if ( 0 === strpos( $id, 'authorize_net' ) ) {
			return self::FAMILY_AUTHNET;
		}

		return self::FAMILY_OTHER;
	}

	/**
	 * DisputeGuard processor for a gateway family.
	 *
	 * @param string $family Family constant.
	 */
	public function processor_for_family( string $family ): string {
		switch ( $family ) {
			case self::FAMILY_STRIPE:
			case self::FAMILY_WOOPAYMENTS:
				return 'stripe';
			case self::FAMILY_PAYPAL:
				return 'paypal';
			case self::FAMILY_SQUARE:
				return 'square';
			case self::FAMILY_BRAINTREE:
				return 'braintree';
			case self::FAMILY_AUTHNET:
				return 'authorize_net';
			default:
				return 'other';
		}
	}

	/**
	 * Build OrderInput.payment. Null values are omitted (upserts leave omitted fields untouched).
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<string, string>
	 */
	public function detect( $order ): array {
		$gateway = (string) $order->get_payment_method();
		$family  = $this->family( $gateway );
		$txn     = trim( (string) $order->get_transaction_id() );

		$payment = array(
			'processor'         => $this->processor_for_family( $family ),
			'charge_id'         => null,
			'payment_intent_id' => null,
			'transaction_id'    => null,
			'customer_id'       => null,
			'method'            => $this->method( $gateway, $family ),
			'card_brand'        => null,
			'card_last4'        => null,
			'wallet'            => $this->wallet( $gateway, (string) $order->get_payment_method_title() ),
		);

		switch ( $family ) {
			case self::FAMILY_STRIPE:
				// WooCommerce Stripe Gateway: transaction id is the charge (ch_/py_), intent in meta.
				// "_payment_intent_id" covers Payment Plugins for Stripe (stripe_cc, stripe_applepay…).
				$payment['payment_intent_id'] = self::meta( $order, '_stripe_intent_id' ) ?? self::meta( $order, '_payment_intent_id' );
				$payment['customer_id']       = self::meta( $order, '_stripe_customer_id' );
				$payment                      = $this->assign_stripe_id( $payment, $txn );
				break;

			case self::FAMILY_WOOPAYMENTS:
				// WooPayments: transaction id is usually the intent (pi_); charge in meta.
				$payment['payment_intent_id'] = self::meta( $order, '_intent_id' );
				$payment['charge_id']         = self::meta( $order, '_charge_id' );
				$payment['customer_id']       = self::meta( $order, '_stripe_customer_id' );
				$payment                      = $this->assign_stripe_id( $payment, $txn );
				break;

			case self::FAMILY_SQUARE:
			case self::FAMILY_BRAINTREE:
			case self::FAMILY_AUTHNET:
				// SkyVerge framework gateways store "_wc_{gateway_id}_*" meta.
				$prefix                    = '_wc_' . $gateway . '_';
				$payment['transaction_id'] = '' !== $txn ? $txn : self::meta( $order, $prefix . 'trans_id' );
				$payment['customer_id']    = self::meta( $order, $prefix . 'customer_id' );
				$payment['card_brand']     = self::normalize_brand( self::meta( $order, $prefix . 'card_type' ) );
				$payment['card_last4']     = self::last4( self::meta( $order, $prefix . 'account_four' ) );
				break;

			case self::FAMILY_PAYPAL:
				$payment['transaction_id'] = '' !== $txn ? $txn : null;
				break;

			default:
				// Unknown gateway: still recognise Stripe-shaped identifiers (other Stripe plugins).
				$payment = $this->assign_stripe_id( $payment, $txn );
				if ( null !== $payment['charge_id'] || null !== $payment['payment_intent_id'] ) {
					$payment['processor'] = 'stripe';
				} elseif ( '' !== $txn ) {
					$payment['transaction_id'] = $txn;
				}
				break;
		}

		/**
		 * Filters detected payment identifiers.
		 *
		 * @param array     $payment Payment array (nulls are stripped afterwards).
		 * @param \WC_Order $order   Order.
		 * @param string    $family  Gateway family.
		 */
		$payment = (array) apply_filters( 'disputeguard_payment_identifiers', $payment, $order, $family );

		return array_filter(
			$payment,
			static function ( $value ) {
				return null !== $value && '' !== $value;
			}
		);
	}

	/**
	 * Gateway-specific identifiers that have no OrderInput.payment field (stored in metadata).
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<string, string>
	 */
	public function metadata( $order ): array {
		$family = $this->family( (string) $order->get_payment_method() );
		$meta   = array();

		if ( self::FAMILY_PAYPAL === $family ) {
			$paypal_order = self::meta( $order, '_ppcp_paypal_order_id' );
			if ( null !== $paypal_order ) {
				$meta['paypal_order_id'] = $paypal_order;
			}
		}
		if ( self::FAMILY_STRIPE === $family ) {
			$source = self::meta( $order, '_stripe_source_id' );
			if ( null !== $source ) {
				$meta['stripe_payment_method_id'] = $source;
			}
		}
		if ( self::FAMILY_WOOPAYMENTS === $family ) {
			$method = self::meta( $order, '_payment_method_id' );
			if ( null !== $method ) {
				$meta['stripe_payment_method_id'] = $method;
			}
		}

		return $meta;
	}

	/**
	 * Place a Stripe-shaped id into charge_id / payment_intent_id when not already known.
	 *
	 * @param array<string, string|null> $payment Payment.
	 * @param string                     $id      Candidate id.
	 * @return array<string, string|null>
	 */
	private function assign_stripe_id( array $payment, string $id ): array {
		if ( '' === $id ) {
			return $payment;
		}
		if ( self::is_charge_id( $id ) ) {
			if ( null === $payment['charge_id'] ) {
				$payment['charge_id'] = $id;
			}
		} elseif ( self::is_intent_id( $id ) ) {
			if ( null === $payment['payment_intent_id'] ) {
				$payment['payment_intent_id'] = $id;
			}
		} elseif ( null === $payment['transaction_id'] ) {
			$payment['transaction_id'] = $id;
		}
		return $payment;
	}

	/**
	 * Stripe charge id (ch_…) or payment id (py_…).
	 *
	 * @param string $id Id.
	 */
	public static function is_charge_id( string $id ): bool {
		return (bool) preg_match( '/^(ch|py)_[A-Za-z0-9]+$/', $id );
	}

	/**
	 * Stripe PaymentIntent id (pi_…).
	 *
	 * @param string $id Id.
	 */
	public static function is_intent_id( string $id ): bool {
		return (bool) preg_match( '/^pi_[A-Za-z0-9]+$/', $id );
	}

	/**
	 * Payment method (card, paypal, sepa…).
	 *
	 * @param string $gateway Gateway id.
	 * @param string $family  Family.
	 */
	private function method( string $gateway, string $family ): ?string {
		$gateway = strtolower( $gateway );
		switch ( $family ) {
			case self::FAMILY_STRIPE:
				if ( 'stripe' === $gateway || 'stripe_cc' === $gateway ) {
					return 'card';
				}
				return substr( $gateway, strlen( 'stripe_' ) );
			case self::FAMILY_WOOPAYMENTS:
				return 'woocommerce_payments' === $gateway ? 'card' : substr( $gateway, strlen( 'woocommerce_payments_' ) );
			case self::FAMILY_PAYPAL:
				if ( false !== strpos( $gateway, 'credit-card' ) || false !== strpos( $gateway, 'card-button' ) ) {
					return 'card';
				}
				return 'paypal';
			case self::FAMILY_SQUARE:
				return 'square_cash_app_pay' === $gateway ? 'cash_app_pay' : 'card';
			case self::FAMILY_BRAINTREE:
				return 'braintree_paypal' === $gateway ? 'paypal' : 'card';
			case self::FAMILY_AUTHNET:
				return false !== strpos( $gateway, 'echeck' ) ? 'echeck' : 'card';
			default:
				return '' !== $gateway ? $gateway : null;
		}
	}

	/**
	 * Wallet from gateway id / title heuristics.
	 *
	 * @param string $gateway Gateway id.
	 * @param string $title   Payment method title shown to the customer.
	 */
	private function wallet( string $gateway, string $title ): ?string {
		$haystack = strtolower( $gateway . ' ' . $title );
		if ( false !== strpos( $haystack, 'apple pay' ) || false !== strpos( $haystack, 'applepay' ) ) {
			return 'apple_pay';
		}
		if ( false !== strpos( $haystack, 'google pay' ) || false !== strpos( $haystack, 'googlepay' ) ) {
			return 'google_pay';
		}
		if ( preg_match( '/\blink\b/', $haystack ) ) {
			return 'link';
		}
		return null;
	}

	/**
	 * Non-empty string meta or null.
	 *
	 * @param object $order Order.
	 * @param string $key   Meta key.
	 */
	private static function meta( $order, string $key ): ?string {
		$value = $order->get_meta( $key, true );
		if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
			return trim( (string) $value );
		}
		return null;
	}

	/**
	 * Normalise a card brand ("visa", "mastercard", "amex"…).
	 *
	 * @param string|null $brand Raw brand.
	 */
	private static function normalize_brand( ?string $brand ): ?string {
		if ( null === $brand ) {
			return null;
		}
		$brand = strtolower( str_replace( array( ' ', '-', '_' ), '', $brand ) );
		$map   = array(
			'americanexpress' => 'amex',
			'mc'              => 'mastercard',
			'dinersclub'      => 'diners',
		);
		return isset( $map[ $brand ] ) ? $map[ $brand ] : $brand;
	}

	/**
	 * Last four digits.
	 *
	 * @param string|null $value Raw value.
	 */
	private static function last4( ?string $value ): ?string {
		if ( null === $value ) {
			return null;
		}
		$digits = preg_replace( '/\D/', '', $value );
		return strlen( (string) $digits ) >= 4 ? substr( (string) $digits, -4 ) : null;
	}
}
