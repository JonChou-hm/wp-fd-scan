<?php
/**
 * Money conversion to integer minor units.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Mapping;

defined( 'ABSPATH' ) || exit;

/**
 * Converts decimal amounts to minor units using the currency's exponent (not the store's
 * display decimals). The exponent table follows Stripe's conventions, DisputeGuard's first processor,
 * so amounts line up with dispute amounts for matching.
 */
final class Money {

	/**
	 * Currencies without a minor unit.
	 *
	 * @var string[]
	 */
	const ZERO_DECIMAL = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );

	/**
	 * Currencies with three decimal places.
	 *
	 * @var string[]
	 */
	const THREE_DECIMAL = array( 'BHD', 'JOD', 'KWD', 'OMR', 'TND' );

	/**
	 * Number of decimals (exponent) for a currency.
	 *
	 * @param string $currency ISO-4217 code (any case).
	 */
	public static function decimals( string $currency ): int {
		$code = strtoupper( trim( $currency ) );

		if ( in_array( $code, self::ZERO_DECIMAL, true ) ) {
			$decimals = 0;
		} elseif ( in_array( $code, self::THREE_DECIMAL, true ) ) {
			$decimals = 3;
		} else {
			$decimals = 2;
		}

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the minor-unit exponent for a currency.
			 *
			 * @param int    $decimals Exponent.
			 * @param string $code     Uppercase ISO-4217 code.
			 */
			$decimals = (int) apply_filters( 'disputeguard_currency_decimals', $decimals, $code );
		}

		return max( 0, $decimals );
	}

	/**
	 * Convert a decimal amount to integer minor units, e.g. "19.99" USD → 1999, "1500" JPY → 1500.
	 *
	 * @param string|int|float|null $amount   Decimal amount.
	 * @param string                $currency ISO-4217 code.
	 */
	public static function to_minor( $amount, string $currency ): int {
		if ( null === $amount || '' === $amount || ! is_numeric( $amount ) ) {
			return 0;
		}

		$decimals = self::decimals( $currency );
		// Round to the currency exponent first to neutralise binary float noise (e.g. 1.005).
		$rounded = round( (float) $amount, $decimals );

		return (int) round( $rounded * ( 10 ** $decimals ) );
	}

	/**
	 * Convert minor units back to a decimal float (display only).
	 *
	 * @param int    $minor    Minor units.
	 * @param string $currency ISO-4217 code.
	 */
	public static function from_minor( int $minor, string $currency ): float {
		return $minor / ( 10 ** self::decimals( $currency ) );
	}
}
