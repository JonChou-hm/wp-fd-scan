<?php
/**
 * Activator
 *
 * Plugin activation handler.
 *
 * @package JetpackSocialPostCustomizer
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin Activator.
 */
final class Activator {

  /**
     * Activate plugin.
     *
     * @return void
     */
  public static function activate(): void {
    
        Migration::migrate();
    
self::set_default_options();
    
    self::set_versions();

    ( new Scheduler(
      new \JetpackSocialPostCustomizer\Repositories\LogRepository(),
      new Cache()
    ) )->activate();

    
    self::flush_rewrite_rules();
    
    /**
         * Fires after plugin activation.
         *
         * Developers may hook into this action to
         * initialize their own data.
         */
    do_action( 'jspc_activated' );
  }
  
  /**
     * Create default options.
     *
     * @return void
     */
  private static function set_default_options(): void {
    
    $defaults = array(
      'template'         => "{title}\n\n{excerpt}\n\n{url}\n\n{hashtags}",
      'use_categories'   => true,
      'use_post_tags'    => true,
      'enable_logging'   => true,
      'show_url'         => false,
      'show_excerpt'     => true,
      'facebook_prefix'  => '',
      'max_hashtags'     => 10,
      'title_max_length' => 120,
      'trim_title'       => true,
      'preview.network'  => 'facebook',
    );
    
    $current = get_option( 'jspc_options', array() );

    if ( ! is_array( $current ) ) {
      $current = array();
    }

    update_option(
      'jspc_options',
      wp_parse_args( $current, $defaults )
    );
  }
  
  /**
     * Store plugin version.
     *
     * @return void
     */
  private static function set_versions(): void {
    
    update_option(
    'jspc_version',
    JSPC_VERSION
    );
    
    update_option(
    'jspc_db_version',
    JSPC_DB_VERSION
    );
  }
  
  /**
     * Flush rewrite rules.
     *
     * @return void
     */
  private static function flush_rewrite_rules(): void {
    
    flush_rewrite_rules();
  }
}