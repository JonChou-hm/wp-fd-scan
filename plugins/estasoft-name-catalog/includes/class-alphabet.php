<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The letters the A-Z browsing bar offers, and how a chosen letter is
 * matched against name titles.
 *
 * Why this exists: the letter used to be validated in three places with
 * /^[A-Z]$/ and matched with the same LIKE query copied in two places, which
 * made Kurdish letters impossible (no C-cedilla, S-cedilla, I-circumflex...).
 *
 * The matching problem, verified against real MariaDB with both common
 * WordPress collations: a normal LIKE 'C%' is accent-insensitive, so it also
 * returns names starting with C-cedilla (and S/S-cedilla, I/I-circumflex are
 * merged the same way). The Kurdish presets therefore compare BYTES
 * (LIKE BINARY), which is exact - and because a binary compare is also
 * case-sensitive, each letter is matched in both its upper and lower case
 * forms. Binary matching also removes any dependence on which collation a
 * host happens to use.
 *
 * Sorani (Arabic script) needs a different fix. MariaDB already keeps its
 * letters apart, but names typed on an ARABIC keyboard use kaf, yeh and heh
 * instead of the Kurdish forms, so those names would silently fall outside
 * their letter. Those variants are folded into the right letter here.
 *
 * The default preset ("latin") is deliberately left exactly as it always
 * behaved, so existing sites see no change unless they opt in.
 */
class WPNED_Alphabet {

	const DEFAULT_KEY = 'latin';

	/**
	 * @return array<string, array{label:string, exact:bool, rtl:bool, cased:bool, letters:string[], variants:array<string,string[]>}>
	 */
	public static function presets() {
		return array(
			'latin'         => array(
				'label'    => __( 'Latin A-Z (default)', 'estasoft-name-catalog' ),
				'exact'    => false, // unchanged legacy behaviour: C also matches C-cedilla
				'rtl'      => false,
				'cased'    => true,
				'letters'  => range( 'A', 'Z' ),
				'variants' => array(),
			),
			'kurdish_latin' => array(
				'label'    => __( 'Kurdish Latin (Hawar) - adds Ç Ê Î Ş Û', 'estasoft-name-catalog' ),
				'exact'    => true,
				'rtl'      => false,
				'cased'    => true,
				'letters'  => array( 'A', 'B', 'C', 'Ç', 'D', 'E', 'Ê', 'F', 'G', 'H', 'I', 'Î', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'Ş', 'T', 'U', 'Û', 'V', 'W', 'X', 'Y', 'Z' ),
				'variants' => array(),
			),
			'sorani'        => array(
				'label'    => __( 'Sorani Kurdish (Arabic script)', 'estasoft-name-catalog' ),
				'exact'    => true,
				'rtl'      => true,
				'cased'    => false,
				'letters'  => array( 'ئ', 'ا', 'ب', 'پ', 'ت', 'ج', 'چ', 'ح', 'خ', 'د', 'ر', 'ڕ', 'ز', 'ژ', 'س', 'ش', 'ع', 'غ', 'ف', 'ڤ', 'ق', 'ک', 'گ', 'ل', 'ڵ', 'م', 'ن', 'ھ', 'ە', 'و', 'ۆ', 'ی', 'ێ' ),
				// Arabic-keyboard forms of letters, folded into the Kurdish letter.
				'variants' => array(
					'ک' => array( 'ك' ),
					'ی' => array( 'ي', 'ى' ),
					'ھ' => array( 'ه' ), // word-initially this is the consonant "h"
				),
			),
		);
	}

	/**
	 * @return string Key of the preset chosen in Settings (falls back to the default).
	 */
	public static function active_key() {
		$key = class_exists( 'WPNED_Settings' ) ? WPNED_Settings::get( 'alphabet' ) : self::DEFAULT_KEY;
		return isset( self::presets()[ $key ] ) ? $key : self::DEFAULT_KEY;
	}

	/**
	 * @param string|null $key
	 * @return array
	 */
	private static function preset( $key = null ) {
		$presets = self::presets();
		$key     = ( null !== $key && isset( $presets[ $key ] ) ) ? $key : self::active_key();
		return $presets[ $key ];
	}

	/**
	 * @param string|null $key
	 * @return string[] Letters to show, in order.
	 */
	public static function letters( $key = null ) {
		return self::preset( $key )['letters'];
	}

	public static function is_rtl( $key = null ) {
		return (bool) self::preset( $key )['rtl'];
	}

	public static function is_exact( $key = null ) {
		return (bool) self::preset( $key )['exact'];
	}

