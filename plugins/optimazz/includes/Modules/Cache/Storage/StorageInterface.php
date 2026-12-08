<?php
/**
 * Cache storage contract.
 *
 * The drop-in serving fast-path is disk-optimized (see engine.php), but all
 * plugin-side cache operations go through this interface so additional engines
 * (Redis/object cache, Apache .htaccess rules, edge/CDN) can be added later
 * without touching the modules that call them.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Cache\Storage;

defined( 'ABSPATH' ) || exit;

interface StorageInterface {

	/**
	 * Engine identifier (e.g. "disk", "redis", "htaccess").
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Remove every cached variation of a single URL.
	 *
	 * @param string $url Full URL.
	 * @return void
	 */
	public function purge_url( $url );

	/**
	 * Remove the entire cache.
	 *
	 * @return void
	 */
	public function purge_all();

	/**
	 * Cache statistics for the admin UI.
	 *
	 * @return array{files:int,pages?:int,bytes:int} files = stored variants, pages = unique URLs.
	 */
	public function stats();
}
