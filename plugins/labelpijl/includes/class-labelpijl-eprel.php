<?php
/**
 * Pure helpers for EPREL public URLs, energy classes and GTIN checks.
 * No WordPress calls and no network requests, so it is unit-testable.
 *
 * @package Labelpijl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * EPREL helper.
 */
class Labelpijl_Eprel {

	const BASE = 'https://eprel.ec.europa.eu';

	/**
	 * Class scales. Keys are stored in product meta.
	 *
	 * @var array<string, string[]>
	 */
	const SCALES = array(
		'ag'    => array( 'A', 'B', 'C', 'D', 'E', 'F', 'G' ),
		'appp'  => array( 'A+++', 'A++', 'A+', 'A', 'B', 'C', 'D' ),
		'appg'  => array( 'A+++', 'A++', 'A+', 'A', 'B', 'C', 'D', 'E', 'F', 'G' ),
		'tyres' => array( 'A', 'B', 'C', 'D', 'E' ),
	);

	/**
	 * Official seven-step colours (dark green to red), stretched to the scale length.
	 *
	 * @var string[]
	 */
	const COLOURS = array( '#00a651', '#50b848', '#bed630', '#fff200', '#fdb913', '#f37021', '#ed1c24' );

	/**
	 * EPREL fiche languages (the 24 EU languages).
	 *
	 * @var string[]
	 */
	const LANGS = array( 'BG', 'CS', 'DA', 'DE', 'ET', 'EL', 'EN', 'ES', 'FR', 'GA', 'HR', 'IT', 'LV', 'LT', 'HU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SL', 'FI', 'SV' );

	/**
	 * Normalise and validate an EPREL registration number (digits only).
	 *
	 * @param mixed $value Raw value.
	 * @return string Empty string when invalid.
	 */
	public static function sanitize_reg( $value ) {
		$value = preg_replace( '/\s+/', '', (string) $value );
		if ( preg_match( '#(?:/qr/|/product/(?:[a-z0-9]+/)?)(\d{1,12})#i', $value, $m ) ) {
			$value = $m[1]; // Accept a pasted EPREL QR or product URL.
		}
		return preg_match( '/^\d{1,12}$/', $value ) ? ltrim( $value, '0' ) : '';
	}

	/**
	 * Validate a GTIN-8/12/13/14 check digit.
	 *
	 * @param mixed $value Raw value.
	 * @return string Normalised GTIN or empty string.
	 */
	public static function sanitize_gtin( $value ) {
		$value = preg_replace( '/[\s-]+/', '', (string) $value );
		if ( ! preg_match( '/^(\d{8}|\d{12}|\d{13}|\d{14})$/', $value ) ) {
			return '';
		}
		$digits = array_map( 'intval', str_split( $value ) );
		$check  = array_pop( $digits );
		$sum    = 0;
		foreach ( array_reverse( $digits ) as $i => $d ) {
			$sum += $d * ( 0 === $i % 2 ? 3 : 1 );
		}
		return ( ( 10 - $sum % 10 ) % 10 ) === $check ? $value : '';
	}

	/**
	 * Is the class valid for the scale?
	 *
	 * @param string $scale Scale key.
	 * @param string $eclass Class.
	 * @return bool
	 */
	public static function valid_class( $scale, $eclass ) {
		return isset( self::SCALES[ $scale ] ) && in_array( $eclass, self::SCALES[ $scale ], true );
	}

	/**
	 * Arrow colour for a class on a scale.
	 *
	 * @param string $scale Scale key.
	 * @param string $eclass Class.
	 * @return string Hex colour.
	 */
	public static function colour( $scale, $eclass ) {
		$steps = self::SCALES[ $scale ] ?? self::SCALES['ag'];
		$pos   = array_search( $eclass, $steps, true );
		$pos   = false === $pos ? 0 : $pos;
		$n     = count( $steps );
		$idx   = $n > 1 ? (int) round( $pos * 6 / ( $n - 1 ) ) : 0;
		return self::COLOURS[ $idx ];
	}

	/**
	 * Text colour on the arrow (white except on yellow).
	 *
	 * @param string $hex Background.
	 * @return string
	 */
	public static function text_colour( $hex ) {
		return in_array( $hex, array( '#bed630', '#fff200', '#fdb913' ), true ) ? '#000000' : '#ffffff';
	}