	/**
	 * Composes text to NFC (precomposed) form. A cedilla typed as "C" plus a
	 * combining mark looks identical to a precomposed C-cedilla but compares
	 * differently as bytes, so it would land under C.
	 *
	 * Uses PHP's intl Normalizer when the server has it. Many shared hosts
	 * don't, so the letters Kurdish actually needs are also composed by a plain
	 * replacement table - the result is the same either way for those letters.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function nfc( $text ) {
		$text = (string) $text;

		if ( class_exists( 'Normalizer' ) ) {
			$normalized = Normalizer::normalize( $text, Normalizer::FORM_C );
			if ( false !== $normalized ) {
				$text = $normalized;
			}
		}

		return strtr(
			$text,
			array(
				"C\u{0327}" => 'Ç', "c\u{0327}" => 'ç',
				"S\u{0327}" => 'Ş', "s\u{0327}" => 'ş',
				"E\u{0302}" => 'Ê', "e\u{0302}" => 'ê',
				"I\u{0302}" => 'Î', "i\u{0302}" => 'î',
				"U\u{0302}" => 'Û', "u\u{0302}" => 'û',
			)
		);
	}

	/**
	 * What an imported name (or a letter from a URL) is cleaned to before it is
	 * stored or compared: NFC, plus - only when the Kurdish Latin preset is
	 * active - S with a comma below (Romanian, often typed by mistake) folded
	 * into Kurdish S-cedilla. That fold is deliberately NOT applied on other
	 * sites, where it would turn legitimate Romanian names like "Ștefan" into
	 * something else.
	 *
	 * @param string      $text
	 * @param string|null $key
	 * @return string
	 */
	public static function normalize_name( $text, $key = null ) {
		$text = self::nfc( $text );

		if ( 'kurdish_latin' === ( null === $key ? self::active_key() : $key ) ) {
			$text = strtr(
				$text,
				array(
					"\u{0218}"  => 'Ş', "\u{0219}"  => 'ş',
					"S\u{0326}" => 'Ş', "s\u{0326}" => 'ş',
				)
			);
		}

		return $text;
	}

	/**
	 * Every byte-form that counts as the given display letter.
	 *
	 * @param string      $letter A letter from letters().
	 * @param string|null $key
	 * @return string[]
	 */
	public static function forms( $letter, $key = null ) {
		$preset = self::preset( $key );
		$forms  = array( $letter );

		if ( $preset['cased'] ) {
			$forms[] = function_exists( 'mb_strtolower' ) ? mb_strtolower( $letter ) : strtolower( $letter );
		}
		if ( isset( $preset['variants'][ $letter ] ) ) {
			$forms = array_merge( $forms, $preset['variants'][ $letter ] );
		}

		return array_values( array_unique( $forms ) );
	}

	/**
	 * Turns whatever a visitor's URL/request supplied into one of the
	 * active preset's letters, or '' if it isn't one. This is the strict
	 * allow-list that keeps arbitrary text out of the query: only a letter
	 * from the fixed preset can ever get through.
	 *
	 * @param string      $raw
	 * @param string|null $key
	 * @return string
	 */
	public static function normalize_letter( $raw, $key = null ) {
		$raw = trim( self::normalize_name( (string) $raw, $key ) );
		if ( '' === $raw ) {
			return '';
		}

		$first = function_exists( 'mb_substr' ) ? mb_substr( $raw, 0, 1 ) : substr( $raw, 0, 1 );

		foreach ( self::letters( $key ) as $letter ) {
			foreach ( self::forms( $letter, $key ) as $form ) {
				if ( $first === $form ) {
					return $letter;
				}
			}
		}

		return '';
	}

	/**
	 * The prepared SQL condition restricting results to names that start
	 * with the given (already normalized) letter. Begins with " AND ".
	 *
	 * @param string      $letter
	 * @param string|null $key
	 * @return string
	 */
	public static function where_sql( $letter, $key = null ) {
		global $wpdb;

		// Fixed, never user-derived: $wpdb->posts is WordPress's own table-name property, and
		// "post_title" is a literal. SQL has no placeholder for identifiers, so this - unlike the
		// %s below, which is where the actual user-supplied $letter/$form value goes - has to be
		// interpolated directly; it just never contains anything an attacker could influence.
		$column = "{$wpdb->posts}.post_title";

		if ( ! self::is_exact( $key ) ) {
			// The original behaviour, unchanged.
			return $wpdb->prepare( " AND {$column} LIKE %s", $wpdb->esc_like( $letter ) . '%' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		$parts = array();
		foreach ( self::forms( $letter, $key ) as $form ) {
			$parts[] = $wpdb->prepare( "{$column} LIKE BINARY %s", $wpdb->esc_like( $form ) . '%' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		return ' AND ( ' . implode( ' OR ', $parts ) . ' )';
	}
}
