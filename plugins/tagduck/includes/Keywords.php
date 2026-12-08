<?php
/**
 * Image keyword normalisation (the one place; the JS chips mirror it).
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * What may become an "Image keyword" term. Matches the TagDuck PATCH limits (50 characters, 50 per image).
 * The JS mirror (`src/lib/keywords.js`) follows the same rules: strip tags, trim, collapse whitespace, commas
 * become spaces, case-insensitive de-duplication, 50 characters per keyword, 50 keywords per image. This class is
 * the authority: known differences are the edge cases of `sanitize_text_field` and the no-break space (U+00A0),
 * which PHP's `\s` (non-UCP) and `trim()` keep but JS treats as whitespace. The UI adopts the list this returns.
 */
final class Keywords {

	/** Longest keyword, in characters. */
	public const MAX_LENGTH = 50;

	/** Most keywords one image gets. */
	public const MAX_COUNT = 50;

	/**
	 * Normalises a keyword list (or a comma separated string).
	 *
	 * The first spelling wins on a case-insensitive duplicate. Accents are kept: "Krakow" and "Kraków" are two
	 * keywords (WordPress stores them as two terms too).
	 *
	 * @param mixed $raw List of strings, or one string.
	 * @return list<string>
	 */
	public static function normalize( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = explode( ',', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out  = array();
		$seen = array();
		foreach ( $raw as $keyword ) {
			if ( ! is_string( $keyword ) ) {
				continue;
			}
			$keyword = sanitize_text_field( str_replace( ',', ' ', $keyword ) );
			$keyword = trim( (string) preg_replace( '/\s+/u', ' ', $keyword ) );
			$keyword = trim( mb_substr( $keyword, 0, self::MAX_LENGTH ) );
			if ( '' === $keyword ) {
				continue;
			}
			$key = mb_strtolower( $keyword );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $keyword;
			if ( count( $out ) >= self::MAX_COUNT ) {
				break;
			}
		}

		return $out;
	}
}
