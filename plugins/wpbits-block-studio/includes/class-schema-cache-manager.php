<?php
/**
 * Schema Cache Manager Class
 *
 * Manages block schema caching with O(1) lookup performance.
 * Loads all schemas once and builds an index for fast retrieval.
 *
 * @package WPBitsBlockStudio
 */

namespace WPBitsBlockStudio;

use WPBitsBlockStudio\Traits\Singleton;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schema_Cache_Manager class
 *
 * Provides optimized schema lookups with request-level caching.
 */
class Schema_Cache_Manager {

	use Singleton;

	/**
	 * Request cache instance
	 *
	 * @var Request_Cache
	 */
	private $cache;

	/**
	 * Schema index (block name => schema mapping)
	 *
	 * @var array|null
	 */
	private $schema_index = null;

	/**
	 * Cache statistics
	 *
	 * @var array
	 */
	private $stats = array(
		'hits'   => 0,
		'misses' => 0,
		'loads'  => 0,
	);

	/**
	 * Initialize the schema cache manager
	 *
	 * Sets up hooks for cache invalidation.
	 */
	public function init() {
		$this->cache = Request_Cache::instance();

		// Invalidate cache when schemas are updated.
		add_action( 'wpbs_schema_updated', array( $this, 'invalidate_cache' ) );
	}

	/**
	 * Get schema by block name with O(1) lookup
	 *
	 * @param string $block_name Block name in format 'namespace/slug'.
	 * @return array|null Block schema or null if not found.
	 */
	public function get_schema( $block_name ) {
		// Check Request_Cache first.
		$cached_schema = $this->cache->get_schema( $block_name );
		if ( null !== $cached_schema ) {
			++$this->stats['hits'];
			$this->log_cache_hit( $block_name );
			return $cached_schema;
		}

		// Load schema index if not already loaded.
		if ( null === $this->schema_index ) {
			$this->load_all_schemas();
		}

		// O(1) lookup in schema index.
		if ( isset( $this->schema_index[ $block_name ] ) ) {
			$schema = $this->schema_index[ $block_name ];

			// Cache in Request_Cache for subsequent lookups.
			$this->cache->set_schema( $block_name, $schema );

			++$this->stats['hits'];
			$this->log_cache_hit( $block_name );

			return $schema;
		}

		// Schema not found.
		++$this->stats['misses'];
		$this->log_cache_miss( $block_name );

		// Don't cache null results in Request_Cache (it requires array type).
		// The schema_index already tracks that this block doesn't exist.

		return null;
	}

	/**
	 * Load all schemas and build index
	 *
	 * Loads all block schemas once and creates a hash map indexed by block name
	 * for O(1) lookup performance.
	 */
	public function load_all_schemas() {
		++$this->stats['loads'];

		$block_manager = Block_Manager::instance();
		$all_schemas   = $block_manager->get_all_block_schemas();

		$this->schema_index = array();

		foreach ( $all_schemas as $schema ) {
			// Skip schemas without required block data.
			if ( ! isset( $schema['block']['namespace'] ) || ! isset( $schema['block']['slug'] ) ) {
				continue;
			}

			// Build block name.
			$block_name = $schema['block']['namespace'] . '/' . $schema['block']['slug'];

			// Index schema by block name.
			$this->schema_index[ $block_name ] = $schema;
		}

		Debug_Logger::log(
			sprintf(
				'[Schema_Cache_Manager] Loaded and indexed %d schemas',
				count( $this->schema_index )
			)
		);
	}

	/**
	 * Invalidate cache
	 *
	 * Clears the schema index and Request_Cache. Called when schemas are updated.
	 */
	public function invalidate_cache() {
		$this->schema_index = null;
		$this->cache->clear();

		Debug_Logger::log( '[Schema_Cache_Manager] Cache invalidated' );
	}

	/**
	 * Get cache statistics
	 *
	 * @return array Cache statistics including hits, misses, and loads.
	 */
	public function get_stats() {
		return array_merge(
			$this->stats,
			array(
				'indexed_schemas' => null !== $this->schema_index ? count( $this->schema_index ) : 0,
			)
		);
	}

	/**
	 * Log cache hit
	 *
	 * @param string $block_name Block name that was found in cache.
	 */
	private function log_cache_hit( $block_name ) {
		Debug_Logger::log(
			sprintf(
				'[Schema_Cache_Manager] Cache HIT for block: %s',
				$block_name
			)
		);
	}

	/**
	 * Log cache miss
	 *
	 * @param string $block_name Block name that was not found in cache.
	 */
	private function log_cache_miss( $block_name ) {
		Debug_Logger::log(
			sprintf(
				'[Schema_Cache_Manager] Cache MISS for block: %s',
				$block_name
			)
		);
	}
}
