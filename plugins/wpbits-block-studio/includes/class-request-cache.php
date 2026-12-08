<?php
/**
 * Request Cache Class
 *
 * Provides request-scoped caching for schemas and post data to optimize
 * Twig rendering performance. Cache is automatically cleared at end of request.
 *
 * @package WPBitsBlockStudio
 */

namespace WPBitsBlockStudio;

use WPBitsBlockStudio\Traits\Singleton;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Request_Cache class
 *
 * Manages request-level caching for block schemas and post data.
 */
class Request_Cache {

	use Singleton;

	/**
	 * Schema cache storage
	 *
	 * @var array
	 */
	private $schema_cache = array();

	/**
	 * Post cache storage
	 *
	 * @var array
	 */
	private $post_cache = array();

	/**
	 * Post meta cache storage
	 *
	 * @var array
	 */
	private $post_meta_cache = array();

	/**
	 * Post terms cache storage
	 *
	 * @var array
	 */
	private $post_terms_cache = array();

	/**
	 * Cache statistics
	 *
	 * @var array
	 */
	private $stats = array(
		'schema_hits'   => 0,
		'schema_misses' => 0,
		'post_hits'     => 0,
		'post_misses'   => 0,
	);

	/**
	 * Initialize the cache
	 *
	 * Sets up shutdown hook to clear cache and log statistics.
	 */
	public function init() {
		// Clear cache at end of request.
		add_action( 'shutdown', array( $this, 'on_shutdown' ), 999 );
	}

	/**
	 * Get schema from cache
	 *
	 * @param string $block_name Block name to retrieve schema for.
	 * @return array|null Schema array or null if not found.
	 */
	public function get_schema( $block_name ) {
		if ( $this->has_schema( $block_name ) ) {
			++$this->stats['schema_hits'];
			return $this->schema_cache[ $block_name ];
		}

		++$this->stats['schema_misses'];
		return null;
	}

	/**
	 * Set schema in cache
	 *
	 * @param string $block_name Block name to cache schema for.
	 * @param array  $schema     Schema data to cache.
	 */
	public function set_schema( $block_name, array $schema ) {
		$this->schema_cache[ $block_name ] = $schema;
	}

	/**
	 * Check if schema exists in cache
	 *
	 * @param string $block_name Block name to check.
	 * @return bool True if schema is cached, false otherwise.
	 */
	public function has_schema( $block_name ) {
		return isset( $this->schema_cache[ $block_name ] );
	}

	/**
	 * Get post from cache
	 *
	 * @param int $post_id Post ID to retrieve.
	 * @return \WP_Post|null Post object or null if not found.
	 */
	public function get_post( $post_id ) {
		if ( $this->has_post( $post_id ) ) {
			++$this->stats['post_hits'];
			return $this->post_cache[ $post_id ];
		}

		++$this->stats['post_misses'];
		return null;
	}

	/**
	 * Set post in cache
	 *
	 * @param int      $post_id Post ID to cache.
	 * @param \WP_Post $post    Post object to cache.
	 */
	public function set_post( $post_id, $post ) {
		$this->post_cache[ $post_id ] = $post;
	}

	/**
	 * Check if post exists in cache
	 *
	 * @param int $post_id Post ID to check.
	 * @return bool True if post is cached, false otherwise.
	 */
	public function has_post( $post_id ) {
		return isset( $this->post_cache[ $post_id ] );
	}

	/**
	 * Get post meta from cache
	 *
	 * @param int $post_id Post ID to retrieve meta for.
	 * @return array|null Post meta array or null if not found.
	 */
	public function get_post_meta( $post_id ) {
		if ( isset( $this->post_meta_cache[ $post_id ] ) ) {
			return $this->post_meta_cache[ $post_id ];
		}

		return null;
	}

	/**
	 * Set post meta in cache
	 *
	 * @param int   $post_id Post ID to cache meta for.
	 * @param array $meta    Post meta data to cache.
	 */
	public function set_post_meta( $post_id, array $meta ) {
		$this->post_meta_cache[ $post_id ] = $meta;
	}

	/**
	 * Get post terms from cache
	 *
	 * @param int    $post_id  Post ID to retrieve terms for.
	 * @param string $taxonomy Taxonomy name.
	 * @return array|null Terms array or null if not found.
	 */
	public function get_post_terms( $post_id, $taxonomy ) {
		$cache_key = $post_id . '_' . $taxonomy;

		if ( isset( $this->post_terms_cache[ $cache_key ] ) ) {
			return $this->post_terms_cache[ $cache_key ];
		}

		return null;
	}

	/**
	 * Set post terms in cache
	 *
	 * @param int    $post_id  Post ID to cache terms for.
	 * @param string $taxonomy Taxonomy name.
	 * @param array  $terms    Terms data to cache.
	 */
	public function set_post_terms( $post_id, $taxonomy, array $terms ) {
		$cache_key                            = $post_id . '_' . $taxonomy;
		$this->post_terms_cache[ $cache_key ] = $terms;
	}

	/**
	 * Clear all caches
	 */
	public function clear() {
		$this->schema_cache     = array();
		$this->post_cache       = array();
		$this->post_meta_cache  = array();
		$this->post_terms_cache = array();
		$this->stats            = array(
			'schema_hits'   => 0,
			'schema_misses' => 0,
			'post_hits'     => 0,
			'post_misses'   => 0,
		);
	}

	/**
	 * Get cache statistics
	 *
	 * @return array Cache statistics including hits, misses, and memory usage.
	 */
	public function get_stats() {
		$stats = $this->stats;

		// Calculate memory usage.
		$stats['total_memory'] = strlen( serialize( $this->schema_cache ) )
			+ strlen( serialize( $this->post_cache ) )
			+ strlen( serialize( $this->post_meta_cache ) )
			+ strlen( serialize( $this->post_terms_cache ) );

		// Calculate cache sizes.
		$stats['schema_count']     = count( $this->schema_cache );
		$stats['post_count']       = count( $this->post_cache );
		$stats['post_meta_count']  = count( $this->post_meta_cache );
		$stats['post_terms_count'] = count( $this->post_terms_cache );

		return $stats;
	}

	/**
	 * Shutdown handler
	 *
	 * Logs cache statistics if WP_DEBUG is enabled and clears cache.
	 */
	public function on_shutdown() {
		$stats = $this->get_stats();

		// Only log if there was cache activity.
		if ( $stats['schema_hits'] > 0 || $stats['post_hits'] > 0 ) {
			Debug_Logger::log(
				sprintf(
					'[Request_Cache] Stats - Schema: %d hits, %d misses (%d cached) | Post: %d hits, %d misses (%d cached) | Memory: %.2f KB',
					$stats['schema_hits'],
					$stats['schema_misses'],
					$stats['schema_count'],
					$stats['post_hits'],
					$stats['post_misses'],
					$stats['post_count'],
					$stats['total_memory'] / 1024
				)
			);
		}

		// Clear cache.
		$this->clear();
	}
}
