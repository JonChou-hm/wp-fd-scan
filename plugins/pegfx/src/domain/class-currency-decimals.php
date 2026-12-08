<?php
/**
 * Standard decimal places per currency.
 *
 * @package PegFX
 */

namespace PegFX\Domain;

/**
 * ISO 4217 minor units, used when a currency has no decimals setting of its own.
 *
 * Without this, a zero-decimal currency such as JPY would inherit the store's two decimals
 * and charge ¥14,063.78, which PayPal and most gateways reject.
 */
final class Currency_Decimals {

	/**
	 * Currencies with no minor unit.
	 *
	 * @var string[]
	 */
	private const ZERO = array( 'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );

	/**
	 * Currencies with three decimal places.
	 *
	 * @var string[]
	 */
	private const THREE = array( 'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' );

	/**
	 * Standard decimal places for a currency code; 2 when the code is not listed.
	 *
	 * @param string $code Currency code.
	 * @return int
	 */
	public static function standard( string $code ): int {
		$code = strtoupper( $code );
		if ( in_array( $code, self::ZERO, true ) ) {
			return 0;
		}
		if ( in_array( $code, self::THREE, true ) ) {
			return 3;
		}
		return 2;
	}
}
