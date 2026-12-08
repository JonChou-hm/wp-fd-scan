<?php
/**
 * Pick the file to serve for a plugin asset.
 *
 * `npm run build:js` writes a `.min.js` next to every hand-written script.
 * On the front end that file is served instead of the source whenever the
 * `sweipe_minified_assets` filter (Sweipe → Performance) says so, the file
 * exists, and it is not older than the source it was built from — a stale
 * minified copy would silently ship yesterday's code.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Static helpers shared by the theme-part and Elementor enqueues.
 */
class AssetService {

	/**
	 * Memoised per-request answer of the `sweipe_minified_assets` filter.
	 *
	 * @var bool|null
	 */
	private static ?bool $use_minified = null;

	/**
	 * Whether minified files should be served on this request.
	 *
	 * @return bool
	 */
	public static function use_minified(): bool {
		if ( null === self::$use_minified ) {
			self::$use_minified = (bool) apply_filters(
				'sweipe_minified_assets',
				! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG )
			);
		}
		return self::$use_minified;
	}

	/**
	 * Plugin-relative path of the script to serve for a source script.
	 *
	 * @param string $relative Path relative to the plugin root, e.g. `assets/js/elementor/form.js`.
	 * @return string The `.min.js` sibling when it should be served, otherwise $relative unchanged.
	 */
	public static function script_path( string $relative ): string {
		if ( ! self::use_minified() || ! str_ends_with( $relative, '.js' ) || str_ends_with( $relative, '.min.js' ) ) {
			return $relative;
		}

		$min      = substr( $relative, 0, -3 ) . '.min.js';
		$src_path = SWEIPE_WIDGETS_DIR . '/' . $relative;
		$min_path = SWEIPE_WIDGETS_DIR . '/' . $min;

		if ( ! is_readable( $min_path ) ) {
			return $relative;
		}

		$src_time = is_readable( $src_path ) ? (int) filemtime( $src_path ) : 0;
		$min_time = (int) filemtime( $min_path );

		return $min_time >= $src_time ? $min : $relative;
	}

	/**
	 * Cache-busting version for a plugin asset: plugin version + mtime of the served file.
	 *
	 * @param string $relative Path relative to the plugin root (the file actually served).
	 * @return string
	 */
	public static function version( string $relative ): string {
		$path = SWEIPE_WIDGETS_DIR . '/' . $relative;
		$time = is_readable( $path ) ? (string) filemtime( $path ) : '';
		return '' !== $time ? SWEIPE_WIDGETS_VERSION . '.' . $time : SWEIPE_WIDGETS_VERSION;
	}

	/**
	 * The stylesheet to read when it is printed inline (RS-G): the `-rtl.css` sibling written
	 * by `npm run build:rtl` on an RTL site, when it exists, else the file itself. Linked
	 * sheets get the same swap from the theme's `style_loader_src` filter.
	 *
	 * @param string $path Absolute path of a `.css` file.
	 * @return string
	 */
	public static function css_for_direction( string $path ): string {
		if ( ! function_exists( 'is_rtl' ) || ! is_rtl() || ! str_ends_with( $path, '.css' ) || str_ends_with( $path, '-rtl.css' ) ) {
			return $path;
		}

		$rtl = substr( $path, 0, -4 ) . '-rtl.css';

		return file_exists( $rtl ) ? $rtl : $path;
	}
}
