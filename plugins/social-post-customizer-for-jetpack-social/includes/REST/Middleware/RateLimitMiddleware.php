<?php
/**
 * Rate Limit Middleware
 *
 * Limits REST API requests.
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
 * Rate limit middleware.
 */
final class RateLimitMiddleware extends AbstractMiddleware {
  
  /**
     * Cache group.
     */
  private const CACHE_GROUP = 'jspc_rate_limit';
  
  /**
     * Maximum requests.
     *
     * @var int
     */
  private int $limit;
  
  /**
     * Window (seconds).
     *
     * @var int
     */
  private int $window;
  
  /**
     * Constructor.
     *
     * @param int $limit  Maximum requests.
     * @param int $window Time window (seconds).
     */
  public function __construct(
  int $limit = 60,
  int $window = MINUTE_IN_SECONDS
  ) {
    $this->limit  = $limit;
    $this->window = $window;
  }
  
  /**
     * Handle request.
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return bool|WP_Error
     */
  public function handle(
  WP_REST_Request $request
  ): bool|WP_Error {
    
    $key = $this->buildKey( $request );
    
    $entry = wp_cache_get(
    $key,
    self::CACHE_GROUP
    );
    
    if ( false === $entry || ! is_array( $entry ) ) {
      
      wp_cache_set(
      $key,
      array(
      'count'      => 1,
      'expires_at' => time() + $this->window,
      ),
      self::CACHE_GROUP,
      $this->window
      );
      
      return true;
    }
    
    if ( time() >= (int) $entry['expires_at'] ) {
      
      wp_cache_set(
      $key,
      array(
      'count'      => 1,
      'expires_at' => time() + $this->window,
      ),
      self::CACHE_GROUP,
      $this->window
      );
      
      return true;
    }
    
    $entry['count']++;
    
    wp_cache_set(
    $key,
    $entry,
    self::CACHE_GROUP,
    max( 1, (int) $entry['expires_at'] - time() )
    );
    
    if ( $entry['count'] > $this->limit ) {
      
      return new WP_Error(
      'jspc_rate_limit',
      __(
      'Too many requests. Please try again later.',
      'social-post-customizer-for-jetpack-social'
      ),
      array(
      'status'      => 429,
      'limit'       => $this->limit,
      'remaining'   => 0,
      'retry_after' => (int) $entry['expires_at'] - time(),
      )
      );
    }
    
    return true;
  }
  
  /**
     * Build cache key.
     *
     * @param WP_REST_Request $request Request.
     *
     * @return string
     */
  private function buildKey(
  WP_REST_Request $request
  ): string {
    
    $identifier = get_current_user_id() > 0
    ? 'user_' . get_current_user_id()
    : 'ip_' . $this->getClientIp();
    
    return md5(
    $request->get_route() .
    '|' .
    $request->get_method() .
    '|' .
    $identifier
    );
  }
  
  /**
     * Get client IP.
     *
     * @return string
     */
  private function getClientIp(): string {
    
    if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
      return sanitize_text_field(
      wp_unslash( $_SERVER['REMOTE_ADDR'] )
      );
    }
    
    return 'unknown';
  }
  
  /**
     * Get configured limit.
     *
     * @return int
     */
  public function getLimit(): int {
    
    return $this->limit;
  }
  
  /**
     * Get configured window.
     *
     * @return int
     */
  public function getWindow(): int {
    
    return $this->window;
  }
}