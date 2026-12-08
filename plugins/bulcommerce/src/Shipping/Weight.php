<?php
/**
 * Weight conversions to kilograms.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class Weight {

	private const TO_KG = array(
		'kg'  => 1.0,
		'g'   => 0.001,
		'lbs' => 0.45359237,
		'oz'  => 0.028349523125,
	);

	public static function to_kg( float|int|string $value, string $unit ): float {
		$unit = strtolower( trim( $unit ) );
		if ( ! isset( self::TO_KG[ $unit ] ) ) {
			throw new \InvalidArgumentException( sprintf( 'Unknown weight unit "%s".', $unit ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( '' === $value || ! is_numeric( $value ) ) {
			return 0.0;
		}
		return max( 0.0, (float) $value * self::TO_KG[ $unit ] );
	}

	/**
	 * Parcel weight in kg (3 decimals): the sum of item weights, with the
	 * default applied to items that have no weight, and never below the minimum.
	 *
	 * @param array<int,array{weight:float,quantity:float|int}> $items weights already in kg; 0 = unknown
	 */
	public static function parcel( array $items, float $default_item_kg, float $minimum_kg = 0.1 ): float {
		$total = 0.0;
		foreach ( $items as $item ) {
			$each   = $item['weight'] > 0 ? $item['weight'] : $default_item_kg;
			$total += $each * max( 0, (float) $item['quantity'] );
		}
		return round( max( $minimum_kg, $total ), 3 );
	}
}
