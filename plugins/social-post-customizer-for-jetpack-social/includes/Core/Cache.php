<?php
/**
 * Cache
 *
 * Provides a unified cache layer for JSPC.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Cache manager.
 */
final class Cache {
  
  /**
     * Cache group.
     */
  private const GROUP = 'jspc';
  
  /**
     * Runtime cache.
     *
     * @var array<string,mixed>
     */
  private array $runtime = array();
  
  /**
     * Get a cached value.
     *
     * @param string $key Cache key.
     * @param mixed  $default Default value.
     *
     * @return mixed
     */
  public function get(
  string $key,
  mixed $default = null
  ): mixed {
    
    if ( array_key_exists( $key, $this->runtime ) ) {
      return $this->runtime[ $key ];
    }
    
    $value = wp_cache_get(
    $key,
    self::GROUP
    );
    
    if ( false === $value ) {
      return $default;
    }
    
    $this->runtime[ $key ] = $value;
    
    return $value;
  }
  
  /**
     * Store a value.
     *
     * @param string $key Cache key.
     * @param mixed  $value Value.
     * @param int    $expiration Expiration in seconds.
     *
     * @return bool
     */
  public function set(
  string $key,
  mixed $value,
  int $expiration = HOUR_IN_SECONDS
  ): bool {
    
    $this->runtime[ $key ] = $value;
    
    return wp_cache_set(
    $key,
    $value,
    self::GROUP,
    $expiration
    );
  }
  
  /**
     * Determine whether a key exists.
     *
     * @param string $key Cache key.
     *
     * @return bool
     */
  public function has(
  string $key
  ): bool {
    
    if ( array_key_exists( $key, $this->runtime ) ) {
      return true;
    }
    
    return false !== wp_cache_get(
    $key,
    self::GROUP
    );
  }
  
  /**
     * Delete one cache entry.
     *
     * @param string $key Cache key.
     *
     * @return bool
     */
  public function delete(
  string $key
  ): bool {
    
    unset( $this->runtime[ $key ] );
    
    return wp_cache_delete(
    $key,
    self::GROUP
    );
  }
  
  /**
     * Remember a value.
     *
     * If the key does not exist, the callback is executed,
     * its result cached, and then returned.
     *
     * @param string   $key Cache key.
     * @param callable $callback Callback.
     * @param int      $expiration Cache lifetime.
     *
     * @return mixed
     */
  public function remember(
  string $key,
  callable $callback,
  int $expiration = HOUR_IN_SECONDS
  ): mixed {
    
    $value = $this->get( $key );
    
    if ( null !== $value ) {
      return $value;
    }
    
    $value = $callback();
    
    $this->set(
    $key,
    $value,
    $expiration
    );
    
    return $value;
  }
  
  /**
     * Flush plugin cache.
     *
     * @return void
     */
  public function flush(): void {
    
    $this->runtime = array();
    
    if ( function_exists( 'wp_cache_flush_group' ) ) {
      wp_cache_flush_group( self::GROUP );
    }
  }
  
  /**
     * Get runtime cache.
     *
     * @return array<string,mixed>
     */
  public function all(): array {
    
    return $this->runtime;
  }
  
  /**
     * Count runtime entries.
     *
     * @return int
     */
  public function count(): int {
    
    return count( $this->runtime );
  }
}