<?php
/**
 * EU VAT identification number parsing (country prefix + national part).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Company;

final class VatNumber {

	/** EU member-state prefixes used by VIES (Greece is "EL"). */
	private const COUNTRIES = array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI' );

	private function __construct( public string $country, public string $number ) {}

	/**
	 * Parse user input such as "bg 123 456 789". A bare Bulgarian EIK
	 * (9 or 10 digits, no prefix) is read as a BG number.
	 */
	public static function parse( string $input ): ?self {
		$clean = strtoupper( preg_replace( '/[\s\x{00A0}\x{202F}.\-]+/u', '', $input ) ?? '' );
		if ( preg_match( '/^\d{9,10}$/', $clean ) ) {
			$clean = 'BG' . $clean;
		}
		if ( ! preg_match( '/^([A-Z]{2})([0-9A-Z+*]{2,12})$/', $clean, $m ) ) {
			return null;
		}
		$country = 'GR' === $m[1] ? 'EL' : $m[1];
		if ( ! in_array( $country, self::COUNTRIES, true ) ) {
			return null;
		}
		if ( ! preg_match( '/[1-9A-Z]/', $m[2] ) ) {
			return null;
		}
		if ( 'BG' === $country && ! preg_match( '/^\d{9,10}$/', $m[2] ) ) {
			return null;
		}
		return new self( $country, $m[2] );
	}

	public function __toString(): string {
		return $this->country . $this->number;
	}
}
