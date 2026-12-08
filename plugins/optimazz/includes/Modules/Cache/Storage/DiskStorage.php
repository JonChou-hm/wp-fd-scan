<?php
/**
 * Disk storage engine — delegates to the self-contained Optimazz_Cache_Engine.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Cache\Storage;

defined( 'ABSPATH' ) || exit;

class DiskStorage implements StorageInterface {

	public function __construct() {
		// The engine is dependency-free and may not have been loaded yet
		// (it is normally pulled in by the drop-in before WP boots).
		if ( ! class_exists( '\Optimazz_Cache_Engine' ) ) {
			require_once OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php';
		}
	}

	public function id() {
		return 'disk';
	}

	public function purge_url( $url ) {
		\Optimazz_Cache_Engine::purge_url( $url );
	}

	/**
	 * Keep a URL's cached copies as stale (served until rebuilt). Not part of
	 * StorageInterface, so other storage backends keep working: callers
	 * check method_exists() and fall back to purge_url().
	 *
	 * @param string $url Full URL.
	 * @return void
	 */
	public function mark_stale( $url ) {
		\Optimazz_Cache_Engine::mark_stale( $url );
	}

	public function purge_all() {
		if ( is_multisite() ) {
			\Optimazz_Cache_Engine::purge_site_dir( self::site_dir() ); // This site only.
			return;
		}
		\Optimazz_Cache_Engine::purge_all();
	}

	/**
	 * Cache folder of the current network site.
	 *
	 * @return string
	 */
	private static function site_dir() {
		$site = get_site();
		return \Optimazz_Cache_Engine::site_dir( $site ? $site->domain : (string) wp_parse_url( home_url(), PHP_URL_HOST ), $site ? $site->path : '/' );
	}

	/**
	 * Walk the cache dir to count cached HTML files and total bytes.
	 *
	 * @return array{files:int,bytes:int}
	 */
	public function stats() {
		$root = \Optimazz_Cache_Engine::cache_root();
		$skip = array();
		if ( is_multisite() ) {
			// Count this site's folder only, not other sites nested inside it.
			$root = self::site_dir();
			$skip = array_values( array_diff( \Optimazz_Cache_Engine::site_roots(), array( $root ) ) );
		}
		if ( ! is_dir( $root ) ) {
			return array(
				'files' => 0,
				'pages' => 0,
				'bytes' => 0,
			);
		}

		$files = 0;
		$bytes = 0;
		// A page (one URL) is stored as several variants — desktop/mobile,
		// http/https, logged-in buckets. "Cached pages" counts the pages, so it
		// matches what the preloader reports; 'files' is kept for the raw
		// variant count.
		$dirs  = array();
		$it    = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ),
				static function ( $file ) use ( $skip ) {
					// Skip other network sites' folders (empty on a single site).
					return ! ( $file->isDir() && in_array( rtrim( $file->getPathname(), '/' ) . '/', $skip, true ) );
				}
			)
		);
		foreach ( $it as $file ) {
			// Count only real cached pages. Every cache folder also contains an
			// empty index.html placeholder (written for directory protection);
			// counting those inflated "Cached pages" and reported 0-byte pages.
			if ( $file->isFile()
				&& 'html' === strtolower( $file->getExtension() )
				&& 'index.html' !== strtolower( $file->getFilename() ) ) {
				++$files;
				$bytes += (int) $file->getSize();
				// File name: {scheme}-{device}-{user}[-{query}][-c{cookie}].html. One
				// page = its folder. At the site root the query part counts too,
				// because plain permalinks (?page_id=5) keep every page there;
				// elsewhere query variants (e.g. /shop/?orderby=price) are the same
				// page. Cookie variants (currency, language) never count as pages.
				$parts   = explode( '-', preg_replace( '/-c[0-9a-f]{12}$/', '', $file->getBasename( '.html' ) ), 4 );
				$at_root = false === strpos( trim( substr( $file->getPath(), strlen( $root ) ), '/' ), '/' );
				$dirs[ $file->getPath() . '|' . ( $at_root && isset( $parts[3] ) ? $parts[3] : '' ) ] = true;
			}
		}

		return array(
			'files' => $files,
			'pages' => count( $dirs ),
			'bytes' => $bytes,
		);
	}
}
