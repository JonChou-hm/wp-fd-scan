<?php
/**
 * Configuration Manager
 *
 * Provides runtime configuration management.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Configuration manager.
 */
final class Config {
  
  /**
     * Configuration values.
     *
     * @var array<string,mixed>
     */
  private array $items = array();
  
  /**
     * Constructor.
     *
     * @param array<string,mixed> $items Initial configuration.
     */
  public function __construct( array $items = array() ) {
    
    $this->items = $items;
  }
  
  /**
     * Set configuration value.
     *
     * Supports dot notation.
     *
     * @param string $key   Configuration key.
     * @param mixed  $value Configuration value.
     *
     * @return self
     */
  public function set( string $key, mixed $value ): self {
    
    $keys = explode( '.', $key );
    
    $config = &$this->items;
    
    foreach ( $keys as $index => $segment ) {
      
      if ( $index === count( $keys ) - 1 ) {
        $config[ $segment ] = $value;
        break;
      }
      
      if ( ! isset( $config[ $segment ] ) || ! is_array( $config[ $segment ] ) ) {
        $config[ $segment ] = array();
      }
      
      $config = &$config[ $segment ];
    }
    
    return $this;
  }
  
  /**
     * Get configuration value.
     *
     * Supports dot notation.
     *
     * @param string $key     Configuration key.
     * @param mixed  $default Default value.
     *
     * @return mixed
     */
  public function get( string $key, mixed $default = null ): mixed {
    
    $value = $this->items;
    
    foreach ( explode( '.', $key ) as $segment ) {
      
      if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
        return $default;
      }
      
      $value = $value[ $segment ];
    }
    
    return $value;
  }
  
  /**
     * Determine whether a configuration value exists.
     *
     * @param string $key Configuration key.
     *
     * @return bool
     */
  public function has( string $key ): bool {
    
    return null !== $this->get( $key );
  }
  
  /**
     * Merge configuration.
     *
     * @param array<string,mixed> $items Configuration items.
     *
     * @return self
     */
  public function merge( array $items ): self {
    
    $this->items = array_replace_recursive(
    $this->items,
    $items
    );
    
    return $this;
  }
  
  /**
     * Return all configuration values.
     *
     * @return array<string,mixed>
     */
  public function all(): array {
    
    return $this->items;
  }
  
  /**
     * Remove one configuration value.
     *
     * @param string $key Configuration key.
     *
     * @return bool
     */
  public function forget( string $key ): bool {
    
    $keys = explode( '.', $key );
    
    $config = &$this->items;
    
    while ( count( $keys ) > 1 ) {
      
      $segment = array_shift( $keys );
      
      if ( ! isset( $config[ $segment ] ) || ! is_array( $config[ $segment ] ) ) {
        return false;
      }
      
      $config = &$config[ $segment ];
    }
    
    unset( $config[ array_shift( $keys ) ] );
    
    return true;
  }
  
  /**
     * Flush all configuration.
     *
     * @return void
     */
  public function flush(): void {
    
    $this->items = array();
  }
}