<?php
/**
 * Invoice identity domain rules.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Domain;

final class InvoiceIdentity {
	public const INDIVIDUAL = 'individual';
	public const CORPORATE  = 'corporate';

	public static function normalize_tax_office( string $value ): string {
		$normalized = preg_replace( '/\s+/u', ' ', $value );
		return is_string( $normalized ) ? trim( $normalized ) : '';
	}

	public static function is_valid_tax_office( string $value ): bool {
		$length = mb_strlen( self::normalize_tax_office( $value ) );
		return $length >= 2 && $length <= 100;
	}

	public static function is_valid_tckn( string $value ): bool {
		if ( ! preg_match( '/^[1-9][0-9]{10}$/D', $value ) ) {
			return false;
		}
		$digits = array_map( 'intval', str_split( $value ) );
		$odd    = $digits[0] + $digits[2] + $digits[4] + $digits[6] + $digits[8];
		$even   = $digits[1] + $digits[3] + $digits[5] + $digits[7];
		$tenth  = ( ( ( $odd * 7 ) - $even ) % 10 + 10 ) % 10;
		return $tenth === $digits[9]
			&& ( array_sum( array_slice( $digits, 0, 10 ) ) % 10 ) === $digits[10];
	}

	public static function is_valid_vkn( string $value ): bool {
		if ( ! preg_match( '/^[0-9]{10}$/D', $value ) ) {
			return false;
		}
		$digits = array_map( 'intval', str_split( $value ) );
		$sum    = 0;
		for ( $index = 0; $index < 9; ++$index ) {
			$offset     = 9 - $index;
			$normalized = ( $digits[ $index ] + $offset ) % 10;
			$weighted   = ( $normalized * ( 2 ** $offset ) ) % 9;
			$sum       += ( 0 === $weighted && 0 !== $normalized ) ? 9 : $weighted;
		}
		return ( ( 10 - ( $sum % 10 ) ) % 10 ) === $digits[9];
	}
}
