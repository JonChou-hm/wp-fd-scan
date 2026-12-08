<?php
/**
 * Converts base amounts into a currency.
 *
 * @package PegFX
 */

namespace PegFX\Domain;

/**
 * Amount conversion: base × rate, rounded to the currency's decimals.
 */
final class Conversion {

	/**
	 * Convert a product price.
	 *
	 * A positive price never ends up zero, which would make the product free: it then becomes
	 * one unit of the currency's smallest decimal.
	 *
	 * @param float $base_price Price in the base currency.
	 * @param float $rate       Effective rate.
	 * @param int   $decimals   Currency decimals.
	 * @return float
	 */
	public static function product_price( float $base_price, float $rate, int $decimals ): float {
		$price = self::amount( $base_price, $rate, $decimals );
		if ( $base_price * $rate > 0 && $price <= 0 ) {
			return 1 / ( 10 ** $decimals );
		}
		return $price;
	}

	/**
	 * A product price supplied by other code in place of $price, or $price when it is unusable.
	 *
	 * The candidate must be an int or float that is still positive and finite once rounded to
	 * the currency's decimals; numeric strings, arrays and the like are ignored.
	 *
	 * @param mixed $candidate Value returned by a filter.
	 * @param float $price     The price Peg FX converted.
	 * @param int   $decimals  Currency decimals.
	 * @return float
	 */
	public static function accept_product_price( $candidate, float $price, int $decimals ): float {
		if ( ! is_int( $candidate ) && ! is_float( $candidate ) ) {
			return $price;
		}
		$candidate = round( (float) $candidate, $decimals );
		return is_finite( $candidate ) && $candidate > 0 ? $candidate : $price;
	}

	/**
	 * Convert a non-product amount (shipping, fee, coupon amount, threshold).
	 *
	 * @param float $base_amount Amount in the base currency.
	 * @param float $rate        Effective rate.
	 * @param int   $decimals    Currency decimals.
	 * @return float
	 */
	public static function amount( float $base_amount, float $rate, int $decimals ): float {
		return round( $base_amount * $rate, $decimals );
	}

	/**
	 * Convert an amount in the active currency back to the base currency, unrounded.
	 *
	 * @param float $amount Amount in the active currency.
	 * @param float $rate   Effective rate (positive).
	 * @return float
	 */
	public static function to_base( float $amount, float $rate ): float {
		return $amount / $rate;
	}

	/**
	 * Decimals to show an exchange rate with: five significant digits, at least two decimals,
	 * no trailing zeros past those two. 0.92 shows as 0.92, 1.372245 as 1.3722, 150.2512 as
	 * 150.25 and 0.00671234 as 0.0067123.
	 *
	 * @param float $rate Positive rate.
	 * @return int
	 */
	public static function rate_decimals( float $rate ): int {
		if ( ! is_finite( $rate ) || $rate <= 0 ) {
			return 2;
		}
		$magnitude = (int) floor( log10( $rate ) );
		$decimals  = max( 2, min( 10, 4 - $magnitude ) );
		$text      = rtrim( sprintf( '%.' . $decimals . 'F', $rate ), '0' );
		$shown     = strlen( substr( $text, (int) strpos( $text, '.' ) + 1 ) );
		return max( 2, $shown );
	}
}