	/**
	 * Label image URL (EPREL redirects to the generated label file).
	 *
	 * @param string $reg    Registration number.
	 * @param string $format PNG, SVG or PDF.
	 * @return string
	 */
	public static function label_url( $reg, $format = 'PNG' ) {
		$format = in_array( $format, array( 'PNG', 'SVG', 'PDF' ), true ) ? $format : 'PNG';
		return self::BASE . '/api/product/' . rawurlencode( $reg ) . '/labels?format=' . $format;
	}

	/**
	 * Product information sheet URL in a language.
	 *
	 * @param string $reg  Registration number.
	 * @param string $lang Two-letter EPREL language.
	 * @return string
	 */
	public static function fiche_url( $reg, $lang = 'EN' ) {
		$lang = in_array( $lang, self::LANGS, true ) ? $lang : 'EN';
		return self::BASE . '/api/product/' . rawurlencode( $reg ) . '/fiches?language=' . $lang;
	}

	/**
	 * Public EPREL product page.
	 *
	 * @param string $reg Registration number.
	 * @return string
	 */
	public static function product_url( $reg ) {
		return self::BASE . '/qr/' . rawurlencode( $reg );
	}

	/**
	 * Map a WordPress locale (nl_NL, de_DE_formal, el) to an EPREL language code.
	 *
	 * @param string $locale Locale.
	 * @param string $fallback Fallback code.
	 * @return string
	 */
	public static function lang_from_locale( $locale, $fallback = 'EN' ) {
		$code = strtoupper( substr( (string) $locale, 0, 2 ) );
		return in_array( $code, self::LANGS, true ) ? $code : ( in_array( $fallback, self::LANGS, true ) ? $fallback : 'EN' );
	}

	/**
	 * Inline SVG arrow: range on the left, coloured arrow with the class letter.
	 * Output is fully escaped by construction (class and scale are whitelisted).
	 *
	 * @param string $scale Scale key.
	 * @param string $eclass Class.
	 * @param string $title Accessible title (already plain text).
	 * @return string SVG markup or empty string.
	 */
	public static function arrow_svg( $scale, $eclass, $title ) {
		if ( ! self::valid_class( $scale, $eclass ) ) {
			return '';
		}
		$steps = self::SCALES[ $scale ];
		$bg    = self::colour( $scale, $eclass );
		$fg    = self::text_colour( $bg );
		$top   = $steps[0];
		$low   = $steps[ count( $steps ) - 1 ];
		$w     = 44 + 14 * strlen( $eclass );
		$esc   = static function ( $s ) {
			return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
		};
		return '<svg class="labelpijl-arrow" xmlns="http://www.w3.org/2000/svg" role="img" width="' . ( $w + 22 ) . '" height="36" viewBox="0 0 ' . ( $w + 22 ) . ' 36">'
			. '<title>' . $esc( $title ) . '</title>'
			. '<rect x="0.5" y="0.5" width="21" height="35" fill="#fff" stroke="#000"/>'
			. '<text x="11" y="13" font-size="10" font-family="Arial,sans-serif" font-weight="700" text-anchor="middle">' . $esc( $top ) . '</text>'
			. '<path d="M11 15v6m-2-2l2 2 2-2m-4-4l2-2 2 2" stroke="#000" fill="none" stroke-width="1"/>'
			. '<text x="11" y="32" font-size="10" font-family="Arial,sans-serif" font-weight="700" text-anchor="middle">' . $esc( $low ) . '</text>'
			. '<path d="M22 0.5H' . ( $w + 4 ) . 'L' . ( $w + 21.5 ) . ' 18L' . ( $w + 4 ) . ' 35.5H22Z" fill="' . $esc( $bg ) . '" stroke="#000"/>'
			. '<text x="' . ( 22 + ( $w - 18 ) / 2 + 8 ) . '" y="27" font-size="24" font-family="Arial,sans-serif" font-weight="700" fill="' . $esc( $fg ) . '" stroke="#000" stroke-width="0.6" text-anchor="middle">' . $esc( $eclass ) . '</text>'
			. '</svg>';
	}
}
