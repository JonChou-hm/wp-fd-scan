<?php
/**
 * A failure talking to Stripe, with a kind so callers can tell apart a card the
 * bank declined (show the buyer why), a configuration problem (the shop's keys),
 * and the network being unreachable (ask the buyer to try again).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe;

final class StripeError extends \RuntimeException {

	/** The card was declined or the request was refused by Stripe (a `card_error` / `invalid_request_error`). */
	public const CARD = 'card';
	/** The shop's keys are missing or wrong (`authentication_error`, or no secret key configured). */
	public const CONFIG = 'config';
	/** Stripe could not be reached, or answered with something that was not JSON. */
	public const TRANSPORT = 'transport';
	/** Anything else Stripe reported (an `api_error`, a rate limit, an unexpected shape). */
	public const UNEXPECTED = 'unexpected';

	public function __construct(
		public string $kind,
		string $message,
		/** Stripe's own machine code for the failure (e.g. `card_declined`), when it gave one. */
		public string $stripe_code = ''
	) {
		parent::__construct( $message );
	}

	public static function card( string $message, string $stripe_code = '' ): self {
		return new self( self::CARD, $message, $stripe_code );
	}

	public static function config( string $message ): self {
		return new self( self::CONFIG, $message );
	}

	public static function transport( string $message ): self {
		return new self( self::TRANSPORT, $message );
	}

	public static function unexpected( string $message, string $stripe_code = '' ): self {
		return new self( self::UNEXPECTED, $message, $stripe_code );
	}

	/** A message safe to show a buyer at the checkout: the card reason as given, or a neutral fallback. */
	public function buyer_message(): string {
		if ( self::CARD === $this->kind && '' !== $this->getMessage() ) {
			return $this->getMessage();
		}
		return __( 'The payment could not be completed. Please try again or use another card.', 'bulcommerce' );
	}
}
