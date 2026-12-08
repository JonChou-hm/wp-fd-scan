<?php
/**
 * Rounds a set of amounts so that they add up to an exact target
 * (largest-remainder method, signed amounts supported).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

final class Allocation {

	/**
	 * @param array<int|string,int> $micro  unrounded amounts in micro units
	 * @param int                   $target required sum in minor units
	 * @param int|null              $max_shift largest total adjustment (cents) tolerated;
	 *                              null = one cent per amount
	 * @return array<int|string,int> minor units, same keys, summing to $target
	 * @throws CalculationException When reaching the target would need a larger shift.
	 */
	public static function to_sum( array $micro, int $target, ?int $max_shift = null ): array {
		if ( array() === $micro ) {
			if ( 0 !== $target ) {
				throw new CalculationException( 'Cannot allocate a non-zero total over no amounts.' );
			}
			return array();
		}
		$rounded = array();
		$error   = array();
		foreach ( $micro as $key => $value ) {
			$rounded[ $key ] = Money::micro_to_minor( $value );
			$error[ $key ]   = $value - $rounded[ $key ] * 10000; // what rounding discarded, in micro units
		}
		$residual  = $target - array_sum( $rounded );
		$max_shift = $max_shift ?? count( $micro );
		if ( abs( $residual ) > $max_shift ) {
			throw new CalculationException( sprintf( 'Amounts differ from the expected total by %s, more than rounding can explain.', Money::to_decimal( $residual ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( 0 === $residual ) {
			return $rounded;
		}

		$keys = array_keys( $micro );
		$pos  = array_flip( $keys );
		$step = $residual > 0 ? 1 : -1;
		// Adjust first the amounts whose rounding moved them furthest in the opposite direction.
		usort(
			$keys,
			static fn( $a, $b ): int => array( $step * $error[ $b ], abs( $micro[ $b ] ), -$pos[ $b ] ) <=> array( $step * $error[ $a ], abs( $micro[ $a ] ), -$pos[ $a ] )
		);
		for ( $i = 0; 0 !== $residual; $i++ ) {
			$rounded[ $keys[ $i % count( $keys ) ] ] += $step;
			$residual                               -= $step;
		}
		return $rounded;
	}
}
