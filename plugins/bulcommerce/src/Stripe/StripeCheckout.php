<?php
/**
 * The checkout-time glue shared by the classic and block checkouts.
 *
 * The browser prepares the payment before the order is placed: it asks Stripe.js
 * for a payment method (a new card from the Payment Element, or a saved one),
 * posts it here, and this creates and confirms a PaymentIntent for the cart. Any
 * 3-D Secure step is handled in the browser with the returned client secret. The
 * confirmed intent id is kept in the WooCommerce session — never trusted from the
 * browser — and read back when the order is finally placed.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe;

use BulCommerce\Shipping\Transport\WpHttpTransport;

final class StripeCheckout {

	public const NONCE          = 'bulcom_stripe';
	public const SESSION_INTENT = 'bulcom_stripe_intent';

	/**
	 * The two entry points the boot sequence names without loading this file.
	 *
	 * Everything here answers an admin-ajax call and nothing else, so the class is read when one of
	 * those calls actually arrives - not on every page of the shop, which is what registering an
	 * instance of it meant.
	 */
	public static function on_prepare(): void {
		( new self() )->ajax_prepare();
	}

	public static function on_amount(): void {
		( new self() )->ajax_amount();
	}

	/** Reject a stale/absent nonce with a clear, actionable message instead of a bare "-1" / 403. */
	private static function require_nonce(): void {
		// The nonce is not tied to the guest session (uid 0), so it is stable for all guests within its
		// tick — the only way it fails legitimately is a checkout page served from a full-page cache older
		// than the tick. Reject softly so the browser can prompt a refresh rather than showing a dead 403.
		if ( ! check_ajax_referer( self::NONCE, false, false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your checkout session has expired. Please refresh the page and try again.', 'bulcommerce' ), 'code' => 'nonce' ) );
		}
	}

	/** AJAX: the current cart total in minor units, so the wallet sheet shows the real amount. */
	public function ajax_amount(): void {
		self::require_nonce();
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_success( array( 'amount' => 0 ) );
		}
		WC()->cart->calculate_totals();
		$currency = get_woocommerce_currency();
		wp_send_json_success( array( 'amount' => StripeOrderPayment::amount_minor( (float) WC()->cart->get_total( 'edit' ), $currency ), 'currency' => strtolower( $currency ) ) );
	}

	private static ?StripeClient $client_override = null;

	/** Swap the Stripe client for a scripted one in tests; null restores the real one. */
	public static function use_client( ?StripeClient $client ): void {
		self::$client_override = $client;
	}

	/** The gateway's client for the current mode. */
	public static function client(): StripeClient {
		return self::$client_override ?? new StripeClient( new WpHttpTransport(), StripeSettings::secret_key() );
	}

	/**
	 * Reuse or create the shop's Stripe customer for a shopper. Kept on the user
	 * (test and live are separate Stripe accounts, so separate ids).
	 *
	 * @throws StripeError
	 */
	public static function ensure_customer( StripeClient $client, int $user_id, string $email, string $name ): string {
		$key = StripeSettings::customer_meta_key( StripeSettings::testmode() );
		if ( $user_id > 0 ) {
			$existing = (string) get_user_meta( $user_id, $key, true );
			if ( '' !== $existing ) {
				return $existing;
			}
		}
		// A stable key per user + mode, so two concurrent prepares (a double submit, two tabs) that both
		// read empty user-meta create one customer at Stripe, not two — the second call returns the first.
		$key_idem = $user_id > 0 ? 'bulcom-cust-' . $user_id . '-' . ( StripeSettings::testmode() ? 'test' : 'live' ) : '';
		$customer = $client->create_customer(
			array_filter(
				array(
					'email'    => $email,
					'name'     => $name,
					'metadata' => array( 'user_id' => $user_id, 'site_url' => home_url() ),
				)
			),
			$key_idem
		);
		$id = (string) ( $customer['id'] ?? '' );
		if ( $user_id > 0 && '' !== $id ) {
			update_user_meta( $user_id, $key, $id );
		}
		return $id;
	}

	/** The Stripe payment-method id behind a WooCommerce saved-card token, if it belongs to this shopper. */
	public static function token_pm( int $token_id, int $user_id ): string {
		$token = \WC_Payment_Tokens::get( $token_id );
		if ( ! $token instanceof \WC_Payment_Token || $token->get_user_id() !== $user_id || StripeSettings::GATEWAY_ID !== $token->get_gateway_id() ) {
			return '';
		}
		return (string) $token->get_token();
	}

	/** AJAX: prepare (create + confirm) the intent for the current cart. */
	public function ajax_prepare(): void {
		self::require_nonce();
		// This endpoint creates and confirms a real PaymentIntent, so throttle it: the guest nonce is shared,
		// so without a limit it is a card-testing surface (unlimited create+confirm against the live keys).
		if ( ! \BulCommerce\Support\RateLimit::hit(
			array(
				'stripe_prepare:ip:' . \BulCommerce\Support\RateLimit::client_ip() => 30,
				'stripe_prepare:all'                                                => 600,
			)
		) ) {
			wp_send_json_error( array( 'message' => __( 'Too many payment attempts. Please wait a moment and try again.', 'bulcommerce' ), 'code' => 'rate' ) );
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			wp_send_json_error( array( 'message' => __( 'Your cart is empty.', 'bulcommerce' ) ) );
		}
		// The confirmed intent is kept in the session; without one we would charge the card
		// and have nowhere to remember it, so refuse before charging rather than after.
		if ( ! WC()->session ) {
			wp_send_json_error( array( 'message' => __( 'Card payments are not available right now.', 'bulcommerce' ) ) );
		}
		if ( ! StripeSettings::ready() || ! \BulCommerce\Edition::entitled() ) {
			wp_send_json_error( array( 'message' => __( 'Card payments are not available right now.', 'bulcommerce' ) ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- require_nonce() above verifies it.
		$pm       = isset( $_POST['payment_method'] ) ? sanitize_text_field( wp_unslash( $_POST['payment_method'] ) ) : '';
		$token_id = isset( $_POST['token_id'] ) ? absint( $_POST['token_id'] ) : 0;
		$save     = ! empty( $_POST['save_card'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$user_id  = get_current_user_id();

		WC()->cart->calculate_totals();
		$currency = get_woocommerce_currency();
		$amount   = StripeOrderPayment::amount_minor( (float) WC()->cart->get_total( 'edit' ), $currency );
		if ( $amount <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'This cart cannot be paid by card.', 'bulcommerce' ) ) );
		}

		$client      = self::client();
		$off_session = false;
		try {
			if ( $token_id > 0 ) {
				$pm = self::token_pm( $token_id, $user_id );
				if ( '' === $pm ) {
					wp_send_json_error( array( 'message' => __( 'That saved card could not be used.', 'bulcommerce' ) ) );
				}
				$off_session = true;
				$save        = false; // already saved
			}
			if ( '' === $pm ) {
				wp_send_json_error( array( 'message' => __( 'No card was provided.', 'bulcommerce' ) ) );
			}
			// Only a logged-in shopper can keep a card and needs a stored customer; a guest
			// gets neither (a customer for a guest would be created and then orphaned).
			$save     = $save && $user_id > 0;
			$customer = $user_id > 0 ? self::ensure_customer( $client, $user_id, self::shopper_email(), self::shopper_name() ) : '';
			$context = array_filter(
				array(
					'payment_method'       => $pm,
					'off_session'          => $off_session,
					'save_card'            => $save,
					'customer'             => $customer,
					'statement_descriptor' => StripeSettings::statement_descriptor(),
					'return_url'           => wc_get_checkout_url(),
					'receipt_email'        => self::shopper_email(),
				),
				static fn( $v ) => '' !== $v && false !== $v
			);
			// array_filter dropped the booleans we need; put the real ones back.
			$context['save_card']   = $save;
			$context['off_session'] = $off_session;
			$context['link']        = StripeSettings::link_offered();
			$metadata = array(
				'user_id'   => $user_id,
				'cart_hash' => (string) WC()->cart->get_cart_hash(),
				'site_url'  => home_url(),
			);
			$intent = $client->create_payment_intent(
				StripeOrderPayment::intent_params( $amount, $currency, $metadata, $context ),
				'bulcom-prep-' . md5( self::SESSION_INTENT . '|' . $user_id . '|' . WC()->cart->get_cart_hash() . '|' . $amount . '|' . $pm )
			);
		} catch ( StripeError $e ) {
			self::log( $e );
			wp_send_json_error( array( 'message' => $e->buyer_message() ) );
		}

		// A previous attempt in this session (a different card entered, then re-submitted) authorised an
		// intent we are now replacing; release its hold so the buyer's funds are not tied up until Stripe
		// expires it. Best-effort: if it was already captured or cancelled, Stripe rejects the cancel.
		$previous_id = (string) ( ( (array) WC()->session->get( self::SESSION_INTENT ) )['id'] ?? '' );
		$new_id      = (string) ( $intent['id'] ?? '' );
		if ( '' !== $previous_id && $previous_id !== $new_id ) {
			try {
				$client->cancel_payment_intent( $previous_id );
			} catch ( StripeError $e ) {
				self::log( $e );
			}
		}

		WC()->session->set(
			self::SESSION_INTENT,
			array(
				'id'       => (string) ( $intent['id'] ?? '' ),
				'amount'   => $amount,
				'currency' => $currency,
				'save'     => $save,
				'customer' => $customer ?? '',
			)
		);
		wp_send_json_success(
			array(
				'intent_id'       => (string) ( $intent['id'] ?? '' ),
				'status'          => (string) ( $intent['status'] ?? '' ),
				'client_secret'   => (string) ( $intent['client_secret'] ?? '' ),
				'requires_action' => in_array( (string) ( $intent['status'] ?? '' ), array( 'requires_action', 'requires_confirmation' ), true ),
			)
		);
	}

	/**
	 * Whether a PaymentIntent the browser posted was really prepared for this shopper and this site (from
	 * the metadata the prepare step set) and is not already bound to another order. On the block checkout
	 * the Store API session is not the prepare step's session, so this stands in for the session binding
	 * there — without it a confirmed intent could not be settled onto the order.
	 *
	 * @param array<string,mixed> $intent
	 */
	private static function intent_belongs_here( array $intent, \WC_Order $order ): bool {
		$meta = is_array( $intent['metadata'] ?? null ) ? $intent['metadata'] : array();
		if ( (string) ( $meta['site_url'] ?? '' ) !== home_url() ) {
			return false;
		}
		if ( (int) ( $meta['user_id'] ?? -1 ) !== get_current_user_id() ) {
			return false;
		}
		$bound = (int) ( $meta['order_id'] ?? 0 );
		if ( 0 !== $bound ) {
			return $bound === $order->get_id();
		}
		// An absent order_id does not prove the intent is free: it is written to Stripe best-effort after the
		// intent is bound to the order (a failure there is only logged, because the order's own meta is the
		// binding that matters). So ask the shop's own orders too - otherwise a shopper whose first order lost
		// that write could place a second one, post the same intent, and have the second order marked paid on
		// the first one's single charge.
		$holder = StripeWebhook::order_by_intent( (string) ( $intent['id'] ?? '' ) );
		return ! $holder instanceof \WC_Order || $holder->get_id() === $order->get_id();
	}

	/**
	 * At order placement: verify the prepared intent belongs to this session and paid the
	 * right amount, bind it to the order, complete it and, if asked, save the card. Returns
	 * the WooCommerce process_payment result.
	 *
	 * @return array{result:string,redirect:string}
	 * @throws StripeError
	 */
	public static function complete_order( \WC_Order $order, string $posted_intent, int $token_id = 0 ): array {
		// The block checkout selected a saved card (its UI is core's, so nothing was prepared
		// in the browser): charge it server-side, off-session. This takes priority so a stale
		// intent from an abandoned new-card attempt earlier in the session is never used.
		if ( '' === $posted_intent && $token_id > 0 ) {
			return self::server_charge_token( $order, $token_id );
		}
		// A capture whose answer was lost (a timeout after Stripe took the money) leaves the order paid by
		// the webhook while the buyer sees a failure and submits again. Charging a second card for an order
		// already paid must never happen: send them on to the order instead.
		if ( 'yes' === $order->get_meta( StripeSettings::META_PAID ) || $order->is_paid() ) {
			if ( WC()->session ) {
				WC()->session->set( self::SESSION_INTENT, null );
			}
			return array( 'result' => 'success', 'redirect' => $order->get_checkout_order_received_url() );
		}
		$session   = (array) ( WC()->session ? WC()->session->get( self::SESSION_INTENT ) : array() );
		$intent_id = (string) ( $session['id'] ?? '' );
		$client    = self::client();
		// The browser tells us which intent it confirmed; when this session prepared one, it must match,
		// so a confirmed intent cannot be replayed onto a different order.
		if ( '' !== $intent_id && '' !== $posted_intent && ! hash_equals( $intent_id, $posted_intent ) ) {
			throw StripeError::config( __( 'The payment could not be matched to your checkout. Please try again.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( '' === $intent_id && '' !== $posted_intent ) {
			// The block checkout places the order through the Store API, whose session is not the one the
			// prepare step (an admin-ajax call) wrote to, so nothing was found above. Fall back to the intent
			// the browser confirmed, trusting it only after Stripe's own metadata shows it was prepared for
			// this shopper and this site and is not already bound to another order.
			$probe = $client->retrieve_payment_intent( $posted_intent );
			if ( self::intent_belongs_here( $probe, $order ) ) {
				$intent_id = (string) ( $probe['id'] ?? '' );
				$session   = array(
					'id'       => $intent_id,
					'save'     => 'off_session' === (string) ( $probe['setup_future_usage'] ?? '' ),
					'customer' => (string) ( $probe['customer'] ?? '' ),
				);
			}
		}
		if ( '' === $intent_id ) {
			throw StripeError::config( __( 'The payment could not be matched to your checkout. Please try again.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$intent = $client->retrieve_payment_intent( $intent_id );
		$status = (string) ( $intent['status'] ?? '' );
		// The money is only authorised until now; nothing is captured on a payment that did not
		// reach "requires_capture" (or that a retry/webhook already captured), so it is safe to stop.
		if ( ! in_array( $status, array( 'requires_capture', 'succeeded', 'processing' ), true ) ) {
			throw StripeError::card( __( 'The card payment was not completed. Please try again.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		// Bind the intent to the order — order meta and (before capturing) the intent's own metadata,
		// so the payment_intent.succeeded webhook can find the order even if this request then dies.
		$order->update_meta_data( StripeSettings::META_MODE, StripeSettings::testmode() ? 'test' : 'live' );
		if ( '' !== (string) ( $session['customer'] ?? '' ) ) {
			$order->update_meta_data( StripeSettings::META_CUSTOMER, (string) $session['customer'] );
		}
		$order->update_meta_data( StripeSettings::META_INTENT, $intent_id );
		$order->save();
		try {
			$client->update_payment_intent(
				$intent_id,
				array( 'metadata' => array( 'order_id' => $order->get_id(), 'order_number' => $order->get_order_number(), 'order_key' => $order->get_order_key() ) )
			);
		} catch ( StripeError $e ) {
			self::log( $e ); // not fatal: the order is already bound by its own meta
		}

		// Capture exactly the order total (never more than was authorised). This also makes a cart
		// change between preparing and placing harmless: the buyer is charged the real order total.
		if ( 'requires_capture' === $status ) {
			if ( 0 !== strcasecmp( (string) ( $intent['currency'] ?? '' ), $order->get_currency() ) ) {
				// The store currency changed between authorising the card and placing the order (a multi-currency
				// switcher). Capturing would charge in the authorised currency while the order is in another, so
				// release the authorisation and fail — the buyer pays again in the order's own currency.
				try {
					$client->cancel_payment_intent( $intent_id );
				} catch ( StripeError $e ) {
					self::log( $e );
				}
				if ( WC()->session ) {
					WC()->session->set( self::SESSION_INTENT, null );
				}
				throw StripeError::config( __( 'The store currency changed while you were paying. Please try again.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			$order_minor = StripeOrderPayment::amount_minor( (float) $order->get_total(), $order->get_currency() );
			$authorised  = (int) ( $intent['amount'] ?? 0 );
			$capture     = min( $order_minor, $authorised );
			if ( $capture <= 0 ) {
				// The order total fell to zero after the card was authorised (e.g. a 100% coupon applied
				// between preparing the payment and placing the order). There is nothing to charge: release
				// the authorisation and complete the free order without a charge.
				try {
					$client->cancel_payment_intent( $intent_id );
				} catch ( StripeError $e ) {
					self::log( $e );
				}
				if ( WC()->session ) {
					WC()->session->set( self::SESSION_INTENT, null );
				}
				$order->payment_complete();
				return array( 'result' => 'success', 'redirect' => $order->get_checkout_order_received_url() );
			}
			$intent      = $client->capture_payment_intent( $intent_id, $capture, 'bulcom-cap-' . $order->get_id() . '-' . $intent_id );
			if ( $order_minor > $authorised ) {
				// The order total grew after the card was authorised (a coupon dropped, or shipping/a fee
				// was added, between preparing the payment and placing the order). Stripe forbids capturing
				// more than was authorised, so the order is NOT paid in full — hold it for the merchant to
				// collect the difference instead of letting it complete as if paid.
				return self::hold_for_short_capture( $order, $intent, $session );
			}
		} elseif ( 'succeeded' === $status ) {
			// The intent settled on its own (an auto-capturing method, or one a webhook or retry already
			// captured): there is nothing to capture, but the money must still match the order before it is
			// marked paid. Paid in another currency, or for less than the order total, it is held for the
			// merchant to reconcile (the captured funds can be refunded) rather than completing as fully paid.
			$order_minor = StripeOrderPayment::amount_minor( (float) $order->get_total(), $order->get_currency() );
			$captured    = (int) ( $intent['amount_received'] ?? $intent['amount'] ?? 0 );
			// Either way round, not only short: the money is already taken here, so there is nothing to capture
			// less of the way the requires_capture branch above does with min(). Charged more than the order
			// total - the cart shrank after the card settled - the order would otherwise complete as paid in
			// full while the difference stayed with the shop, unrefunded and unmentioned.
			if ( 0 !== strcasecmp( (string) ( $intent['currency'] ?? '' ), $order->get_currency() ) || $order_minor !== $captured ) {
				return self::hold_for_short_capture( $order, $intent, $session );
			}
		} elseif ( 'processing' === $status ) {
			// Captured but still settling (a delayed method). The two branches above both weigh the money
			// against the order before it goes any further; this one used to fall straight through, so a
			// payment in another currency, or for another amount, was bound to the order and then completed
			// in full by the settling payment_intent.succeeded webhook, which only raises an alert about a
			// mismatch. There is nothing to capture less of here either, so an order that does not match is
			// held for the merchant exactly as above.
			$order_minor = StripeOrderPayment::amount_minor( (float) $order->get_total(), $order->get_currency() );
			$settling    = (int) ( $intent['amount'] ?? 0 );
			if ( 0 !== strcasecmp( (string) ( $intent['currency'] ?? '' ), $order->get_currency() ) || ( $settling > 0 && $order_minor !== $settling ) ) {
				return self::hold_for_short_capture( $order, $intent, $session );
			}
		}

		if ( ! empty( $session['save'] ) && '' !== (string) ( $session['customer'] ?? '' ) ) {
			self::save_token( $client, $intent, $order->get_user_id() );
		}

		StripeOrderPayment::apply_intent( $intent, $order );
		if ( WC()->session ) {
			WC()->session->set( self::SESSION_INTENT, null );
		}
		return array( 'result' => 'success', 'redirect' => $order->get_checkout_order_received_url() );
	}

	/**
	 * Charge a saved card server-side, off-session (the block checkout's saved-card path).
	 *
	 * @return array{result:string,redirect:string}
	 * @throws StripeError
	 */
	private static function server_charge_token( \WC_Order $order, int $token_id ): array {
		$user_id = $order->get_user_id();
		$pm      = self::token_pm( $token_id, $user_id );
		if ( '' === $pm ) {
			throw StripeError::config( __( 'That saved card could not be used.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$client   = self::client();
		$customer = self::ensure_customer( $client, $user_id, $order->get_billing_email(), trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) );
		$currency = $order->get_currency();
		$amount   = StripeOrderPayment::amount_minor( (float) $order->get_total(), $currency );
		$context  = array(
			'payment_method'       => $pm,
			'off_session'          => true,
			'capture_method'       => 'automatic', // the order already exists, so capture straight away
			'customer'             => $customer,
			'statement_descriptor' => StripeSettings::statement_descriptor(),
			'receipt_email'        => $order->get_billing_email(),
			'description'          => sprintf( /* translators: 1: order number, 2: site name */ __( 'Order %1$s on %2$s', 'bulcommerce' ), $order->get_order_number(), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ),
		);
		$metadata = array(
			'order_id'     => $order->get_id(),
			'order_number' => $order->get_order_number(),
			'order_key'    => $order->get_order_key(),
			'site_url'     => home_url(),
		);
		$intent = $client->create_payment_intent(
			StripeOrderPayment::intent_params( $amount, $currency, $metadata, $context ),
			'bulcom-tok-' . $order->get_id() . '-' . md5( $order->get_order_key() . '|' . $amount . '|' . $pm )
		);
		$status = (string) ( $intent['status'] ?? '' );
		if ( 'requires_action' === $status ) {
			throw StripeError::card( __( 'This saved card needs confirmation from your bank. Please pay with the card entered directly.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! in_array( $status, array( 'succeeded', 'processing' ), true ) ) {
			throw StripeError::card( __( 'The saved card was declined. Please try another card.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$order->update_meta_data( StripeSettings::META_MODE, StripeSettings::testmode() ? 'test' : 'live' );
		$order->update_meta_data( StripeSettings::META_CUSTOMER, $customer );
		$order->update_meta_data( StripeSettings::META_INTENT, (string) ( $intent['id'] ?? '' ) );
		$order->save();
		StripeOrderPayment::apply_intent( $intent, $order );
		return array( 'result' => 'success', 'redirect' => $order->get_checkout_order_received_url() );
	}

	/**
	 * Place the order on hold when only part of the total could be captured (the cart grew after the
	 * card was authorised). The money that was captured is recorded, the card can still be saved, and
	 * the paid flag is set so the payment_intent.succeeded webhook does not later complete the order —
	 * the merchant must collect the balance and complete it by hand.
	 *
	 * @param array<string,mixed> $intent
	 * @param array<string,mixed> $session
	 * @return array{result:string,redirect:string}
	 */
	private static function hold_for_short_capture( \WC_Order $order, array $intent, array $session ): array {
		$charge = StripeOrderPayment::latest_charge_id( $intent );
		$order->update_meta_data( StripeSettings::META_PAID, 'yes' ); // stop the webhook auto-completing it
		if ( '' !== $charge ) {
			$order->update_meta_data( StripeSettings::META_CHARGE, $charge );
			$order->set_transaction_id( $charge );
		}
		if ( ! empty( $session['save'] ) && '' !== (string) ( $session['customer'] ?? '' ) ) {
			self::save_token( self::client(), $intent, $order->get_user_id() );
		}
		$order->update_status(
			'on-hold',
			__( 'Stripe did not collect the order total exactly (the cart or the currency changed after the card was entered), so the order is on hold. Compare the payment with the order total in your Stripe Dashboard, settle the difference - collect what is short, refund what is over - and complete the order by hand.', 'bulcommerce' )
		);
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_INTENT, null );
		}
		return array( 'result' => 'success', 'redirect' => $order->get_checkout_order_received_url() );
	}

	/** Save the card behind a paid intent as a WooCommerce token for one-click reuse. */
	private static function save_token( StripeClient $client, array $intent, int $user_id ): void {
		$pm_id = is_array( $intent['payment_method'] ?? null ) ? (string) ( $intent['payment_method']['id'] ?? '' ) : (string) ( $intent['payment_method'] ?? '' );
		if ( '' === $pm_id || $user_id <= 0 ) {
			return;
		}
		try {
			$pm = $client->retrieve_payment_method( $pm_id );
		} catch ( StripeError $e ) {
			self::log( $e );
			return;
		}
		$card = is_array( $pm['card'] ?? null ) ? $pm['card'] : array();
		if ( ! $card ) {
			return;
		}
		// Serialise the check-then-create across concurrent completions (a double submit), so the same
		// card is not saved twice for the shopper.
		global $wpdb;
		$lock      = 'bulcom_savecard_' . $user_id;
		$have_lock = isset( $wpdb ) && '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );
		if ( ! $have_lock ) {
			// Another completion holds the lock and is already saving this shopper's card (a double submit),
			// or the lock could not be taken. Skip rather than run the check-then-create unguarded and risk a
			// duplicate saved card; saving the card is a convenience, not part of completing the payment.
			return;
		}
		try {
			// Don't save the same card twice.
			foreach ( \WC_Payment_Tokens::get_customer_tokens( $user_id, StripeSettings::GATEWAY_ID ) as $existing ) {
				if ( $existing->get_token() === $pm_id ) {
					return;
				}
			}
			$token = new \WC_Payment_Token_CC();
			$token->set_token( $pm_id );
			$token->set_gateway_id( StripeSettings::GATEWAY_ID );
			$token->set_user_id( $user_id );
			$token->set_card_type( (string) ( $card['brand'] ?? '' ) );
			$token->set_last4( (string) ( $card['last4'] ?? '' ) );
			$token->set_expiry_month( str_pad( (string) ( $card['exp_month'] ?? '' ), 2, '0', STR_PAD_LEFT ) );
			$token->set_expiry_year( (string) ( $card['exp_year'] ?? '' ) );
			$token->save();
		} finally {
			// Reached only with the lock held (we returned above otherwise), so always release it.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function shopper_email(): string {
		$user = wp_get_current_user();
		if ( $user && $user->exists() && '' !== $user->user_email ) {
			return $user->user_email;
		}
		return function_exists( 'WC' ) && WC()->customer ? (string) WC()->customer->get_billing_email() : '';
	}

	private static function shopper_name(): string {
		if ( function_exists( 'WC' ) && WC()->customer ) {
			$name = trim( WC()->customer->get_billing_first_name() . ' ' . WC()->customer->get_billing_last_name() );
			if ( '' !== $name ) {
				return $name;
			}
		}
		$user = wp_get_current_user();
		return $user && $user->exists() ? (string) $user->display_name : '';
	}

	public static function log( \Throwable $e ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error( $e->getMessage(), array( 'source' => 'bulcommerce-stripe' ) );
		}
	}
}
