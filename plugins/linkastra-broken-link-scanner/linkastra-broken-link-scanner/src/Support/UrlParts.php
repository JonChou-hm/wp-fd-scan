<?php
/**
 * Locale-independent URL splitting (replacement for parse_url()).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Splits a URL with the RFC 3986 (appendix B) regular expression.
 *
 * PHP's parse_url() (and so wp_parse_url()) replaces "control characters"
 * with "_" using the C library's iscntrl(), which follows the server locale:
 * under a Latin-1 locale the bytes 0x80–0x9F count as control characters,
 * and those bytes occur inside most UTF-8 characters. A host like
 * "例え.テスト" then comes back corrupted. This parser works on bytes only and
 * returns the same keys as parse_url().
 */
final class UrlParts {

	/**
	 * Split a URL.
	 *
	 * @param string $url URL.
	 * @return array|false Keys like parse_url(): scheme, host, port (int), user, pass, path, query, fragment; false if malformed.
	 */
	public static function parse( $url ) {
		$url = (string) $url;

		if ( ! preg_match( '~\A(?:([A-Za-z][A-Za-z0-9+.\-]*):)?(?://([^/?#]*))?([^?#]*)(?:\?([^#]*))?(?:#(.*))?\z~s', $url, $m, PREG_UNMATCHED_AS_NULL ) ) {
			return false;
		}

		$parts = array();

		// Group 1 is null without a scheme; when present it is never empty.
		if ( isset( $m[1] ) ) {
			$parts['scheme'] = $m[1];
		}

		// Group 2 is null when there is no "//" authority part at all.
		if ( isset( $m[2] ) ) {
			$authority = $m[2];
			// An empty authority (three slashes after the scheme) is malformed; only the file scheme allows it.
			if ( '' === $authority && ( ! isset( $parts['scheme'] ) || 'file' !== Ascii::lower( $parts['scheme'] ) ) ) {
				return false;
			}

			$at = strrpos( $authority, '@' );

			if ( false !== $at ) {
				$userinfo  = substr( $authority, 0, $at );
				$authority = substr( $authority, $at + 1 );
				$colon     = strpos( $userinfo, ':' );

				if ( false === $colon ) {
					$parts['user'] = $userinfo;
				} else {
					$parts['user'] = substr( $userinfo, 0, $colon );
					$parts['pass'] = substr( $userinfo, $colon + 1 );
				}
			}

			$port = '';

			if ( '' !== $authority && '[' === $authority[0] ) {
				$end = strpos( $authority, ']' );
				if ( false === $end ) {
					return false;
				}
				$host = substr( $authority, 0, $end + 1 );
				$rest = (string) substr( $authority, $end + 1 );
				if ( '' !== $rest ) {
					if ( ':' !== $rest[0] ) {
						return false;
					}
					$port = substr( $rest, 1 );
				}
			} else {
				$colon = strrpos( $authority, ':' );
				$host  = false === $colon ? $authority : substr( $authority, 0, $colon );
				$port  = false === $colon ? '' : (string) substr( $authority, $colon + 1 );
			}

			if ( '' !== $port ) {
				if ( ! Ascii::is_digits( $port ) || (int) $port > 65535 ) {
					return false;
				}
				$parts['port'] = (int) $port;
			}

			if ( '' !== $host ) {
				$parts['host'] = $host;
			}
		}//end if

		// The path group always matches (possibly empty).
		if ( '' !== $m[3] ) {
			$parts['path'] = $m[3];
		}

		if ( isset( $m[4] ) && '' !== $m[4] ) {
			$parts['query'] = $m[4];
		}

		if ( isset( $m[5] ) && '' !== $m[5] ) {
			$parts['fragment'] = $m[5];
		}

		return $parts;
	}

	/**
	 * Host of a URL ('' if none).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function host( $url ) {
		$parts = self::parse( $url );

		return is_array( $parts ) && isset( $parts['host'] ) ? $parts['host'] : '';
	}
}
