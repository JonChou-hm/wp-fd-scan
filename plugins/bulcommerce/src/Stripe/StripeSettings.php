<?php
/**
 * Typed access to the Stripe gateway's settings, read outside a gateway
 * instance too (the webhook and the client need the keys without WooCommerce
 * having built the gateway).
 *
 * The gateway is a WC_Payment_Gateway with id `bulcom_stripe`, so WooCommerce
 * keeps its form under the option `woocommerce_bulcom_stripe_settings`. This
 * class is the one reader of that option; the gateway's own settings form is
 * the one writer.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe;

final class StripeSettings {

	/** WooCommerce keeps a gateway's settings under woocommerce_<id>_settings. */
	public const GATEWAY_ID = 'bulcom_stripe';
	public const OPTION     = 'woocommerce_bulcom_stripe_settings';

	/** Order meta: the PaymentIntent, the charge, whether it is already marked paid, and the Stripe customer. */
	public const META_INTENT   = '_bulcom_stripe_intent';
	public const META_CHARGE   = '_bulcom_stripe_charge';
	public const META_PAID     = '_bulcom_stripe_paid';
	public const META_CUSTOMER = '_bulcom_stripe_customer';
	public const META_MODE     = '_bulcom_stripe_mode';

	/** A shop's Stripe customer id is kept on the WordPress user (test and live are separate accounts). */
	public static function customer_meta_key( bool $testmode ): string {
		return $testmode ? '_bulcom_stripe_customer_test' : '_bulcom_stripe_customer_live';
	}

	/** @return array<string,string> */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'enabled'              => 'no',
				'testmode'             => 'yes',
				'title'                => '',
				'description'          => '',
				'test_publishable_key' => '',
				'test_secret_key'      => '',
				'test_webhook_secret'  => '',
				'publishable_key'      => '',
				'secret_key'           => '',
				'webhook_secret'       => '',
				'saved_cards'          => 'yes',
				'payment_request'      => 'yes',
				'link'                 => 'no',
				'statement_descriptor' => '',
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	public static function get( string $key ): string {
		return (string) ( self::all()[ $key ] ?? '' );
	}

	public static function yes( string $key ): bool {
		return 'yes' === self::get( $key );
	}

	public static function testmode(): bool {
		return self::yes( 'testmode' );
	}

	public static function secret_key(): string {
		return trim( self::testmode() ? self::get( 'test_secret_key' ) : self::get( 'secret_key' ) );
	}

	public static function publishable_key(): string {
		return trim( self::testmode() ? self::get( 'test_publishable_key' ) : self::get( 'publishable_key' ) );
	}

	public static function webhook_secret(): string {
		return trim( self::testmode() ? self::get( 'test_webhook_secret' ) : self::get( 'webhook_secret' ) );
	}

	public static function saved_cards(): bool {
		return self::yes( 'saved_cards' );
	}

	/** Wallets (Apple Pay / Google Pay) and other Payment Element methods are offered. */
	public static function payment_request(): bool {
		return self::yes( 'payment_request' );
	}

	/**
	 * Whether Stripe Link (its one-click "save your info" sign-up) is offered. Off by default: with it
	 * off the intent is prepared for the card method only, so the card field is a plain card form - no
	 * Link sign-up and no foreign local methods. The wallets (Apple Pay / Google Pay) are independent of
	 * this; they are offered through the Express Checkout Element whenever payment_request() is on.
	 */
	public static function link_offered(): bool {
		return self::yes( 'link' );
	}

	/** On only when switched on and the keys for the current mode are present. */
	public static function ready(): bool {
		return self::yes( 'enabled' ) && '' !== self::secret_key() && '' !== self::publishable_key();
	}

	/** Up to 22 chars, no <>\'" — Stripe's rule for what shows on the buyer's statement. */
	public static function statement_descriptor(): string {
		$text = trim( preg_replace( '/[<>\\\\\'"*]/', '', self::get( 'statement_descriptor' ) ) ?? '' );
		return mb_substr( $text, 0, 22 );
	}
}
