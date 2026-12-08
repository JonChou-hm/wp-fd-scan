<?php
/**
 * Filesystem path helpers.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

defined( 'ABSPATH' ) || exit;

class Paths {

	/**
	 * Map a same-origin asset URL to its local filesystem path.
	 *
	 * Works on subdirectory installs and custom wp-content locations by
	 * mapping through content_url()/WP_CONTENT_DIR first, then falling back
	 * to the site root with the install subdirectory stripped. Returns an
	 * empty string for external or unresolvable URLs.
	 *
	 * @param string $url Asset URL.
	 * @return string Absolute local path, or '' if it cannot be mapped.
	 */
	public static function url_to_path( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( 'c0.wp.com' === $host ) {
			return self::jetpack_core_path( $url );
		}
		if ( $host && $host !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return '';
		}

		$path = wp_parse_url( strtok( (string) $url, '?' ), PHP_URL_PATH );
		if ( ! $path || ! self::is_static_asset( $path ) ) {
			return '';
		}

		// Prefer mapping via wp-content (handles custom/moved content dirs).
		$content_path = wp_parse_url( content_url(), PHP_URL_PATH );
		if ( $content_path && 0 === strpos( $path, $content_path ) ) {
			return WP_CONTENT_DIR . substr( $path, strlen( $content_path ) );
		}

		// Fall back to the WP root, stripping any install subdirectory prefix.
		$site_path = wp_parse_url( site_url( '/' ), PHP_URL_PATH );
		if ( $site_path && '/' !== $site_path && 0 === strpos( $path, $site_path ) ) {
			$path = substr( $path, strlen( $site_path ) );
		}

		return ABSPATH . ltrim( $path, '/' );
	}

	/**
	 * Whether a URL path names a static asset file that may be read from disk.
	 * A stylesheet served by a .php script (dynamic CSS) must never be read
	 * as a file — that would publish its PHP source in the optimized CSS —
	 * and no path may climb out of its folder.
	 *
	 * @param string $path URL path.
	 * @return bool
	 */
	private static function is_static_asset( $path ) {
		$path = rawurldecode( $path );
		if ( false !== strpos( $path, '..' ) || false !== strpos( $path, "\0" ) ) {
			return false;
		}
		return (bool) preg_match( '#\.(?:css|js|png|jpe?g|gif|webp|avif|svg|ico|bmp|woff2?|ttf|otf|eot)$#i', $path );
	}

	/**
	 * Jetpack's Site Accelerator serves WordPress core files from
	 * c0.wp.com/c/<version>/wp-includes/… . When that version is the one
	 * installed here, the file is identical to our own copy, so it can be
	 * minified, combined and loaded without blocking like any local file —
	 * otherwise these core stylesheets stay render-blocking on every page.
	 *
	 * @param string $url c0.wp.com URL.
	 * @return string Local path, or '' when it is not a matching core file.
	 */
	private static function jetpack_core_path( $url ) {
		$path = (string) wp_parse_url( strtok( (string) $url, '?' ), PHP_URL_PATH );
		if ( false !== strpos( $path, '..' ) || ! preg_match( '#^/c/([^/]+)/((?:wp-includes|wp-admin)/.+)$#', $path, $m ) ) {
			return '';
		}
		if ( $m[1] !== get_bloginfo( 'version' ) ) {
			return ''; // A different WordPress version: the files may differ.
		}
		return ABSPATH . $m[2];
	}
}
