<?php
/**
 * Library facts: version, paths and URLs of the loaded copy.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

namespace Lazybee\Core;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Reports facts about the loaded library copy and the plugins consuming it.
 *
 * Read-only and free of side effects.
 *
 * @since 2.17.0
 */
final class Core {

	/**
	 * Returns the version of the library copy that won resolution.
	 *
	 * @since 2.17.0
	 *
	 * @return string Version number, or an empty string while no copy is loaded.
	 */
	public static function version() {
		return defined( 'LAZYBEE_CORE_LOADED' ) ? LAZYBEE_CORE_LOADED : '';
	}

	/**
	 * Returns the absolute path of the loaded library copy.
	 *
	 * @since 2.17.0
	 *
	 * @return string Directory path, or an empty string while no copy is loaded.
	 */
	public static function dir() {
		return defined( 'LAZYBEE_CORE_DIR' ) ? LAZYBEE_CORE_DIR : '';
	}

	/**
	 * Returns the directory name of the plugin the loaded copy sits in.
	 *
	 * That plugin is the base plugin of the family. The name is derived from
	 * the path so that no screen has to name the base plugin by slug.
	 *
	 * @since 2.28.0
	 *
	 * @return string Plugin directory name, or an empty string while no copy is loaded.
	 */
	public static function carrier_slug() {

		if ( ! defined( 'LAZYBEE_CORE_DIR' ) ) {
			return '';
		}

		return basename( dirname( LAZYBEE_CORE_DIR, 2 ) );
	}

	/**
	 * Returns the filesystem path of the Design System bundle of the loaded copy.
	 *
	 * The path counterpart of assets_url(), for assets read from disk.
	 *
	 * @since 2.27.0
	 *
	 * @param string $path Optional. Path appended inside assets/lazybee/. Default empty.
	 * @return string Absolute path, or an empty string while no copy is loaded.
	 */
	public static function assets_path( $path = '' ) {

		if ( ! defined( 'LAZYBEE_CORE_DIR' ) ) {
			return '';
		}

		return dirname( LAZYBEE_CORE_DIR, 2 ) . '/assets/lazybee/' . ltrim( (string) $path, '/' );
	}

	/**
	 * Returns the public URL of the loaded copy, for enqueueing its assets.
	 *
	 * The URL resolves against the plugin directory the loaded copy sits in,
	 * which is not necessarily the plugin asking.
	 *
	 * @since 2.17.0
	 *
	 * @param string $path Optional. Path appended to the library URL. Default empty.
	 * @return string URL, or an empty string while no copy is loaded.
	 */
	public static function url( $path = '' ) {

		if ( ! defined( 'LAZYBEE_CORE_URL' ) ) {
			return '';
		}

		return LAZYBEE_CORE_URL . ltrim( (string) $path, '/' );
	}

	/**
	 * Returns the URL of the Design System bundle belonging to the loaded copy.
	 *
	 * The bundle sits in the plugin directory, two levels above the library.
	 *
	 * @since 2.17.0
	 *
	 * @param string $path Optional. Path appended to assets/lazybee/. Default empty.
	 * @return string URL, or an empty string while no copy is loaded.
	 */
	public static function assets_url( $path = '' ) {

		if ( ! defined( 'LAZYBEE_CORE_DIR' ) ) {
			return '';
		}

		$plugin_dir = dirname( LAZYBEE_CORE_DIR, 2 );

		return plugin_dir_url( $plugin_dir . '/x.php' ) . 'assets/lazybee/' . ltrim( (string) $path, '/' );
	}

	/**
	 * Returns the version of the Design System bundle that is served.
	 *
	 * This is the bundle of the plugin carrying the loaded library copy, not
	 * of the plugin whose screen is displayed.
	 *
	 * @since 2.26.0
	 *
	 * @return string Version number, or an empty string when it cannot be read.
	 */
	public static function design_system() {

		$dir = self::dir();

		return '' === $dir ? '' : self::design_system_in( dirname( $dir, 2 ) );
	}

	/**
	 * Returns the Design System version a plugin directory bundles.
	 *
	 * The bundle ships no version file, so the number is read from the
	 * cache-busting query string of the first import in its entry stylesheet.
	 *
	 * @since 2.26.0
	 *
	 * @param string $plugin_dir Absolute path of the plugin directory.
	 * @return string Version number, or an empty string when it cannot be read.
	 */
	public static function design_system_in( $plugin_dir ) {

		$file = rtrim( (string) $plugin_dir, '/' ) . '/assets/lazybee/css/lazybee-wp-admin.css';

		if ( ! is_readable( $file ) ) {
			return '';
		}

		// The first import sits within the first two kilobytes of the file.
		$head = (string) file_get_contents( $file, false, null, 0, 2048 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		return preg_match( '/\?v=(\d+\.\d+\.\d+)/', $head, $m ) ? $m[1] : '';
	}

	/**
	 * Returns the library version a plugin directory bundles.
	 *
	 * Unlike candidates(), which is keyed by version, this answers per plugin
	 * and also for copies that lost resolution.
	 *
	 * @since 2.26.0
	 *
	 * @param string $plugin_dir Absolute path of the plugin directory.
	 * @return string Version number, or an empty string when it cannot be read.
	 */
	public static function bundled_in( $plugin_dir ) {

		$file = rtrim( (string) $plugin_dir, '/' ) . '/lib/lazybee-core/core.php';

		if ( ! is_readable( $file ) ) {
			return '';
		}

		$head = (string) file_get_contents( $file, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		return preg_match( '/\$lazybee_core_this_version\s*=\s*\'([^\']+)\'/', $head, $m ) ? $m[1] : '';
	}

	/**
	 * Returns every library copy registered in this request.
	 *
	 * Includes the copies that lost resolution, sorted by ascending version.
	 *
	 * @since 2.17.0
	 *
	 * @return array<string,string> Absolute directory paths keyed by version.
	 */
	public static function candidates() {

		$candidates = isset( $GLOBALS['lazybee_core_candidates'] )
			? (array) $GLOBALS['lazybee_core_candidates']
			: array();

		uksort( $candidates, 'version_compare' );

		return $candidates;
	}

	/**
	 * Tells whether more than one distinct library version is installed.
	 *
	 * This is a regular state between two plugin releases, not an error.
	 *
	 * @since 2.17.0
	 *
	 * @return bool True when at least two versions are registered.
	 */
	public static function has_mixed_versions() {
		return count( self::candidates() ) > 1;
	}
}
