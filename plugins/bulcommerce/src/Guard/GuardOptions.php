<?php
/**
 * Guard's own switches, read without reading Guard.
 *
 * Whether Guard is on decides what it hooks at all, so the answer is needed on every single request -
 * and asking Guard meant reading all 26 KB of the checkout refusal, the network calls and the
 * reporting, on every page of the shop, to learn one word from one option.
 *
 * Guard still answers these four, by handing the question on, because a great deal of code already
 * asks it there.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Guard;

final class GuardOptions {

	/** Where Guard's settings are kept. Here rather than on Guard, so reading them reads nothing else. */
	public const OPTION = 'bulcom_guard';

	/** All settings with their defaults. */
	public static function settings(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'enabled'          => 'no',
				'license_key'      => '',       // the shop's Guard network key (or the Pro licence)
				'threshold'        => '20',     // undelivered_percentage that counts as risky
				'block'            => 'yes',    // refuse cash on delivery for a risky customer
				'remove_cod'       => 'no',     // take the cash-on-delivery option away entirely for a risky customer
				'report_allow_cod' => 'no',     // a customer you reported keeps cash on delivery
				'block_message'    => '',        // shown at the checkout when cash on delivery is stopped; empty = default
				'popup'            => 'no',      // also show a pop-up when a risky customer is caught
				'popup_text'       => '',        // the pop-up text; empty = the block message above
				'report'           => 'yes',    // auto-report shipment outcomes
				'insight'          => 'yes',    // show the customer status/summary in the orders list "Delivery" column (works without the network too)
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	/**
	 * The shop's identity for the network. The key comes through the bulcommerce_guard_network_key
	 * filter: the paid edition answers it with the Pro licence, the free edition with the free
	 * BulCommerce account key (so Guard works on the free edition once the account is connected).
	 * Failing both, a key entered by hand in the paid edition's own Guard settings.
	 */
	public static function license_key(): string {
		$key = (string) apply_filters( 'bulcommerce_guard_network_key', '' );
		if ( '' !== $key ) {
			return $key;
		}
		return \BulCommerce\Edition::is_pro() ? (string) self::settings()['license_key'] : '';
	}

	public static function domain(): string {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/** On only when switched on and there is a usable licence key for the network. */
	public static function enabled(): bool {
		return 'yes' === self::settings()['enabled'] && '' !== self::license_key() && \BulCommerce\Edition::entitled();
	}
}
