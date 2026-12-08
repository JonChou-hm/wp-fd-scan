<?php
/**
 * Merchant-configured shipping prices by weight, with an optional free
 * shipping threshold.
 *
 * Format, one tier per line: "<up to kg>=<price>", e.g.
 *   2=4.50
 *   5=6.00
 *   20=9.90
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

use BulCommerce\Vat\Money;

final class PriceTable {

	/** @param array<int,array{max_grams:int,price_minor:int}> $tiers sorted ascending */
	private function __construct( private array $tiers, private ?int $free_over_minor ) {}

	/**
	 * @return array{table:self,errors:string[]}
	 */
	public static function parse( string $definition, string $free_over = '' ): array {
		$tiers  = array();
		$errors = array();
		foreach ( preg_split( '/\R/', $definition ) as $number => $line ) {
			$line = trim( $line );
			if ( '' === $line || str_starts_with( $line, '#' ) ) {
				continue;
			}
			if ( ! preg_match( '/^(\d+(?:[.,]\d+)?)\s*=\s*(\d+(?:[.,]\d{1,2})?)$/', $line, $m ) ) {
				$errors[] = sprintf( 'Line %d is not "<kg>=<price>": %s', $number + 1, $line );
				continue;
			}
			$grams = (int) round( (float) str_replace( ',', '.', $m[1] ) * 1000 );
			if ( $grams <= 0 ) {
				$errors[] = sprintf( 'Line %d: the weight must be above zero.', $number + 1 );
				continue;
			}
			if ( isset( $tiers[ $grams ] ) ) {
				$errors[] = sprintf( 'Line %d repeats the %s kg tier.', $number + 1, $m[1] );
				continue;
			}
			try {
				// A price with too many digits passes the regex but Money::to_minor rejects it; treat it as a
				// parse error (like the free-over amount below) so parse() never throws into the shipping calc.
				$price_minor = Money::to_minor( str_replace( ',', '.', $m[2] ) );
			} catch ( \InvalidArgumentException ) {
				$errors[] = sprintf( 'Line %d: the price is not a valid amount.', $number + 1 );
				continue;
			}
			$tiers[ $grams ] = array(
				'max_grams'   => $grams,
				'price_minor' => $price_minor,
			);
		}
		ksort( $tiers );

		$free = null;
		if ( '' !== trim( $free_over ) ) {
			try {
				$free = Money::to_minor( str_replace( ',', '.', trim( $free_over ) ) );
				if ( $free < 0 ) {
					$free     = null;
					$errors[] = 'The free shipping threshold cannot be negative.';
				}
			} catch ( \InvalidArgumentException ) {
				$errors[] = 'The free shipping threshold is not an amount.';
			}
		}
		return array(
			'table'  => new self( array_values( $tiers ), $free ),
			'errors' => $errors,
		);
	}

	public function is_empty(): bool {
		return array() === $this->tiers;
	}

	/** The cart reached the free shipping threshold. */
	public function is_free( int $cart_total_minor ): bool {
		return null !== $this->free_over_minor && $cart_total_minor >= $this->free_over_minor;
	}

	/**
	 * Price for a parcel, or null when no tier covers the weight (the method
	 * should then not be offered, rather than guessing a price).
	 */
	public function price( float $weight_kg, int $cart_total_minor ): ?int {
		// Free shipping does not lift the weight limit: a parcel no tier covers is not offered.
		// round(…, 3) first so floating-point noise (e.g. 2.007 * 1000 = 2007.0000000002) does not ceil up a
		// gram and push a boundary weight into the next, dearer tier.
		$grams = (int) ceil( round( max( 0.0, $weight_kg ) * 1000, 3 ) );
		foreach ( $this->tiers as $tier ) {
			if ( $grams <= $tier['max_grams'] ) {
				return $this->is_free( $cart_total_minor ) ? 0 : $tier['price_minor'];
			}
		}
		return null;
	}
}
