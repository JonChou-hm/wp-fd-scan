<?php
/**
 * Canonical form for absolute URLs (identity and de-duplication).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Url;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Conservative URL normalisation (ADR-005).
 *
 * Applied: lowercase scheme and host, IDN host → punycode, drop default port,
 * drop fragment, empty path → "/", RFC 3986 percent-encoding normalisation
 * (uppercase hex, decode unreserved characters, encode spaces/non-ASCII),
 * drop a lone trailing "?".
 *
 * Deliberately kept: path case, trailing slash, query order and content,
 * http vs https — each can change which resource a server returns.
 *
 * URLs with credentials (user:pass@) are rejected: they are never requested.
 */
final class UrlNormalizer {

	const SKIP_CREDENTIALS = 'credentials';
	const SKIP_INVALID     = 'invalid';

	/**
	 * Reason the last normalize() returned null.
	 *
	 * @var string
	 */
	private $last_skip = '';

	/**
	 * Why the last call returned null ('' if it succeeded).
	 *
	 * @return string
	 */
	public function last_skip_reason() {
		return $this->last_skip;
	}

	/**
	 * Normalise an absolute http(s) URL.
	 *
	 * @param string $url Absolute URL (e.g. from HrefResolver).
	 * @return string|null Canonical URL, or null if invalid or not allowed.
	 */
	public function normalize( $url ) {
		$this->last_skip = '';

		if ( ! preg_match( '~^([a-z][a-z0-9+.\-]*)://([^/?#]*)([^?#]*)(?:\?([^#]*))?(?:#.*)?$~is', trim( (string) $url ), $m ) ) {
			return $this->skip( self::SKIP_INVALID );
		}

		$scheme    = \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $m[1] );
		$authority = $m[2];
		$path      = $m[3];
		$query     = isset( $m[4] ) ? $m[4] : '';

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return $this->skip( self::SKIP_INVALID );
		}

		if ( false !== strpos( $authority, '@' ) ) {
			return $this->skip( self::SKIP_CREDENTIALS );
		}

		$port = '';

		if ( '' !== $authority && '[' === $authority[0] ) {
			$end = strpos( $authority, ']' );
			if ( false === $end ) {
				return $this->skip( self::SKIP_INVALID );
			}
			$host = \Linkastra\BrokenLinkScanner\Support\Ascii::lower( substr( $authority, 0, $end + 1 ) );
			$rest = substr( $authority, $end + 1 );
			if ( '' !== $rest ) {
				if ( ! preg_match( '/^:(\d*)$/', $rest, $pm ) ) {
					return $this->skip( self::SKIP_INVALID );
				}
				$port = $pm[1];
			}
		} else {
			$colon = strrpos( $authority, ':' );
			$host  = false === $colon ? $authority : substr( $authority, 0, $colon );
			$port  = false === $colon ? '' : substr( $authority, $colon + 1 );
			$host  = self::normalize_host( $host );

			if ( null === $host ) {
				return $this->skip( self::SKIP_INVALID );
			}
		}//end if

		if ( '' === $host || ( '' !== $port && ( ! \Linkastra\BrokenLinkScanner\Support\Ascii::is_digits( $port ) || (int) $port < 1 || (int) $port > 65535 ) ) ) {
			return $this->skip( self::SKIP_INVALID );
		}

		if ( ( 'http' === $scheme && 80 === (int) $port ) || ( 'https' === $scheme && 443 === (int) $port ) ) {
			$port = '';
		}

		$path  = '' === $path ? '/' : self::normalize_component( HrefResolver::remove_dot_segments( $path ), "/:@!$&'()*+,;=" );
		$query = self::normalize_component( $query, "/?:@!$&'()*+,;=" );

		return $scheme . '://' . $host . ( '' !== $port ? ':' . ltrim( $port, '0' ) : '' ) . $path . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * Lowercase, strip trailing dot, convert IDN to punycode.
	 *
	 * @param string $host Host.
	 * @return string|null Null if not a valid host.
	 */
	public static function normalize_host( $host ) {
		$host = rtrim( (string) $host, '.' );

		if ( '' === $host || strlen( $host ) > 253 * 4 ) {
			return null;
		}

		if ( preg_match( '/[^\x20-\x7e]/', $host ) ) {
			if ( ! function_exists( 'idn_to_ascii' ) ) {
				return mb_strtolower( $host, 'UTF-8' );
				// Without ext-intl, keep Unicode (still lowercase).
			}

			$ascii = defined( 'INTL_IDNA_VARIANT_UTS46' ) ? idn_to_ascii( $host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46 ) : idn_to_ascii( $host );

			if ( false === $ascii ) {
				return null;
			}

			$host = $ascii;
		}

		$host = \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $host );

		return preg_match( '/^[a-z0-9_.\-]+$/', $host ) ? $host : null;
	}

	/**
	 * Percent-encoding normalisation for a path or query.
	 *
	 * - "%xx" escapes: hex uppercased; unreserved characters decoded.
	 * - Characters outside the allowed set (spaces, non-ASCII, quotes …) encoded as UTF-8.
	 * - A stray "%" not followed by two hex digits is encoded as "%25".
	 *
	 * @param string $component Raw component.
	 * @param string $allowed   Reserved characters allowed literally in this component.
	 * @return string
	 */
	public static function normalize_component( $component, $allowed ) {
		$out = '';
		$len = strlen( $component );

		for ( $i = 0; $i < $len; $i++ ) {
			$c = $component[ $i ];

			if ( '%' === $c && $i + 2 < $len && \Linkastra\BrokenLinkScanner\Support\Ascii::is_hex_pair( substr( $component, $i + 1, 2 ) ) ) {
				$byte = chr( hexdec( substr( $component, $i + 1, 2 ) ) );
				$out .= self::is_unreserved( $byte ) ? $byte : '%' . \Linkastra\BrokenLinkScanner\Support\Ascii::upper( substr( $component, $i + 1, 2 ) );
				$i   += 2;
				continue;
			}

			if ( self::is_unreserved( $c ) || false !== strpos( $allowed, $c ) ) {
				$out .= $c;
				continue;
			}

			$out .= '%' . \Linkastra\BrokenLinkScanner\Support\Ascii::upper( bin2hex( $c ) );
		}

		return $out;
	}

	/**
	 * RFC 3986 unreserved characters: ALPHA / DIGIT / "-" / "." / "_" / "~".
	 *
	 * @param string $c One byte.
	 * @return bool
	 */
	private static function is_unreserved( $c ) {
		return \Linkastra\BrokenLinkScanner\Support\Ascii::is_unreserved( $c );
	}

	/**
	 * Record a skip reason.
	 *
	 * @param string $reason Reason.
	 * @return null
	 */
	private function skip( $reason ) {
		$this->last_skip = $reason;
		return null;
	}
}
