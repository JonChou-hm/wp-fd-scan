<?php
/**
 * Chooses the shipping price: a live courier quote when enabled and valid,
 * otherwise the merchant's price table — never "no price" because a
 * courier API had a bad moment, and never a malformed live price.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class QuoteResolver {

	/**
	 * @param callable():Quote     $live            performs the live quote (may throw CourierError)
	 * @param array<int,float>     $parcel_weights  weight of each parcel when the order is split into several
	 *                                              (the table then prices each parcel and they are summed, for a
	 *                                              courier with no live price such as BOX NOW); empty for one parcel
	 * @return Quote|null null when neither source can price this parcel
	 */
	public static function resolve( bool $live_enabled, callable $live, PriceTable $table, float $weight_kg, int $cart_total_minor, string $currency, array $parcel_weights = array() ): ?Quote {
		$table_price = self::table_price( $table, $weight_kg, $cart_total_minor, $parcel_weights );
		$reason      = '';

		if ( $live_enabled ) {
			// Free shipping from the merchant's own rule wins, also for a parcel the table does not
			// cover by weight: the courier prices it, the shop pays.
			if ( 0 === $table_price || $table->is_free( $cart_total_minor ) ) {
				// Free shipping from the merchant's own rule wins over any courier price.
				return new Quote( 0, $currency, Quote::SOURCE_TABLE );
			}
			try {
				$quote = $live();
				if ( $quote->currency !== $currency ) {
					throw CourierError::unexpected( sprintf( 'Live quote in %1$s, store in %2$s.', $quote->currency, $currency ) );
				}
				return $quote;
			} catch ( CourierError $e ) {
				$reason = $e->kind . ': ' . $e->getMessage();
			} catch ( \Throwable $e ) {
				// Anything else from the live path must not break the cart either.
				$reason = CourierError::UNEXPECTED . ': ' . $e->getMessage();
			}
		}

		if ( null === $table_price ) {
			return null;
		}
		return new Quote( $table_price, $currency, Quote::SOURCE_TABLE, $reason );
	}

	/**
	 * The table price for the shipment: the sum of each parcel's price when the order is split into several
	 * (so a per-box courier like BOX NOW charges per box), otherwise one lookup for the whole weight. Null
	 * when any parcel's weight is beyond the table, so the method is not offered rather than mispriced.
	 *
	 * @param array<int,float> $parcel_weights
	 */
	private static function table_price( PriceTable $table, float $weight_kg, int $cart_total_minor, array $parcel_weights ): ?int {
		if ( count( $parcel_weights ) < 2 ) {
			return $table->price( $weight_kg, $cart_total_minor );
		}
		$sum = 0;
		foreach ( $parcel_weights as $parcel_weight ) {
			$each = $table->price( max( 0.1, (float) $parcel_weight ), $cart_total_minor );
			if ( null === $each ) {
				return null;
			}
			$sum += $each;
		}
		return $sum;
	}
}
