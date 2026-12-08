<?php
/**
 * Class names in CSS selectors.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Styling;

defined( 'ABSPATH' ) || exit;

/**
 * Escapes a class name for a CSS selector exactly as Tailwind CSS does (the
 * CSS.escape() rules), so generated rules match the markup.
 */
final class SelectorEscaper {

	/**
	 * Escape a class name.
	 *
	 * @param string $value Class name.
	 * @return string Escaped name (without the leading dot).
	 */
	public static function escape( string $value ): string {
		$out    = '';
		// Split into characters without the mbstring extension (not every server has it).
		$chars  = preg_split( '//u', $value, -1, PREG_SPLIT_NO_EMPTY );
		$chars  = false === $chars ? str_split( $value ) : $chars;
		$length = count( $chars );

		foreach ( $chars as $i => $char ) {
			// Only ASCII needs escaping; any longer character counts as "128 or above".
			$code = 1 === strlen( $char ) ? ord( $char ) : 128;
			if ( 0 === $code ) {
				$out .= "\u{FFFD}";
			} elseif ( ( $code >= 1 && $code <= 31 ) || 127 === $code || ( 0 === $i && $code >= 48 && $code <= 57 ) || ( 1 === $i && $code >= 48 && $code <= 57 && '-' === $chars[0] ) ) {
				$out .= '\\' . dechex( $code ) . ' ';
			} elseif ( 0 === $i && 1 === $length && 45 === $code ) {
				$out .= '\\' . $char;
			} elseif ( $code >= 128 || 45 === $code || 95 === $code || ( $code >= 48 && $code <= 57 ) || ( $code >= 65 && $code <= 90 ) || ( $code >= 97 && $code <= 122 ) ) {
				$out .= $char;
			} else {
				$out .= '\\' . $char;
			}
		}

		return $out;
	}
}
