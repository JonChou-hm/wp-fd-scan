<?php
/**
 * Nonce Middleware
 *
 * Verifies WordPress REST API nonces.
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
 * Nonce middleware.
 */
final class NonceMiddleware extends AbstractMiddleware {
  
  /**
     * Nonce action.
     *
     * @var string
     */
  private string $action;
  
  /**
     * Constructor.
     *
     * @param string $action Nonce action.
     */
  public function __construct(
  string $action = 'wp_rest'
  ) {
    $this->action = $action;
  }
  
  /**
     * Verify nonce.
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return bool|WP_Error
     */
  public function handle(
  WP_REST_Request $request
  ): bool|WP_Error {
    
    $nonce = $request->get_header( 'X-WP-Nonce' );
    
    if ( empty( $nonce ) ) {
      $nonce = (string) $request->get_param( '_wpnonce' );
    }
    
    if ( '' === $nonce ) {
      
      return new WP_Error(
      'jspc_rest_nonce_missing',
      __(
      'Security nonce is missing.',
      'social-post-customizer-for-jetpack-social'
      ),
      array(
      'status' => 403,
      )
      );
    }
    
    if ( ! wp_verify_nonce( $nonce, $this->action ) ) {
      
      return new WP_Error(
      'jspc_rest_nonce_invalid',
      __(
      'Invalid security nonce.',
      'social-post-customizer-for-jetpack-social'
      ),
      array(
      'status' => 403,
      )
      );
    }
    
    /**
         * Allow third-party validation.
         *
         * Returning:
         *  - true
         *  - WP_Error
         */
    return apply_filters(
    'jspc_rest_nonce_validation',
    true,
    $request,
    $this->action
    );
  }
  
  /**
     * Get nonce action.
     *
     * @return string
     */
  public function getAction(): string {
    
    return $this->action;
  }
  
  /**
     * Set nonce action.
     *
     * @param string $action Nonce action.
     *
     * @return self
     */
  public function setAction(
  string $action
  ): self {
    
    $this->action = $action;
    
    return $this;
  }
}