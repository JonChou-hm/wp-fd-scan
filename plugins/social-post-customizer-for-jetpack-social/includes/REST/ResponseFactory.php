<?php
/**
 * Response Factory
 *
 * Creates standardized REST API responses.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\REST;

use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Response Factory.
 */
final class ResponseFactory {
  
  /**
     * Success response.
     *
     * @param mixed  $data    Response payload.
     * @param int    $status  HTTP status code.
     * @param string $message Optional message.
     *
     * @return WP_REST_Response
     */
  public static function success(
  mixed $data = array(),
  int $status = 200,
  string $message = ''
  ): WP_REST_Response {
    
    return new WP_REST_Response(
    array(
    'success' => true,
    'message' => $message,
    'data'    => $data,
    ),
    $status
    );
  }
  
  /**
     * Error response.
     *
     * @param string $code    Error code.
     * @param string $message Error message.
     * @param int    $status  HTTP status code.
     * @param mixed  $data    Optional payload.
     *
     * @return WP_REST_Response
     */
  public static function error(
  string $code,
  string $message,
  int $status = 400,
  mixed $data = array()
  ): WP_REST_Response {
    
    return new WP_REST_Response(
    array(
    'success' => false,
    'error'   => array(
    'code'    => $code,
    'message' => $message,
    ),
    'data' => $data,
    ),
    $status
    );
  }
  
  /**
     * Not Found response.
     *
     * @param string $message Message.
     *
     * @return WP_REST_Response
     */
  public static function notFound(
  string $message = 'Resource not found.'
  ): WP_REST_Response {
    
    return self::error(
    'not_found',
    $message,
    404
    );
  }
  
  /**
     * Forbidden response.
     *
     * @param string $message Message.
     *
     * @return WP_REST_Response
     */
  public static function forbidden(
  string $message = 'Forbidden.'
  ): WP_REST_Response {
    
    return self::error(
    'forbidden',
    $message,
    403
    );
  }
  
  /**
     * Validation error response.
     *
     * @param array<string,mixed> $errors Validation errors.
     *
     * @return WP_REST_Response
     */
  public static function validation(
  array $errors
  ): WP_REST_Response {
    
    return self::error(
    'validation_failed',
    'Validation failed.',
    422,
    $errors
    );
  }
}