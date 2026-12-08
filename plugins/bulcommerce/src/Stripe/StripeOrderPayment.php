<?php
/**
 * The payment logic shared by the classic gateway, the block checkout and the
 * webhook: turning an order into a Stripe PaymentIntent, reading an intent back
 * onto the order, and refunding.
 *
 * The order is marked paid exactly once — whichever arrives first, the buyer's
 * return or the webhook — guarded by a meta flag so a refresh or a duplicate
 * event never double-completes it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe;

final class StripeOrderPayment {

	/** Currencies Stripe charges without decimals, and with three. Everything else is two. */
	private const ZERO_DECIMAL  = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );
	private const THREE_DECIMAL = array( 'BHD', 'JOD', 'KWD', 'OMR', 'TND' );

	/** An amount in the currency's smallest unit, the way Stripe wants it (BGN/EUR → cents). */
	public static function amount_minor( float $amount, string $currency ): int {
		$currency = strtoupper( $currency );
		if ( in_array( $currency, self::ZERO_DECIMAL, true ) ) {
			return (int) round( $amount );
		}
		if ( in_array( $currency, self::THREE_DECIMAL, true ) ) {
			// Stripe charges these in units of ten (the last digit must be zero).
			return (int) ( round( $amount * 100 ) * 10 );
		}
		return (int) round( $amount * 100 );
	}

	/** The inverse of amount_minor(): the currency's smallest unit back to a decimal amount. */
	public static function amount_from_minor( int $minor, string $currency ): float {
		$currency = strtoupper( $currency );
		if ( in_array( $currency, self::ZERO_DECIMAL, true ) ) {
			return (float) $minor;
		}
		if ( in_array( $currency, self::THREE_DECIMAL, true ) ) {
			return $minor / 1000;
		}
		return $minor / 100;
	}

	/**
	 * Build the PaymentIntent parameters. Pure (no order, no cart), so it can be unit-tested:
	 * the caller supplies the amount, currency and metadata, and a payment method to confirm.
	 *
	 * @param array<string,scalar>                                                                                         $metadata
	 * @param array{save_card?:bool,customer?:string,payment_method?:string,off_session?:bool,statement_descriptor?:string,return_url?:string,description?:string,receipt_email?:string} $context
	 * @return array<string,mixed>
	 */
	public static function intent_params( int $amount_minor, string $currency, array $metadata, array $context ): array {
		$params = array(
			'amount'         => $amount_minor,
			'currency'       => strtolower( $currency ),
			'capture_method' => 'automatic',
			'metadata'       => $metadata,
		);
		if ( '' !== ( $context['description'] ?? '' ) ) {
			$params['description'] = $context['description'];
		}
		if ( '' !== ( $context['receipt_email'] ?? '' ) ) {
			$params['receipt_email'] = $context['receipt_email'];
		}
		if ( '' !== ( $context['statement_descriptor'] ?? '' ) ) {
			$params['statement_descriptor_suffix'] = $context['statement_descriptor'];
		}
		if ( '' !== ( $context['customer'] ?? '' ) ) {
			$params['customer'] = $context['customer'];
		}
		if ( ! empty( $context['save_card'] ) && '' !== ( $context['customer'] ?? '' ) ) {
			$params['setup_future_usage'] = 'off_session';
		}
		// Which methods the intent offers. With Link on, Stripe decides them (automatic_payment_methods):
		// the card, any eligible local methods and Link's own "save your info" sign-up. With Link off, the
		// intent is prepared for the card method alone - no Link, no foreign local methods. Either way a
		// wallet (Apple Pay / Google Pay) resolves to a card, so the card-only intent accepts it; the
		// wallet buttons come from the Express Checkout Element, not from this intent's method list.
		// Defaults to on when the caller does not say, so existing callers are unchanged; the checkout
		// passes the merchant's setting explicitly.
		$link = ! array_key_exists( 'link', $context ) || ! empty( $context['link'] );
		if ( '' !== ( $context['payment_method'] ?? '' ) ) {
			// A payment method the buyer already picked (a new card from the Payment Element,
			// or a saved one): confirm it now, server-side. Redirects are switched off (or the
			// card method is used alone) because the method was created in the browser, so any
			// 3-D Secure step is handled there by Stripe.js (use_stripe_sdk) rather than by a redirect.
			//
			// Capture is left manual by default: the money is only authorised while the buyer is
			// on the checkout, and captured once the order actually exists, so a failed or
			// abandoned checkout never strands a charge. A caller that already has the order
			// (the saved-card server charge) asks for immediate capture.
			$params['payment_method'] = $context['payment_method'];
			$params['confirm']        = true;
			$params['capture_method'] = $context['capture_method'] ?? 'manual';
			if ( $link ) {
				$params['automatic_payment_methods'] = array( 'enabled' => true, 'allow_redirects' => 'never' );
			} else {
				$params['payment_method_types'] = array( 'card' );
			}
			if ( ! empty( $context['off_session'] ) ) {
				$params['off_session'] = true; // an off-session charge cannot run a browser 3-D Secure step
			} else {
				$params['use_stripe_sdk'] = true;
			}
		} elseif ( $link ) {
			$params['automatic_payment_methods'] = array( 'enabled' => true );
		} else {
			$params['payment_method_types'] = array( 'card' );
		}
		return $params;
	}

	/**
	 * Read an intent onto its order: mark it paid on success, note a failure. Idempotent.
	 *
	 * Returns false only when the order could not be settled now because another request held the lock, so
	 * the caller can ask to be given the event again; every other outcome, including having nothing to do,
	 * is true.
	 *
	 * @param array<string,mixed> $intent
	 */
	public static function apply_intent( array $intent, ?\WC_Order $order = null ): bool {
		$order = $order ?: self::order_of_intent( $intent );
		if ( ! $order instanceof \WC_Order ) {
			return true; // no order of ours: there is nothing to come back to
		}
		$status = (string) ( $intent['status'] ?? '' );
		$charge = self::latest_charge_id( $intent );

		// Serialise completion across the racing sources (the buyer's return, the thank-you page
		// and the webhook), so an order is never completed or failed twice.
		$lock = 'bulcom_stripe_' . $order->get_id();
		if ( ! self::lock( $lock ) ) {
			// Another request is settling this order and did not let go within the wait. Nothing has been
			// applied, so say so: the webhook then asks Stripe to deliver the event again rather than
			// answering 200 and leaving a captured payment on an order that stays pending.
			return false;
		}
		try {
			$order = wc_get_order( $order->get_id() ) ?: $order; // re-read under the lock
			if ( 'succeeded' === $status ) {
				if ( 'yes' === $order->get_meta( StripeSettings::META_PAID ) ) {
					return true; // already completed
				}
				$order->update_meta_data( StripeSettings::META_PAID, 'yes' );
				if ( '' !== $charge ) {
					$order->update_meta_data( StripeSettings::META_CHARGE, $charge );
				}
				// payment_complete moves the order to processing/completed and records the transaction id.
				$order->payment_complete( '' !== $charge ? $charge : (string) ( $intent['id'] ?? '' ) );
				$order->add_order_note( __( 'Stripe payment received.', 'bulcommerce' ) );
				// Flag, without blocking, when Stripe collected a different amount or currency than the order
				// total now says (e.g. the total was edited after the payment was started), the way the fiscal
				// path reconciles the printed amount: the payment stands, but the merchant is told to check it.
				$received = (int) ( $intent['amount_received'] ?? 0 );
				$expected = self::amount_minor( (float) $order->get_total(), $order->get_currency() );
				$paid_cur = strtoupper( (string) ( $intent['currency'] ?? '' ) );
				if ( $received > 0 && ( ( '' !== $paid_cur && $paid_cur !== $order->get_currency() ) || abs( $received - $expected ) > 1 ) ) {
					\BulCommerce\Support\Alerts::raise(
						sprintf(
							/* translators: 1: amount Stripe collected, 2: the order total */
							__( 'Stripe collected %1$s for this order, but its total is %2$s - check the payment against the order.', 'bulcommerce' ),
							wp_strip_all_tags( wc_price( self::amount_from_minor( $received, '' !== $paid_cur ? $paid_cur : $order->get_currency() ), array( 'currency' => '' !== $paid_cur ? $paid_cur : $order->get_currency() ) ) ),
							wp_strip_all_tags( wc_price( (float) $order->get_total(), array( 'currency' => $order->get_currency() ) ) )
						),
						$order
					);
				}
				$order->save();
				return true;
			}
			if ( 'processing' === $status ) {
				// Captured but not yet settled (a delayed method): hold it, do not mark it paid, so a
				// later payment_intent.payment_failed can still fail it and a success can still complete it.
				if ( 'yes' === $order->get_meta( StripeSettings::META_PAID ) || $order->has_status( array( 'on-hold', 'processing', 'completed' ) ) ) {
					return true;
				}
				if ( '' !== $charge ) {
					$order->update_meta_data( StripeSettings::META_CHARGE, $charge );
				}
				$order->update_status( 'on-hold', __( 'Stripe payment is processing; it will settle shortly.', 'bulcommerce' ) );
				return true;
			}
			if ( in_array( $status, array( 'requires_payment_method', 'canceled' ), true ) && ! $order->is_paid() && 'yes' !== $order->get_meta( StripeSettings::META_PAID ) ) {
				$reason = self::failure_reason( $intent );
				$order->update_status( 'failed', '' !== $reason ? sprintf( /* translators: %s: reason */ __( 'Stripe payment failed: %s', 'bulcommerce' ), $reason ) : __( 'Stripe payment failed.', 'bulcommerce' ) );
			}
			return true;
		} finally {
			self::unlock( $lock );
		}
	}

	/** A MySQL advisory lock so racing webhook/return/thank-you calls complete an order once. */
	private static function lock( string $name ): bool {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return true;
		}
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) );
	}

	private static function unlock( string $name ): void {
		global $wpdb;
		if ( isset( $wpdb ) ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	/**
	 * Retrieve the intent from Stripe and apply it — used on the thank-you page and after 3-D Secure,
	 * where the client only knows the intent id and the order must not be trusted from the browser.
	 *
	 * @throws StripeError
	 */
	public static function finalize( string $intent_id, StripeClient $client, ?\WC_Order $order = null ): array {
		$intent = $client->retrieve_payment_intent( $intent_id );
		self::apply_intent( $intent, $order );
		return $intent;
	}

	/**
	 * Refund part or all of an order's charge through Stripe.
	 *
	 * @return true|\WP_Error
	 */
	public static function refund( \WC_Order $order, ?float $amount, string $reason, StripeClient $client ) {
		$charge = (string) $order->get_meta( StripeSettings::META_CHARGE );
		$intent = (string) $order->get_meta( StripeSettings::META_INTENT );
		if ( '' === $charge && '' === $intent ) {
			return new \WP_Error( 'bulcom_stripe_refund', __( 'This order has no Stripe charge to refund.', 'bulcommerce' ) );
		}
		$params = array( 'metadata' => array( 'order_id' => $order->get_id() ) );
		if ( '' !== $charge ) {
			$params['charge'] = $charge;
		} else {
			$params['payment_intent'] = $intent;
		}
		if ( null !== $amount ) {
			$params['amount'] = self::amount_minor( $amount, $order->get_currency() );
		}
		$mapped = self::refund_reason( $reason );
		if ( '' !== $mapped ) {
			$params['reason'] = $mapped;
		}
		// A monotonic per-order counter that only ever grows (never reset when a WooCommerce refund line is
		// deleted): a retried request keeps the same key so Stripe dedups it, but every genuine new refund —
		// even the same amount after a deletion — gets a fresh key instead of colliding on the refund count.
		// Reading the counter, calling Stripe and writing the counter back must be one step. Two refunds of
		// the same amount that overlap - a double-click on "Refund", or a second tab - would otherwise both
		// read the same counter, send Stripe the same key, and get the first refund's answer back twice: each
		// call returns true, so WooCommerce records two refund lines for one refund actually made, and the
		// doubled get_total_refunded() goes on into the credit note, the NRA entry and the COD ledger. The
		// counter still advances only after Stripe has answered, so a retry of the same request keeps its key
		// and is deduplicated rather than refunding a second time.
		$lock = 'bulcom_stripe_refund_' . $order->get_id();
		if ( ! self::lock( $lock ) ) {
			return new \WP_Error( 'bulcom_stripe_refund', __( 'Another refund for this order is still going through. Please try again in a moment.', 'bulcommerce' ) );
		}
		try {
			$order = wc_get_order( $order->get_id() ) ?: $order; // re-read under the lock
			$seq   = (int) $order->get_meta( '_bulcom_stripe_refund_seq' );
			try {
				$key    = 'bulcom-rf-' . $order->get_id() . '-' . md5( (string) $amount . '|' . $seq );
				$refund = $client->create_refund( $params, $key );
			} catch ( StripeError $e ) {
				return new \WP_Error( 'bulcom_stripe_refund', $e->getMessage() );
			}
			$order->update_meta_data( '_bulcom_stripe_refund_seq', $seq + 1 );
			$order->save();
			$order->add_order_note(
				sprintf(
					/* translators: 1: amount, 2: refund id */
					__( 'Refunded %1$s through Stripe (%2$s).', 'bulcommerce' ),
					null !== $amount ? wp_strip_all_tags( wc_price( $amount, array( 'currency' => $order->get_currency() ) ) ) : wp_strip_all_tags( wc_price( (float) $order->get_total(), array( 'currency' => $order->get_currency() ) ) ),
					(string) ( $refund['id'] ?? '' )
				)
			);
			return true;
		} finally {
			self::unlock( $lock );
		}
	}

	/** The "reason" Stripe accepts, or '' to send none (WooCommerce reasons are free text). */
	private static function refund_reason( string $reason ): string {
		$reason = strtolower( $reason );
		if ( str_contains( $reason, 'fraud' ) ) {
			return 'fraudulent';
		}
		if ( str_contains( $reason, 'duplicate' ) ) {
			return 'duplicate';
		}
		return 'requested_by_customer';
	}

	/** @param array<string,mixed> $intent */
	public static function latest_charge_id( array $intent ): string {
		if ( is_array( $intent['latest_charge'] ?? null ) ) {
			return (string) ( $intent['latest_charge']['id'] ?? '' );
		}
		if ( is_string( $intent['latest_charge'] ?? null ) ) {
			return (string) $intent['latest_charge'];
		}
		// Older API shape: charges.data[0].id.
		$data = $intent['charges']['data'][0]['id'] ?? null;
		return is_string( $data ) ? $data : '';
	}

	/** @param array<string,mixed> $intent */
	private static function failure_reason( array $intent ): string {
		$error = is_array( $intent['last_payment_error'] ?? null ) ? $intent['last_payment_error'] : array();
		return (string) ( $error['message'] ?? '' );
	}

	/** @param array<string,mixed> $intent */
	private static function order_of_intent( array $intent ): ?\WC_Order {
		// The webhook route stays registered on a shop that has dropped WooCommerce, and an event from
		// its Stripe account still arrives. There is no order to find and wc_get_order() is not there to
		// ask: a fatal would answer Stripe with a 500 it would retry for days.
		if ( ! \BulCommerce\Store::has_woo() ) {
			return null;
		}
		$order_id = (int) ( $intent['metadata']['order_id'] ?? 0 );
		if ( $order_id <= 0 ) {
			// Writing order_id into the intent's metadata is best-effort and can fail; the order also
			// carries the intent id in its own meta (set before capture), so fall back to that binding.
			return StripeWebhook::order_by_intent( (string) ( $intent['id'] ?? '' ) );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return null;
		}
		// The order key in the metadata must match, so a spoofed event cannot target another order.
		$key = (string) ( $intent['metadata']['order_key'] ?? '' );
		if ( '' !== $key && ! hash_equals( $order->get_order_key(), $key ) ) {
			return null;
		}
		return $order;
	}
}
