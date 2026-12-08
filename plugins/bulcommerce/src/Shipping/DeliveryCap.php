<?php
/**
 * The optional ceiling on what a buyer is charged for the courier price: the buyer pays
 * at most the ceiling and the shop covers the rest (the courier is still paid its real
 * price on the waybill). Pure helpers, free of WooCommerce, so they can be unit-tested.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

use BulCommerce\Vat\Money;

final class DeliveryCap {

	/** Parse a typed ceiling ("6.50" or "6,50") to minor units; null when empty or not a positive amount. */
	public static function amount_minor( string $value ): ?int {
		$value = str_replace( ',', '.', trim( $value ) );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return null;
		}
		try {
			// is_numeric also passes huge or non-finite values ("1E400", "9...9"); Money::to_minor throws on
			// those, so a bad cap must never escape here — it would break the save notice or the cart.
			$minor = Money::to_minor( (float) $value );
		} catch ( \InvalidArgumentException ) {
			return null;
		}
		return $minor > 0 ? $minor : null;
	}

	/** The buyer-paid delivery capped at the ceiling: at most the cap, the shop covers the rest. */
	public static function capped_cost_minor( int $price_minor, ?int $cap_minor ): int {
		return ( null !== $cap_minor && $price_minor > $cap_minor ) ? $cap_minor : $price_minor;
	}
}
