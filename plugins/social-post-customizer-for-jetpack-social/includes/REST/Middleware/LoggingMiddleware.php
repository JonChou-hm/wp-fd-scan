<?php
/**
 * Logging Middleware
 *
 * Logs REST API requests and responses.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\REST\Middleware;

use JetpackSocialPostCustomizer\Services\Logger;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Logging middleware.
 */
final class LoggingMiddleware extends AbstractMiddleware {
  
  /**
     * Logger service.
     *
     * @var Logger
     */
  private Logger $logger;
  
  /**
     * Request start time.
     *
     * @var float
     */
  private float $startedAt;
  
  /**
     * Constructor.
     *
     * @param Logger $logger Logger service.
     */
  public function __construct(
  Logger $logger
  ) {
    $this->logger = $logger;
  }
  
  /**
     * Handle incoming request.
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return bool
     */
  public function handle(
  WP_REST_Request $request
  ): bool {
    
    $this->startedAt = microtime( true );
    
    $this->logger->debug(
    'REST request started.',
    array(
    'route'      => $request->get_route(),
    'method'     => $request->get_method(),
    'user_id'    => get_current_user_id(),
    'ip'         => $this->getClientIp(),
    'user_agent' => $this->getUserAgent(),
    )
    );
    
    return true;
  }
  
  /**
     * Log response.
     *
     * @param WP_REST_Request             $request  Request.
     * @param WP_REST_Response|WP_Error   $response Response.
     *
     * @return void
     */
  public function terminate(
  WP_REST_Request $request,
  WP_REST_Response|WP_Error $response
  ): void {
    
    $status = $response instanceof WP_Error
    ? (int) ( $response->get_error_data()['status'] ?? 500 )
    : $response->get_status();
    
    $this->logger->info(
    'REST request completed.',
    array(
    'route'        => $request->get_route(),
    'method'       => $request->get_method(),
    'status'       => $status,
    'duration_ms'  => round(
    ( microtime( true ) - $this->startedAt ) * 1000,
    2
    ),
    'user_id'      => get_current_user_id(),
    'ip'           => $this->getClientIp(),
    )
    );
  }
  
  /**
     * Get client IP address.
     *
     * @return string
     */
  private function getClientIp(): string {
    
    return isset( $_SERVER['REMOTE_ADDR'] )
    ? sanitize_text_field(
    wp_unslash( $_SERVER['REMOTE_ADDR'] )
    )
    : '';
  }
  
  /**
     * Get user agent.
     *
     * @return string
     */
  private function getUserAgent(): string {
    
    return isset( $_SERVER['HTTP_USER_AGENT'] )
    ? sanitize_text_field(
    wp_unslash( $_SERVER['HTTP_USER_AGENT'] )
    )
    : '';
  }
}