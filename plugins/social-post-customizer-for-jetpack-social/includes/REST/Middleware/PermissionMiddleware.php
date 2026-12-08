<?php
/**
 * Permission Middleware
 *
 * Handles capability checks for REST API endpoints.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\REST\Middleware;

use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Permission middleware.
 */
final class PermissionMiddleware extends AbstractMiddleware {
  
  /**
     * Required capability.
     *
     * @var string
     */
  private string $capability;
  
  /**
     * Constructor.
     *
     * @param string $capability Required capability.
     */
  public function __construct(
  string $capability = 'manage_options'
  ) {
    $this->capability = $capability;
  }
  
  /**
     * Handle permission check.
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return bool|WP_Error
     */
  public function handle(
  WP_REST_Request $request
  ): bool|WP_Error {
    
    if ( ! is_user_logged_in() ) {
      
      return new WP_Error(
      'jspc_rest_not_logged_in',
      __( 'Authentication required.', 'social-post-customizer-for-jetpack-social' ),
      array(
      'status' => 401,
      )
      );
    }
    
    if ( ! current_user_can( $this->capability ) ) {
      
      return new WP_Error(
      'jspc_rest_forbidden',
      __(
      'You do not have permission to access this resource.',
      'social-post-customizer-for-jetpack-social'
      ),
      array(
      'status' => 403,
      )
      );
    }
    
    /**
         * Allow third parties to override permission checks.
         *
         * Returning:
         *  - true     Continue.
         *  - WP_Error Deny request.
         */
    return apply_filters(
    'jspc_rest_permission',
    true,
    $request,
    $this->capability
    );
  }
  
  /**
     * Get current capability.
     *
     * @return string
     */
  public function getCapability(): string {
    
    return $this->capability;
  }
  
  /**
     * Change required capability.
     *
     * @param string $capability Capability name.
     *
     * @return self
     */
  public function setCapability(
  string $capability
  ): self {
    
    $this->capability = $capability;
    
    return $this;
  }
}