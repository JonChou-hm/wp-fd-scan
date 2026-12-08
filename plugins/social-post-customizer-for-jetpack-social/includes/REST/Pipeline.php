<?php
/**
 * REST Pipeline
 *
 * Executes REST middleware in sequence.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\REST;

use JetpackSocialPostCustomizer\REST\Middleware\AbstractMiddleware;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * REST middleware pipeline.
 */
final class Pipeline {
  
  /**
     * Registered middleware.
     *
     * @var array<int,AbstractMiddleware>
     */
  private array $middleware = array();
  
  /**
     * Add middleware.
     *
     * @param AbstractMiddleware $middleware Middleware.
     *
     * @return self
     */
  public function pipe(
  AbstractMiddleware $middleware
  ): self {
    
    $this->middleware[] = $middleware;
    
    return $this;
  }
  
  /**
     * Execute middleware pipeline.
     *
     * @param WP_REST_Request $request Request.
     *
     * @return true|WP_Error|WP_REST_Response
     */
  public function process(
  WP_REST_Request $request
  ): bool|WP_Error|WP_REST_Response {
    
    foreach ( $this->middleware as $middleware ) {
      
      $result = $middleware->handle(
      $request
      );
      
      if (
      true !== $result
      ) {
        return $result;
      }
    }
    
    return true;
  }
  
  /**
     * Execute terminate callbacks.
     *
     * @param WP_REST_Request           $request  Request.
     * @param WP_REST_Response|WP_Error $response Response.
     *
     * @return void
     */
  public function terminate(
  WP_REST_Request $request,
  WP_REST_Response|WP_Error $response
  ): void {
    
    foreach ( $this->middleware as $middleware ) {
      
      if (
      method_exists(
      $middleware,
      'terminate'
      )
      ) {
        
        $middleware->terminate(
        $request,
        $response
        );
      }
    }
  }
  
  /**
     * Remove all middleware.
     *
     * @return void
     */
  public function flush(): void {
    
    $this->middleware = array();
  }
  
  /**
     * Return registered middleware.
     *
     * @return array<int,AbstractMiddleware>
     */
  public function all(): array {
    
    return $this->middleware;
  }
  
  /**
     * Count middleware.
     *
     * @return int
     */
  public function count(): int {
    
    return count(
    $this->middleware
    );
  }
  
  /**
     * Determine whether middleware exists.
     *
     * @param class-string<AbstractMiddleware> $class Middleware class.
     *
     * @return bool
     */
  public function has(
  string $class
  ): bool {
    
    foreach ( $this->middleware as $middleware ) {
      
      if ( $middleware instanceof $class ) {
        return true;
      }
    }
    
    return false;
  }
}