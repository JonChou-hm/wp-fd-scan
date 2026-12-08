<?php
/**
 * Check-digit validation for Bulgarian EIK / UIC (BULSTAT) numbers.
 *
 * 9 digits: legal entities and sole traders.
 * 13 digits: branches — the first 9 digits must themselves be a valid EIK.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Company;

final class EikValidator {

	public static function normalize( string $eik ): string {
		return preg_replace( '/[\s\x{00A0}\x{202F}]+/u', '', $eik ) ?? '';
	}

	public static function is_valid( string $eik ): bool {
		$eik = self::normalize( $eik );
		if ( ! preg_match( '/^(\d{9}|\d{13})$/', $eik ) || 0 === (int) substr( $eik, 0, 8 ) ) {
			return false;
		}
		$d = array_map( 'intval', str_split( $eik ) );

		$nine = self::check_digit( array_slice( $d, 0, 8 ), array( 1, 2, 3, 4, 5, 6, 7, 8 ), array( 3, 4, 5, 6, 7, 8, 9, 10 ) );
		if ( $nine !== $d[8] ) {
			return false;
		}
		if ( 9 === count( $d ) ) {
			return true;
		}
		return self::check_digit( array_slice( $d, 8, 4 ), array( 2, 7, 3, 5 ), array( 4, 9, 5, 7 ) ) === $d[12];
	}

	/**
	 * @param int[] $digits
	 * @param int[] $weights
	 * @param int[] $fallback_weights used when the first pass gives remainder 10
	 */
	private static function check_digit( array $digits, array $weights, array $fallback_weights ): int {
		$sum = 0;
		foreach ( $digits as $i => $digit ) {
			$sum += $digit * $weights[ $i ];
		}
		$remainder = $sum % 11;
		if ( 10 !== $remainder ) {
			return $remainder;
		}
		$sum = 0;
		foreach ( $digits as $i => $digit ) {
			$sum += $digit * $fallback_weights[ $i ];
		}
		$remainder = $sum % 11;
		return 10 === $remainder ? 0 : $remainder;
	}
}
