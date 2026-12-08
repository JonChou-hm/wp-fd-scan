<?php
/**
 * Option Repository
 *
 * Centralized access to JSPC plugin options.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Repositories;

defined( 'ABSPATH' ) || exit;

/**
 * Option Repository.
 */
final class OptionRepository {
  
  /**
     * WordPress option name.
     *
     * @var string
     */
  private const OPTION_NAME = 'jspc_options';
  
  /**
     * Return a single option.
     *
     * @param string $key     Option key.
     * @param mixed  $default Default value.
     *
     * @return mixed
     */
  public function get( string $key, mixed $default = null ): mixed {
    
    $options = $this->all();
    
    return $options[ $key ] ?? $default;
  }
  
  /**
     * Save one option.
     *
     * @param string $key   Option key.
     * @param mixed  $value Option value.
     *
     * @return bool
     */
  public function set( string $key, mixed $value ): bool {
    
    $options         = $this->all();
    $options[ $key ] = $value;
    
    return update_option(
    self::OPTION_NAME,
    $options,
    false
    );
  }
  
  /**
     * Determine whether an option exists.
     *
     * @param string $key Option key.
     *
     * @return bool
     */
  public function has( string $key ): bool {
    
    $options = $this->all();
    
    return array_key_exists(
    $key,
    $options
    );
  }
  
  /**
     * Delete one option.
     *
     * @param string $key Option key.
     *
     * @return bool
     */
  public function delete( string $key ): bool {
    
    $options = $this->all();
    
    if ( ! isset( $options[ $key ] ) ) {
      return false;
    }
    
    unset( $options[ $key ] );
    
    return update_option(
    self::OPTION_NAME,
    $options,
    false
    );
  }
  
  /**
     * Return all options.
     *
     * @return array<string,mixed>
     */
  public function all(): array {
    
    $options = get_option(
    self::OPTION_NAME,
    array()
    );
    
    if ( ! is_array( $options ) ) {
      $options = array();
    }
    
    /*
     * Backward compatibility
     * v2.x → v3.x option names
     */
    if (
    ! array_key_exists( 'show_url', $options )
    && array_key_exists( 'show_short_url', $options )
    ) {
      $options['show_url'] = (bool) $options['show_short_url'];
    }
    
    if (
    ! array_key_exists( 'use_categories', $options )
    && array_key_exists( 'use_category_tags', $options )
    ) {
      $options['use_categories'] = (bool) $options['use_category_tags'];
    }
    
    return $this->mergeDefaults(
    $options
    );
  }
  
  /**
     * Return default options.
     *
     * @return array<string,mixed>
     */
  public function defaults(): array {
    
    return array(
    'template'           => "{title}\n\n{excerpt}\n\n{url}\n\n{hashtags}",
    'use_categories'  => true,
    'use_post_tags'      => true,
    'enable_logging'     => true,
    'show_url'     => false,
    'show_excerpt' => true,
    'excerpt_length' => 160,
    'excerpt_suffix' => '',
    'facebook_prefix' => '',
    
    'max_hashtags'     => 10,
    // Per-network limits are used for preview recommendations only.
    'network_hashtag_limits' => array(
      'facebook'  => 2,
      'instagram' => 5,
      'linkedin'  => 3,
      'threads'   => 1,
      'mastodon'  => 4,
      'nextdoor'  => 2,
      'tumblr'    => 10,
      'bluesky'   => 2,
    ),
    'title_max_length' => 120,
    'trim_title'       => true,
    
    // Preview
    'preview.network' => 'facebook',
    );
  }
  
  /**
     * Merge saved options with defaults.
     *
     * @param array<string,mixed> $options Saved options.
     *
     * @return array<string,mixed>
     */
  public function mergeDefaults(
  array $options
  ): array {
    
    return wp_parse_args(
    $options,
    $this->defaults()
    );
  }


  /**
     * Reset all options to defaults.
     *
     * @return bool
     */
  public function reset(): bool {
    
    return update_option(
    self::OPTION_NAME,
    $this->defaults(),
    false
    );
  }
}