<?php
/**
 * Phone numbers as couriers expect them.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class Phone {

	/**
	 * Full international form (+359…) for couriers that require it. A Bulgarian
	 * national number (0…) gets the +359 prefix; anything that does not look
	 * like a phone number returns null rather than a guess.
	 */
	public static function international( string $phone, string $country_code = '359' ): ?string {
		// "+359 (0) 888…" — a trunk zero in brackets is never dialled internationally.
		$digits = preg_replace( '/\(0\)/', '', trim( $phone ) );
		$digits = preg_replace( '/[\s\-\.\(\)\/]+/', '', (string) $digits );
		if ( ! is_string( $digits ) || '' === $digits ) {
			return null;
		}
		if ( str_starts_with( $digits, '00' ) ) {
			$digits = '+' . substr( $digits, 2 );
		}
		if ( str_starts_with( $digits, '+' ) ) {
			$number = substr( $digits, 1 );
		} elseif ( str_starts_with( $digits, $country_code ) && strlen( $digits ) > strlen( $country_code ) + 7 ) {
			$number = $digits;
		} elseif ( str_starts_with( $digits, '0' ) ) {
			$number = $country_code . substr( $digits, 1 );
		} else {
			return null;
		}
		if ( str_starts_with( $number, $country_code . '0' ) ) {
			$number = $country_code . substr( $number, strlen( $country_code ) + 1 ); // "+359 0888…"
		}
		if ( '359' === $country_code && str_starts_with( $number, '359' ) && ! preg_match( '/^359\d{8,9}$/', $number ) ) {
			return null; // Bulgarian national numbers have 8 or 9 digits
		}
		return preg_match( '/^[1-9]\d{7,14}$/', $number ) ? '+' . $number : null;
	}
}
