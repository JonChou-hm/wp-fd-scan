<?php
/**
 * Picks the currency for a visitor.
 *
 * @package PegFX
 */

namespace PegFX\Domain;

/**
 * Precedence: explicit choice (query or cookie) > geolocated country > base currency.
 */
final class Currency_Resolver {

	/**
	 * Resolve the currency code.
	 *
	 * @param string|null             $explicit  Code from the query or cookie, unvalidated.
	 * @param string|null             $country   Geolocated ISO 3166-1 alpha-2 country, or null.
	 * @param array<string, string[]> $offered Offered non-base codes => their countries.
	 * @param string                  $base      Store base currency.
	 * @return string
	 */
	public static function resolve( ?string $explicit, ?string $country, array $offered, string $base ): string {
		$explicit = Currency_Config::normalize_code( $explicit );
		if ( null !== $explicit && ( $explicit === $base || isset( $offered[ $explicit ] ) ) ) {
			return $explicit;
		}

		$country = is_string( $country ) ? strtoupper( trim( $country ) ) : '';
		if ( '' !== $country ) {
			foreach ( $offered as $code => $countries ) {
				if ( in_array( $country, $countries, true ) ) {
					return $code;
				}
			}
		}

		return $base;
	}
}
