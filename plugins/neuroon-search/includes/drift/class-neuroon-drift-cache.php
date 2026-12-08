<?php
/**
 * Drift Cache
 *
 * Caches drift detection results using WordPress Transients API.
 * Implements Cache-Aside Pattern for efficient drift detection.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

/**
 * Cache for drift detection results.
 *
 * Uses WordPress Transients API with automatic expiration.
 * Cache keys are based on product external ID for easy invalidation.
 */
class Neuroon_Drift_Cache {

	/**
	 * Cache key prefix to avoid collisions.
	 *
	 * @var string
	 */
	const CACHE_PREFIX = 'neuroon_drift_';

	/**
	 * Default cache TTL in seconds (15 minutes).
	 *
	 * @var int
	 */
	const DEFAULT_TTL = 900;

	/**
	 * Cache TTL in seconds.
	 *
	 * @var int
	 */
	private $ttl;

	/**
	 * Constructor.
	 *
	 * @param int $ttl Cache TTL in seconds (default: 900 = 15 minutes)
	 */
	public function __construct($ttl = self::DEFAULT_TTL) {
		$this->ttl = $ttl;
	}

	/**
	 * Get cached drift result for a product.
	 *
	 * @param string $external_id Product external ID
	 * @return array|null Drift result or null if not cached
	 */
	public function get($external_id) {
		$cache_key = $this->get_cache_key($external_id);
		$cached    = get_transient($cache_key);

		if (false === $cached) {
			return null;
		}

		return $cached;
	}

	/**
	 * Store drift result in cache.
	 *
	 * @param string $external_id Product external ID
	 * @param array  $drift_result Drift detection result
	 * @return bool True if cached successfully
	 */
	public function set($external_id, $drift_result) {
		$cache_key = $this->get_cache_key($external_id);
		return set_transient($cache_key, $drift_result, $this->ttl);
	}

	/**
	 * Invalidate cache for a product.
	 *
	 * Called when product is updated/synced to ensure fresh drift detection.
	 *
	 * @param string $external_id Product external ID
	 * @return bool True if deleted successfully
	 */
	public function invalidate($external_id) {
		$cache_key = $this->get_cache_key($external_id);
		return delete_transient($cache_key);
	}

	/**
	 * Invalidate cache for multiple products (bulk operation).
	 *
	 * @param array $external_ids Array of product external IDs
	 * @return int Number of cache entries invalidated
	 */
	public function invalidate_batch($external_ids) {
		$invalidated = 0;

		foreach ($external_ids as $external_id) {
			if ($this->invalidate($external_id)) {
				$invalidated++;
			}
		}

		return $invalidated;
	}

	/**
	 * Clear all drift detection cache.
	 *
	 * WARNING: This is a nuclear option. Use sparingly (e.g., after plugin settings change).
	 *
	 * @return int Number of cache entries cleared
	 */
	public function clear_all() {
		global $wpdb;

		$prefix = '_transient_' . self::CACHE_PREFIX;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like($prefix) . '%',
				$wpdb->esc_like('_transient_timeout_' . self::CACHE_PREFIX) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return $result ? $result : 0;
	}

	/**
	 * Get cache key for a product.
	 *
	 * @param string $external_id Product external ID
	 * @return string Cache key
	 */
	private function get_cache_key($external_id) {
		return self::CACHE_PREFIX . md5($external_id);
	}

	/**
	 * Get cache statistics (for admin dashboard).
	 *
	 * @return array Cache stats (total_entries, estimated_size)
	 */
	public function get_stats() {
		global $wpdb;

		$prefix = '_transient_' . self::CACHE_PREFIX;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$count  = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like($prefix) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return array(
			'total_entries'   => (int) $count,
			'ttl_seconds'     => $this->ttl,
			'ttl_human'       => human_time_diff(0, $this->ttl),
			'estimated_size'  => size_format($count * 1024), // Rough estimate: 1KB per entry
		);
	}
}
