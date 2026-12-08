<?php
/**
 * URL path normalisation.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a request URI into a safe, query-free, ASCII-only path. The query string is dropped because
 * it can carry personal data (e.g. an email address in a tracking link). Pure PHP, no WordPress calls.
 */
final class Path_Normalizer {

	/**
	 * Longest stored path, matching the `path` column.
	 */
	const MAX_LENGTH = 255;

	/**
	 * Normalises a request URI or absolute URL to a path.
	 *
	 * @param mixed $uri Request URI, absolute URL or anything else.
	 * @return string Path starting with "/" and at most MAX_LENGTH bytes. Never contains "?" or "#".
	 */
	public static function normalize( $uri ) {
		if ( ! is_string( $uri ) ) {
			return '/';
		}

		// Absolute URL: keep only what follows the host.
		$uri = preg_replace( '#^[a-z][a-z0-9+.\-]*://[^/?\#]*#i', '', $uri );

		// Drop query string and fragment first so nothing from them can survive.
		$cut = strcspn( $uri, '?#' );
		$uri = substr( $uri, 0, $cut );

		// Control characters out; markup characters and every byte outside printable ASCII become %XX.
		$uri = preg_replace( '/[\x00-\x1F\x7F]/', '', $uri );
		$uri = preg_replace_callback(
			'/[^\x21-\x7E]|[<>"\'`{}|^\\\\]/',
			static function ( $match ) {
				return sprintf( '%%%02X', ord( $match[0] ) );
			},
			$uri
		);

		if ( '' === $uri || '/' !== $uri[0] ) {
			$uri = '/' . $uri;
		}

		if ( strlen( $uri ) > self::MAX_LENGTH ) {
			$uri = substr( $uri, 0, self::MAX_LENGTH );
			// Do not leave half of a %XX escape at the cut.
			$uri = preg_replace( '/%[0-9A-F]?$/', '', $uri );
		}

		return $uri;
	}

	/**
	 * Hash used in the unique keys.
	 *
	 * @param string $path Normalised path.
	 * @return string 32 hex characters.
	 */
	public static function hash( $path ) {
		return md5( $path );
	}
}
