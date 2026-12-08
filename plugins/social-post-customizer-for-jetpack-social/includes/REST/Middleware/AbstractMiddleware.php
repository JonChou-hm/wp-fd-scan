<?php
/**
 * Abstract REST Middleware
 *
 * Base middleware class for REST requests.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\REST\Middleware;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract middleware.
 */
abstract class AbstractMiddleware {
  
  /**
     * Execute middleware.
     *
     * Return:
     *  - true              Continue processing.
     *  - WP_Error          Stop with error.
     *  - WP_REST_Response  Stop with response.
     *
     * @param WP_REST_Request $request Request.
     *
     * @return bool|WP_Error|WP_REST_Response
     */
  abstract public function handle(
  WP_REST_Request $request
  ): bool|WP_Error|WP_REST_Response;
  
  /**
     * Continue request.
     *
     * @return bool
     */
  protected function pass(): bool {
    
    return true;
  }
  
  /**
     * Create forbidden error.
     *
     * @param string $message Message.
     *
     * @return WP_Error
     */
  protected function forbidden(
  string $message = 'Forbidden.'
  ): WP_Error {
    
    return new WP_Error(
    'jspc_forbidden',
    $message,
    array(
    'status' => 403,
    )
    );
  }
  
  /**
     * Create unauthorized error.
     *
     * @param string $message Message.
     *
     * @return WP_Error
     */
  protected function unauthorized(
  string $message = 'Unauthorized.'
  ): WP_Error {
    
    return new WP_Error(
    'jspc_unauthorized',
    $message,
    array(
    'status' => 401,
    )
    );
  }
  
  /**
     * Create validation error.
     *
     * @param string $message Message.
     *
     * @return WP_Error
     */
  protected function validationError(
  string $message
  ): WP_Error {
    
    return new WP_Error(
    'jspc_validation_failed',
    $message,
    array(
    'status' => 422,
    )
    );
  }
  
  /**
     * Create success response.
     *
     * @param mixed $data Response payload.
     *
     * @return WP_REST_Response
     */
  protected function response(
  mixed $data
  ): WP_REST_Response {
    
    return new WP_REST_Response(
    $data,
    200
    );
  }
}