<?php
/**
 * REST Routes
 *
 * Registers all REST API routes for JSPC.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\REST;

use JetpackSocialPostCustomizer\Contracts\HookableInterface;

defined( 'ABSPATH' ) || exit;

/**
 * REST Routes registrar.
 */
final class Routes implements HookableInterface {
  
  /**
     * REST controller.
     *
     * @var RestController
     */
  private RestController $controller;
  
  /**
     * Constructor.
     *
     * @param RestController $controller REST controller.
     */
  public function __construct( RestController $controller ) {
    $this->controller = $controller;
  }
  
  /**
     * Register WordPress hooks.
     *
     * @return void
     */
  public function register(): void {
    add_action(
    'rest_api_init',
    array( $this, 'registerRoutes' )
    );
  }
  
  /**
     * Register REST API routes.
     *
     * @return void
     */
  public function registerRoutes(): void {
    
    register_rest_route(
    RestController::NAMESPACE,
    '/' . RestController::REST_BASE . '/(?P<id>\d+)',
    array(
    array(
    'methods'             => 'GET',
    'callback'            => array( $this->controller, 'getMessage' ),
    'permission_callback' => array( $this->controller, 'permissionsCheck' ),
    'args'                => array(
    'id' => array(
    'type'              => 'integer',
    'required'          => true,
    'sanitize_callback' => 'absint',
    'validate_callback' => static function ( $value ) {
      return absint( $value ) > 0;
    },
    ),
    ),
    ),
    )
    );
  }
}