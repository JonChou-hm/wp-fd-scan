<?php
/**
 * Locale-independent ASCII helpers.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ASCII-only string helpers.
 *
 * PHP's ctype_* functions (all versions) and strtolower()/strtoupper()
 * (before PHP 8.2) follow the server's locale. Under a Latin-1 locale, for
 * example, ctype_alnum("\xE4") is true and strtolower("\xC4") returns "\xE4",
 * which corrupts UTF-8 URLs byte by byte. URLs, hosts, schemes and HTTP
 * headers are ASCII protocols, so the plugin uses these helpers instead.
 */
final class Ascii {

	const UPPER = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
	const LOWER = 'abcdefghijklmnopqrstuvwxyz';

	/**
	 * Lowercase A–Z only; every other byte is left untouched.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function lower( $text ) {
		return strtr( (string) $text, self::UPPER, self::LOWER );
	}

	/**
	 * Uppercase a–z only; every other byte is left untouched.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function upper( $text ) {
		return strtr( (string) $text, self::LOWER, self::UPPER );
	}

	/**
	 * Whether the string is one or more ASCII digits 0–9.
	 *
	 * @param mixed $text Value.
	 * @return bool
	 */
	public static function is_digits( $text ) {
		return is_scalar( $text ) && 1 === preg_match( '/\A[0-9]+\z/', (string) $text );
	}

	/**
	 * Whether the string is exactly two hexadecimal digits.
	 *
	 * @param string $text Value.
	 * @return bool
	 */
	public static function is_hex_pair( $text ) {
		return 1 === preg_match( '/\A[0-9A-Fa-f]{2}\z/', (string) $text );
	}

	/**
	 * Whether a single byte is an RFC 3986 unreserved character (A–Z a–z 0–9 - . _ ~).
	 *
	 * @param string $c One byte.
	 * @return bool
	 */
	public static function is_unreserved( $c ) {
		return 1 === preg_match( '/\A[A-Za-z0-9\-._~]\z/', (string) $c );
	}
}
