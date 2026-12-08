<?php
/**
 * Conversions between decimal amounts and integer units.
 *
 * All calculations in the plugin happen on integers; decimals only exist at
 * the WooCommerce boundary and when printing. "Minor" units are cents;
 * "micro" units (1/1 000 000) carry WooCommerce's unrounded line amounts.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

final class Money {

	/** Whole-unit digits accepted, keeping every intermediate product inside 64-bit integers. */
	private const MAX_WHOLE_DIGITS = 12;

	/**
	 * Convert a decimal amount to minor units, rounding half away from zero
	 * at the second decimal.
	 */
	public static function to_minor( float|int|string $amount ): int {
		return self::to_scaled( $amount, 2 );
	}

	/** Convert a decimal amount to micro units (6 decimals), half away from zero. */
	public static function to_micro( float|int|string $amount ): int {
		return self::to_scaled( $amount, 6 );
	}

	/** Round micro units to minor units, half away from zero. */
	public static function micro_to_minor( int $micro ): int {
		return self::div_round( $micro, 10000 );
	}

	/** Format minor units as a plain decimal string, e.g. -1234 → "-12.34". */
	public static function to_decimal( int $minor ): string {
		$abs = abs( $minor );
		return ( $minor < 0 ? '-' : '' ) . intdiv( $abs, 100 ) . '.' . str_pad( (string) ( $abs % 100 ), 2, '0', STR_PAD_LEFT );
	}

	/** Format minor units for humans in Bulgarian style: "1 234,56". */
	public static function format( int $minor ): string {
		$abs = abs( $minor );
		return ( $minor < 0 ? '-' : '' ) . number_format( intdiv( $abs, 100 ), 0, ',', "\u{00A0}" ) . ',' . str_pad( (string) ( $abs % 100 ), 2, '0', STR_PAD_LEFT );
	}

	/**
	 * Integer division rounding half away from zero.
	 */
	public static function div_round( int $numerator, int $denominator ): int {
		if ( $denominator <= 0 ) {
			throw new \InvalidArgumentException( 'Denominator must be positive.' );
		}
		$sign = $numerator < 0 ? -1 : 1;
		$abs  = abs( $numerator );
		return $sign * ( intdiv( $abs, $denominator ) + ( 2 * ( $abs % $denominator ) >= $denominator ? 1 : 0 ) );
	}

	private static function to_scaled( float|int|string $amount, int $decimals ): int {
		if ( is_float( $amount ) ) {
			if ( ! is_finite( $amount ) ) {
				throw new \InvalidArgumentException( 'Amount is not finite.' );
			}
			$amount = number_format( $amount, 8, '.', '' );
		}
		$amount = trim( (string) $amount );
		if ( ! preg_match( '/^([+-]?)(\d*)(?:\.(\d*))?$/', $amount, $m ) || ( '' === $m[2] && ( ! isset( $m[3] ) || '' === $m[3] ) ) ) {
			throw new \InvalidArgumentException( sprintf( 'Not a decimal amount: "%s"', $amount ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$whole_digits = ltrim( $m[2], '0' );
		if ( strlen( $whole_digits ) > self::MAX_WHOLE_DIGITS ) {
			throw new \InvalidArgumentException( sprintf( 'Amount is too large: "%s"', $amount ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$sign     = '-' === $m[1] ? -1 : 1;
		$fraction = str_pad( $m[3] ?? '', $decimals + 1, '0' );
		$scaled   = (int) ( '' === $whole_digits ? '0' : $whole_digits ) * ( 10 ** $decimals ) + (int) substr( $fraction, 0, $decimals );
		if ( (int) $fraction[ $decimals ] >= 5 ) {
			++$scaled;
		}
		return 0 === $scaled ? 0 : $sign * $scaled;
	}
}
