<?php
/**
 * VAT rate helpers. Rates are integers in basis points: 20% = 2000, 9% = 900.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

final class Rate {

	public const STANDARD = 2000;
	public const REDUCED  = 900;
	public const ZERO     = 0;

	/** Parse a percent value ("20", "9.0000", 20.0) into basis points. */
	public static function from_percent( float|int|string $percent ): int {
		$bp = Money::to_minor( $percent );
		if ( $bp < 0 || $bp > 10000 ) {
			throw new \InvalidArgumentException( sprintf( 'VAT rate out of range: %s', (string) $percent ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $bp;
	}

	/** "20", "9", "8.5" */
	public static function label( int $bp ): string {
		return 0 === $bp % 100 ? (string) intdiv( $bp, 100 ) : rtrim( rtrim( Money::to_decimal( $bp ), '0' ), '.' );
	}

	/**
	 * VAT contained in a VAT-inclusive amount, in one rounding step:
	 * vat = round( gross × rate / (1 + rate) ).
	 */
	public static function extract( int $gross_minor, int $bp ): int {
		if ( 0 === $bp ) {
			return 0;
		}
		return Money::div_round( $gross_minor * $bp, 10000 + $bp );
	}

	/** VAT charged on top of a net amount: round( net × rate ). */
	public static function on_net( int $net_minor, int $bp ): int {
		return Money::div_round( $net_minor * $bp, 10000 );
	}
}
