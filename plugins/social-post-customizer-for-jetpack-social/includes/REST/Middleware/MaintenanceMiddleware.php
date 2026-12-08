<?php
/**
 * Maintenance Middleware
 *
 * Blocks REST API requests when maintenance mode is enabled.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\REST\Middleware;

use JetpackSocialPostCustomizer\Core\Config;
use JetpackSocialPostCustomizer\Core\Plugin;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Maintenance middleware.
 */
final class MaintenanceMiddleware extends AbstractMiddleware {
  
  /**
     * Configuration manager.
     *
     * @var Config|null
     */
  private ?Config $config = null;
  
  /**
     * Constructor.
     */
  public function __construct() {
    
    try {
      
      $this->config = Plugin::container()->get(
      Config::class
      );
      
    } catch ( \Throwable $e ) {
      
      $this->config = null;
    }
  }
  
  /**
     * Handle maintenance check.
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return bool|WP_Error
     */
  public function handle(
  WP_REST_Request $request
  ): bool|WP_Error {
    
    /*
         * Administrators are never blocked.
         */
    if ( current_user_can( 'manage_options' ) ) {
      return true;
    }
    
    /*
         * WordPress core maintenance.
         */
    if ( wp_is_maintenance_mode() ) {
      
      return new WP_Error(
      'jspc_maintenance',
      __(
      'The site is currently in maintenance mode.',
      'social-post-customizer-for-jetpack-social'
      ),
      array(
      'status' => 503,
      )
      );
    }
    
    /*
         * Plugin maintenance mode.
         */
    if (
    null !== $this->config &&
    (bool) $this->config->get(
    'maintenance.enabled',
    false
    )
    ) {
      
      return new WP_Error(
      'jspc_plugin_maintenance',
      __(
      'Post Customizer for Jetpack Social is temporarily unavailable.',
      'social-post-customizer-for-jetpack-social'
      ),
      array(
      'status' => 503,
      )
      );
    }
    
    /**
         * Allow extensions to override maintenance state.
         *
         * Returning:
         *  - true
         *  - WP_Error
         */
    return apply_filters(
    'jspc_rest_maintenance_check',
    true,
    $request
    );
  }
  
  /**
     * Enable plugin maintenance mode.
     *
     * @return void
     */
  public function enable(): void {
    
    if ( null !== $this->config ) {
      
      $this->config->set(
      'maintenance.enabled',
      true
      );
    }
  }
  
  /**
     * Disable plugin maintenance mode.
     *
     * @return void
     */
  public function disable(): void {
    
    if ( null !== $this->config ) {
      
      $this->config->set(
      'maintenance.enabled',
      false
      );
    }
  }
  
  /**
     * Determine whether maintenance mode is enabled.
     *
     * @return bool
     */
  public function enabled(): bool {
    
    if ( null === $this->config ) {
      return false;
    }
    
    return (bool) $this->config->get(
    'maintenance.enabled',
    false
    );
  }
}