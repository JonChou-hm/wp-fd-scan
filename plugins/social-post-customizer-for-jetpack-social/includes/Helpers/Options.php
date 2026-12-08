<?php
/**
 * Options Helper
 *
 * Handles plugin option management.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Options Helper.
 */
final class Options {
  
  /**
     * WordPress option name.
     */
  private const OPTION_NAME = 'jspc_options';
  
  /**
     * Cached options.
     *
     * @var array<string,mixed>|null
     */
  private static ?array $options = null;
  
  /**
     * Default options.
     *
     * @return array<string,mixed>
     */
  public static function defaults(): array {
    
    return array(
    
    'template' => "{title}\n{url}",
    
    'hashtags' => array(
    'use_tags'   => true,
    'use_terms'  => true,
    'max'        => 10,
    ),
    
    'preview' => array(
    'enabled' => true,
    ),
    
    'logger' => array(
    'enabled' => true,
    'max_logs' => 1000,
    ),
    
    'export' => array(
    'format' => 'json',
    ),
    
    );
  }
  
  /**
     * Get all options.
     *
     * @return array<string,mixed>
     */
  public static function all(): array {
    
    if ( null === self::$options ) {
      
      $saved = get_option(
      self::OPTION_NAME,
      array()
      );
      
      self::$options = wp_parse_args(
      is_array( $saved ) ? $saved : array(),
      self::defaults()
      );
    }
    
    return self::$options;
  }
  
  /**
     * Get an option.
     *
     * Supports dot notation.
     *
     * Example:
     * preview.enabled
     * hashtags.max
     *
     * @param string $key
     * @param mixed  $default
     *
     * @return mixed
     */
  public static function get(
  string $key,
  $mixed = null
  ) {
    
    $options = self::all();
    
    $keys = explode(
    '.',
    $key
    );
    
    $value = $options;
    
    foreach ( $keys as $segment ) {
      
      if (
      ! is_array( $value ) ||
      ! array_key_exists(
      $segment,
      $value
      )
      ) {
        return $mixed;
      }
      
      $value = $value[ $segment ];
    }
    
    return $value;
  }
  
  /**
     * Save options.
     *
     * @param array<string,mixed> $options
     *
     * @return bool
     */
  public static function save(
  array $options
  ): bool {
    
    self::$options = wp_parse_args(
    $options,
    self::defaults()
    );
    
    return update_option(
    self::OPTION_NAME,
    self::$options,
    false
    );
  }
  
  /**
     * Update one option.
     *
     * @param string $key
     * @param mixed  $value
     *
     * @return bool
     */
  public static function set(
  string $key,
  $value
  ): bool {
    
    $options = self::all();
    
    $keys = explode(
    '.',
    $key
    );
    
    $current = &$options;
    
    foreach ( $keys as $segment ) {
      
      if (
      ! isset( $current[ $segment ] ) ||
      ! is_array( $current[ $segment ] )
      ) {
        $current[ $segment ] = array();
      }
      
      $current = &$current[ $segment ];
    }
    
    $current = $value;
    
    return self::save(
    $options
    );
  }
  
  /**
     * Delete all plugin options.
     *
     * @return bool
     */
  public static function delete(): bool {
    
    self::$options = null;
    
    return delete_option(
    self::OPTION_NAME
    );
  }
  
  /**
     * Clear runtime cache.
     *
     * @return void
     */
  public static function flush(): void {
    
    self::$options = null;
  }
}