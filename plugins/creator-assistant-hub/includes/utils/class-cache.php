<?php
/**
 * Cache.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

use CreatorAssistantHub\Features\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstract base class providing a unified cache layer backed either by
 * the WordPress object cache (when an external store is active) or by
 * transients (default WordPress behaviour).
 *
 * Extend this class for each logical cache domain. The cache group is
 * derived automatically from the concrete subclass name, so entries for
 * different subclasses are always isolated from one another.
 */
abstract class Cache {

	/**
	 * Maximum allowed length for a WordPress transient name.
	 *
	 * WordPress stores transients as option rows with the prefixes
	 * `_transient_` (11 chars) and `_transient_timeout_` (19 chars) inside a
	 * VARCHAR(191) column. The more restrictive prefix leaves 172 characters
	 * for the transient name itself.
	 */
	private const TRANSIENT_MAX_LENGTH = 172;

	/**
	 * Return the cache group identifier for this subclass.
	 *
	 * Derived from the fully-qualified class name: backslashes are replaced
	 * with underscores and the result is lower-cased.
	 *
	 * @return string
	 */
	protected static function get_cache_group(): string {
		return str_replace( '\\', '_', strtolower( static::class ) );
	}

	/**
	 * Build a safe transient name from a group and a cache key.
	 *
	 * If the combined string would exceed the WordPress transient name limit
	 * the cache key portion is replaced with its MD5 hash so the name always
	 * fits within the database column.
	 *
	 * @param string $group     Cache group identifier.
	 * @param string $cache_key Original cache key.
	 *
	 * @return string
	 */
	private static function make_transient_name( string $group, string $cache_key ): string {
		$name = $group . '_' . $cache_key;

		if ( strlen( $name ) > self::TRANSIENT_MAX_LENGTH ) {
			$name = $group . '_' . md5( $cache_key );
		}

		return $name;
	}

	/**
	 * Retrieve a value from the cache.
	 *
	 * Returns `false` both when the cache is disabled and when the key is not
	 * found — consistent with the behaviour of `wp_cache_get()`.
	 *
	 * @param string $cache_key            Cache key.
	 * @param bool   $bypass_memory_cache  When `true`, the per-request
	 *                                     in-memory copy of the value is
	 *                                     discarded before reading.
	 *                                     With transients this forces a
	 *                                     database read; with an external
	 *                                     object cache the flag is forwarded
	 *                                     to `wp_cache_get()` directly.
	 *
	 * @return mixed Cached value, or `false` on miss / disabled cache.
	 */
	public static function get_cache( string $cache_key, bool $bypass_memory_cache = false ) {
		$expiration = Settings::get( Settings::CACHE_EXPIRATION_FIELD, 0 );

		if ( $expiration <= 0 ) {
			return false;
		}

		$group = static::get_cache_group();

		if ( wp_using_ext_object_cache() ) {
			return wp_cache_get( $cache_key, $group, $bypass_memory_cache );
		}

		$transient_name = self::make_transient_name( $group, $cache_key );

		if ( $bypass_memory_cache ) {
			wp_cache_delete( '_transient_timeout_' . $transient_name, 'options' );
			wp_cache_delete( '_transient_' . $transient_name, 'options' );
		}

		return get_transient( $transient_name );
	}

	/**
	 * Store a value in the cache.
	 *
	 * Returns `false` when the cache is disabled (expiration ≤ 0) or when the
	 * underlying store reports a failure. Callers should treat `false` as
	 * "value was not cached" rather than a fatal error.
	 *
	 * @param string   $cache_key  Cache key.
	 * @param mixed    $value      Value to cache. Must be serializable.
	 * @param int|null $expiration TTL in seconds. When `null` the value
	 *                             configured in the plugin settings is used.
	 *
	 * @return bool `true` on success, `false` on failure or disabled cache.
	 */
	public static function set_cache( string $cache_key, $value, ?int $expiration = null ): bool {
		$expiration = $expiration ?? Settings::get( Settings::CACHE_EXPIRATION_FIELD, 0 );

		if ( $expiration <= 0 ) {
			return false;
		}

		$group = static::get_cache_group();

		if ( wp_using_ext_object_cache() ) {
			return wp_cache_set( $cache_key, $value, $group, $expiration ); // phpcs:ignore WordPressVIPMinimum.Performance.LowExpiryCacheTime.CacheTimeUndetermined -- expiration is determined at runtime from plugin settings and is always ≥ 300 seconds (enforced upstream).
		}

		return set_transient( self::make_transient_name( $group, $cache_key ), $value, $expiration );
	}

	/**
	 * Delete a single cached value.
	 *
	 * Deletion is attempted regardless of whether the cache is currently
	 * enabled so that stale entries can always be removed.
	 *
	 * @param string $cache_key Cache key.
	 *
	 * @return bool `true` on success, `false` on failure.
	 */
	public static function delete_cache( string $cache_key ): bool {
		$group = static::get_cache_group();

		if ( wp_using_ext_object_cache() ) {
			return wp_cache_delete( $cache_key, $group );
		}

		return delete_transient( self::make_transient_name( $group, $cache_key ) );
	}

	/**
	 * Flush all cached entries belonging to this subclass's cache group.
	 *
	 * With an external object cache, delegates to `wp_cache_flush_group()`
	 * (available since WordPress 6.1). With transients, executes a direct
	 * database query to remove every option row whose name starts with the
	 * group prefix (both value and timeout rows).
	 *
	 * @return bool `true` on success, `false` on failure.
	 */
	public static function flush_group(): bool {
		$group = static::get_cache_group();

		if ( wp_using_ext_object_cache() ) {
			return wp_cache_flush_group( $group );
		}

		global $wpdb;

		$value_prefix   = $wpdb->esc_like( '_transient_' . $group . '_' ) . '%';
		$timeout_prefix = $wpdb->esc_like( '_transient_timeout_' . $group . '_' ) . '%';

		$deleted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$value_prefix,
				$timeout_prefix
			)
		);

		return false !== $deleted;
	}
}
