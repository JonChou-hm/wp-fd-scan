<?php
/**
 * WP REST routes for the platform endpoints.
 *
 * @package   Skydropx\Routes
 * @since     2.1.5
 */

namespace Skydropx\Routes;

use Skydropx\Controllers\Skydropx_Wc_Api_Endpoints_Controller;
use Skydropx\Includes\Skydropx_Repository;
use Skydropx\Includes\Skydropx_Service;
use Skydropx\Routes\Utils\Skydropx_Request_Guard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The wc-api endpoints as WP REST routes under the wc-skydropx/v1 namespace.
 *
 * Credentials: Basic auth (PHP_AUTH_USER/PHP_AUTH_PW) or the consumer_key/
 * consumer_secret query pair, over HTTPS and under the /wp-json/ prefix; OAuth
 * 1.0a is not supported. WooCommerce core authenticates any "wc-" namespace
 * and checks the key's read/write permission; the permission callback then
 * validates the pair again: a read_write key of this plugin owned by the
 * current user.
 *
 * Routes:
 * - POST        /wc-skydropx/v1/quotation-toggle
 * - GET|HEAD    /wc-skydropx/v1/quotation-status
 * - POST        /wc-skydropx/v1/configs
 * - POST|DELETE /wc-skydropx/v1/uninstall
 *
 * Responses: { success: true, data } or an error { code, message, data: { status } }.
 *
 * @package Skydropx\Routes
 * @since   2.1.5
 */
class Skydropx_Rest_Routes {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	public const REST_NAMESPACE = 'wc-skydropx/v1';

	/**
	 * Endpoints controller with business logic.
	 *
	 * @since 2.1.5
	 * @var Skydropx_Wc_Api_Endpoints_Controller
	 */
	private $controller;

	/**
	 * Request guard providing the permission callback.
	 *
	 * @since 2.1.5
	 * @var Skydropx_Request_Guard
	 */
	private $guard;

	/**
	 * Initialize routes with their dependencies.
	 *
	 * @since 2.1.5
	 * @param Skydropx_Service    $service_manager Service for plugin operations.
	 * @param Skydropx_Repository $repository      Repository for data access.
	 */
	public function __construct( Skydropx_Service $service_manager, Skydropx_Repository $repository ) {
		$this->guard      = new Skydropx_Request_Guard( $repository );
		$this->controller = new Skydropx_Wc_Api_Endpoints_Controller( $service_manager );
	}

	/**
	 * Register the routes. Hooked to rest_api_init.
	 *
	 * @since 2.1.5
	 * @return void
	 */
	public function register_routes(): void {
		$this->register(
			'/quotation-toggle',
			'POST',
			'quotation_toggle',
			array(
				'status'             => array(
					'type'     => 'boolean',
					'required' => true,
				),
				'quotation_base_url' => array(
					'type'     => array( 'string', 'null' ),
					'required' => false,
				),
			)
		);
		$this->register( '/quotation-status', 'GET', 'quotation_status' );
		$this->register( '/configs', 'POST', 'set_configs' );
		$this->register( '/uninstall', array( 'POST', 'DELETE' ), 'uninstall_app' );
	}

	/**
	 * POST /quotation-toggle: enable or disable quotations and optionally set
	 * or clear (empty string or null) the quotation URL override.
	 *
	 * @since 2.1.5
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function quotation_toggle( \WP_REST_Request $request ) {
		$data = array( 'status' => $request->get_param( 'status' ) );

		if ( $request->has_param( 'quotation_base_url' ) ) {
			$data['quotation_base_url'] = $request->get_param( 'quotation_base_url' );
		}

		return $this->respond( $this->controller->handle_quotation_toggle( $data ) );
	}

	/**
	 * GET /quotation-status: same data as the legacy endpoint.
	 *
	 * @since 2.1.5
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function quotation_status() {
		return $this->respond( $this->controller->handle_quotation_status( $this->guard->get_auth_source() ) );
	}

	/**
	 * POST /configs: reports the plugin version.
	 *
	 * @since 2.1.5
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function set_configs() {
		return $this->respond( $this->controller->handle_set_configs() );
	}

	/**
	 * POST|DELETE /uninstall: local cleanup and plugin deactivation.
	 *
	 * @since 2.1.5
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function uninstall_app() {
		return $this->respond( $this->controller->handle_uninstall() );
	}

	/**
	 * Register one route of the namespace, hidden from the REST index.
	 *
	 * @since 2.1.5
	 * @param string          $route    Route.
	 * @param string|string[] $methods  HTTP methods.
	 * @param string          $callback Method of this class handling the route.
	 * @param array           $args     Arguments schema.
	 * @return void
	 */
	private function register( string $route, $methods, string $callback, array $args = array() ): void {
		register_rest_route(
			self::REST_NAMESPACE,
			$route,
			array(
				'methods'             => $methods,
				'callback'            => array( $this, $callback ),
				'permission_callback' => array( $this->guard, 'check_rest_permission' ),
				'args'                => $args,
				'show_in_index'       => false,
			)
		);
	}

	/**
	 * Convert a controller result { success, status_code, data } into a REST response.
	 *
	 * @since 2.1.5
	 * @param array $result Controller result.
	 * @return \WP_REST_Response|\WP_Error { success: true, data } (data omitted when
	 *                                     empty, as in the legacy routes), or a
	 *                                     WP_Error with the error code, message and status.
	 */
	private function respond( array $result ) {
		$status = isset( $result['status_code'] ) ? (int) $result['status_code'] : 200;
		$data   = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();

		if ( empty( $result['success'] ) ) {
			return new \WP_Error(
				isset( $data['error'] ) ? (string) $data['error'] : 'error',
				isset( $data['message'] ) ? (string) $data['message'] : '',
				array( 'status' => $status )
			);
		}

		$body = array( 'success' => true );

		if ( ! empty( $data ) ) {
			$body['data'] = $data;
		}

		return new \WP_REST_Response( $body, $status );
	}
}
