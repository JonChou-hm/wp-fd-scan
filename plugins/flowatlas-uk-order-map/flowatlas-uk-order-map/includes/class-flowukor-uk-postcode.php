<?php
/**
 * Pure PHP UK postcode validator and Outward District extractor.
 *
 * @package FlowAtlas_UK_Order_Map
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates UK postcodes and extracts anonymous outward district prefixes.
 */
class Flowukor_Uk_Postcode {

	/**
	 * Official-style UK full postcode regex (outward + inward).
	 * Matches e.g. SW1A 1AA, M1 1AE, B33 8TH, CR2 6XH, DN55 1PT, W1A 0AX, EC1A 1BB, GIR 0AA.
	 */
	const FULL_POSTCODE_REGEX = '/^(GIR\s?0AA|(?:[A-PR-UWYZ][0-9][0-9]?|[A-PR-UWYZ][A-HK-Y][0-9][0-9]?|[A-PR-UWYZ][0-9][A-HJKPSTUW]|[A-PR-UWYZ][A-HK-Y][0-9][ABEHMNPRVWXY])\s?[0-9][ABD-HJLNP-UW-Z]{2})$/';

	/**
	 * Outward district-only regex (e.g. SW1A, M1, BS8, EH1, GIR).
	 */
	const OUTWARD_ONLY_REGEX = '/^(GIR|[A-PR-UWYZ][0-9][0-9]?|[A-PR-UWYZ][A-HK-Y][0-9][0-9]?|[A-PR-UWYZ][0-9][A-HJKPSTUW]|[A-PR-UWYZ][A-HK-Y][0-9][ABEHMNPRVWXY])$/';

	/**
	 * Normalize a raw postcode string (trim, uppercase, collapse whitespace).
	 *
	 * @param string $raw Raw postcode input.
	 * @return string
	 */
	public static function normalize( $raw ) {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$clean = strtoupper( trim( $raw ) );
		$clean = preg_replace( '/\s+/', ' ', $clean );
		return is_string( $clean ) ? $clean : '';
	}

	/**
	 * Check if a string is a valid full UK postcode.
	 *
	 * @param string $raw Raw postcode string.
	 * @return bool
	 */
	public static function is_valid_full_postcode( $raw ) {
		$normalized = self::normalize( $raw );
		if ( '' === $normalized ) {
			return false;
		}
		return 1 === preg_match( self::FULL_POSTCODE_REGEX, $normalized );
	}

	/**
	 * Format a valid full UK postcode with a single space before the 3-character inward code.
	 *
	 * @param string $raw Raw postcode string.
	 * @return string|null Formatted postcode or null if invalid.
	 */
	public static function format_full_postcode( $raw ) {
		$normalized = self::normalize( $raw );
		if ( ! self::is_valid_full_postcode( $normalized ) ) {
			return null;
		}
		$compact = str_replace( ' ', '', $normalized );
		$outward = substr( $compact, 0, -3 );
		$inward  = substr( $compact, -3 );
		return $outward . ' ' . $inward;
	}

	/**
	 * Extract the anonymous Outward District from a full UK postcode or outward code.
	 *
	 * Examples:
	 * - "SW1A 1AA" -> "SW1A"
	 * - "sw1a1aa"  -> "SW1A"
	 * - "M1 1AE"   -> "M1"
	 * - "BS8"      -> "BS8"
	 *
	 * @param string $raw Raw UK postcode or outward district.
	 * @return string|null Outward district code or null if invalid.
	 */
	public static function extract_outward_district( $raw ) {
		$normalized = self::normalize( $raw );
		if ( '' === $normalized ) {
			return null;
		}

		if ( 1 === preg_match( self::FULL_POSTCODE_REGEX, $normalized ) ) {
			$compact = str_replace( ' ', '', $normalized );
			return substr( $compact, 0, -3 );
		}

		$compact = str_replace( ' ', '', $normalized );
		if ( 1 === preg_match( self::OUTWARD_ONLY_REGEX, $compact ) ) {
			return $compact;
		}

		return null;
	}
}