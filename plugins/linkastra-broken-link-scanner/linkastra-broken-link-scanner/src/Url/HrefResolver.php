<?php
/**
 * Turns a raw href into an absolute http(s) URL, or rejects it.
 *
 * Phase 3 scope: scheme filtering, relative-reference resolution
 * (RFC 3986 §5.2) and fragment removal — enough to de-duplicate links
 * within a post. Canonicalisation (host case, default ports, IDN) and
 * exclusion rules are layered on in Phase 5 (UrlNormalizer).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Url;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure-PHP href resolver (no network, no WordPress calls).
 */
final class HrefResolver {

	const SKIP_EMPTY    = 'empty';
	const SKIP_FRAGMENT = 'fragment_only';
	const SKIP_SCHEME   = 'unsupported_scheme';
	const SKIP_INVALID  = 'invalid';

	/**
	 * Reason the last resolve() returned null.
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
	 * Resolve $href against $base.
	 *
	 * @param string $href Raw href (HTML entities already decoded by the DOM parser).
	 * @param string $base Absolute http(s) URL of the page the link is on.
	 * @return string|null Absolute URL without fragment, or null if skipped.
	 */
	public function resolve( $href, $base ) {
		$this->last_skip = '';

		// URL spec: strip leading/trailing C0 controls and spaces; remove tabs/newlines anywhere
		// (this also defeats "java\tscript:" obfuscation).
		$href = (string) preg_replace( '/[\t\n\r]/', '', trim( (string) $href, "\x00..\x20" ) );

		if ( '' === $href ) {
			return $this->skip( self::SKIP_EMPTY );
		}

		if ( '#' === $href[0] ) {
			return $this->skip( self::SKIP_FRAGMENT );
		}

		if ( preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $href, $m ) && ! in_array( \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $m[1] ), array( 'http', 'https' ), true ) ) {
			return $this->skip( self::SKIP_SCHEME );
		}

		$base_parts = self::split( $base );

		if ( null === $base_parts || '' === $base_parts['host'] || ! in_array( $base_parts['scheme'], array( 'http', 'https' ), true ) ) {
			return $this->skip( self::SKIP_INVALID );
		}

		$ref = self::split( $href );

		if ( null === $ref ) {
			return $this->skip( self::SKIP_INVALID );
		}

		$target = self::merge( $base_parts, $ref );

		if ( '' === $target['host'] || ! in_array( $target['scheme'], array( 'http', 'https' ), true ) ) {
			return $this->skip( self::SKIP_INVALID );
		}

		return self::build( $target );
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

	/**
	 * Split a URI reference into components (RFC 3986 appendix B regex).
	 *
	 * @param string $uri URI reference.
	 * @return array{scheme:string, authority:string|null, host:string, path:string, query:string|null}|null
	 */
	private static function split( $uri ) {
		// With PREG_UNMATCHED_AS_NULL a missing authority is null, while an empty one is an empty string.
		if ( ! preg_match( '~^(?:([^:/?#]+):)?(?://([^/?#]*))?([^?#]*)(?:\?([^#]*))?(?:#(.*))?$~s', $uri, $m, PREG_UNMATCHED_AS_NULL ) ) {
			return null;
		}

		$authority = isset( $m[2] ) ? $m[2] : null;

		return array(
			'scheme'    => \Linkastra\BrokenLinkScanner\Support\Ascii::lower( isset( $m[1] ) ? $m[1] : '' ),
			'authority' => $authority,
			'host'      => null === $authority ? '' : self::host_of( $authority ),
			'path'      => $m[3],
			'query'     => isset( $m[4] ) ? $m[4] : null,
		);
	}

	/**
	 * Host part of an authority (drops userinfo and port).
	 *
	 * @param string $authority Authority.
	 * @return string
	 */
	private static function host_of( $authority ) {
		$at = strrpos( $authority, '@' );
		if ( false !== $at ) {
			$authority = substr( $authority, $at + 1 );
		}

		if ( '' !== $authority && '[' === $authority[0] ) {
			$end = strpos( $authority, ']' );
			return false === $end ? '' : substr( $authority, 0, $end + 1 );
		}

		$colon = strrpos( $authority, ':' );

		return false === $colon ? $authority : substr( $authority, 0, $colon );
	}

	/**
	 * RFC 3986 §5.2.2 reference resolution.
	 *
	 * @param array $base Base components.
	 * @param array $ref  Reference components.
	 * @return array Target components.
	 */
	private static function merge( array $base, array $ref ) {
		if ( '' !== $ref['scheme'] ) {
			$target          = $ref;
			$target['path']  = self::remove_dot_segments( $ref['path'] );
			$target['query'] = $ref['query'];
			return $target;
		}

		$target = array( 'scheme' => $base['scheme'] );

		if ( null !== $ref['authority'] ) {
			$target['authority'] = $ref['authority'];
			$target['host']      = $ref['host'];
			$target['path']      = self::remove_dot_segments( $ref['path'] );
			$target['query']     = $ref['query'];
			return $target;
		}

		$target['authority'] = $base['authority'];
		$target['host']      = $base['host'];

		if ( '' === $ref['path'] ) {
			$target['path']  = $base['path'];
			$target['query'] = null !== $ref['query'] ? $ref['query'] : $base['query'];
			return $target;
		}

		if ( '/' === $ref['path'][0] ) {
			$target['path'] = self::remove_dot_segments( $ref['path'] );
		} else {
			// Merge: base path up to and including its last "/", then the reference path.
			$dir            = ( '' === $base['path'] ) ? '/' : substr( $base['path'], 0, (int) strrpos( $base['path'], '/' ) + 1 );
			$target['path'] = self::remove_dot_segments( $dir . $ref['path'] );
		}

		$target['query'] = $ref['query'];

		return $target;
	}

	/**
	 * RFC 3986 §5.2.4.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function remove_dot_segments( $path ) {
		$output = array();
		$input  = (string) $path;

		while ( '' !== $input ) {
			if ( 0 === strpos( $input, '../' ) ) {
				$input = substr( $input, 3 );
			} elseif ( 0 === strpos( $input, './' ) ) {
				$input = substr( $input, 2 );
			} elseif ( 0 === strpos( $input, '/./' ) ) {
				$input = substr( $input, 2 );
			} elseif ( '/.' === $input ) {
				$input = '/';
			} elseif ( 0 === strpos( $input, '/../' ) ) {
				$input = substr( $input, 3 );
				array_pop( $output );
			} elseif ( '/..' === $input ) {
				$input = '/';
				array_pop( $output );
			} elseif ( '.' === $input || '..' === $input ) {
				$input = '';
			} else {
				$next     = strpos( $input, '/', 1 );
				$segment  = false === $next ? $input : substr( $input, 0, $next );
				$input    = false === $next ? '' : substr( $input, $next );
				$output[] = $segment;
			}//end if
		}//end while

		return implode( '', $output );
	}

	/**
	 * Recompose components into a URL (no fragment). An empty path becomes "/".
	 *
	 * @param array $t Components.
	 * @return string
	 */
	private static function build( array $t ) {
		$path = '' === $t['path'] ? '/' : $t['path'];

		return $t['scheme'] . '://' . $t['authority'] . $path . ( null !== $t['query'] ? '?' . $t['query'] : '' );
	}
}
