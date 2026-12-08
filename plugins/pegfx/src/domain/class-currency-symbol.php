<?php
/**
 * Unambiguous currency symbols.
 *
 * @package PegFX
 */

namespace PegFX\Domain;

/**
 * Picks a symbol that cannot be mistaken for the base currency's.
 *
 * WooCommerce uses "$" for USD, CAD, AUD, NZD and others. When a non-base currency has the
 * same symbol as the base currency, buyers could not tell which one they pay in, so the
 * international form (CA$, A$, NZ$, US$…) is used instead. Other symbols are left alone.
 */
final class Currency_Symbol {

	private const UNAMBIGUOUS = array(
		'AUD' => 'A$',
		'BBD' => 'Bds$',
		'BMD' => 'BD$',
		'BSD' => 'B$',
		'BZD' => 'BZ$',
		'CAD' => 'CA$',
		'FJD' => 'FJ$',
		'HKD' => 'HK$',
		'JMD' => 'J$',
		'MXN' => 'MX$',
		'NZD' => 'NZ$',
		'SGD' => 'S$',
		'TTD' => 'TT$',
		'TWD' => 'NT$',
		'USD' => 'US$',
		'XCD' => 'EC$',
	);

	/**
	 * Symbol to show for $code.
	 *
	 * @param string $code        Currency being formatted.
	 * @param string $symbol      Its usual symbol.
	 * @param string $base        Base currency code.
	 * @param string $base_symbol The base currency's usual symbol.
	 * @return string
	 */
	public static function for_display( string $code, string $symbol, string $base, string $base_symbol ): string {
		if ( $code === $base || $symbol !== $base_symbol ) {
			return $symbol;
		}
		return self::UNAMBIGUOUS[ $code ] ?? $code . '&nbsp;';
	}
}
