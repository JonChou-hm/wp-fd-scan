<?php
/**
 * Base REST controller. Routes live under /wp-json/{slug}/v1/.
 *
 * JS calls from admin screens authenticate with the wp_rest nonce that AdminPage
 * exposes to assets/js/admin.js (via wp.apiFetch).
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework\Rest;

use Flowvia\AutoPrintPackingSlips\Framework\Plugin;

defined( 'ABSPATH' ) || exit;

abstract class Controller {

	public function __construct( protected Plugin $plugin ) {}

	/** Call register_route() for each endpoint. */
	abstract public function routes(): void;

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * @param string        $path    e.g. "/runs/(?P<id>\d+)".
	 * @param string        $methods WP_REST_Server::READABLE etc.
	 * @param callable      $callback
	 * @param array         $args    Argument schema.
	 * @param callable|null $permission Defaults to can_manage().
	 */
	protected function register_route( string $path, string $methods, callable $callback, array $args = array(), ?callable $permission = null ): void {
		register_rest_route(
			$this->plugin->rest_namespace(),
			$path,
			array(
				'methods'             => $methods,
				'callback'            => $callback,
				'permission_callback' => $permission ?? array( $this, 'can_manage' ),
				'args'                => $args,
			)
		);
	}

	public function can_manage(): bool {
		return current_user_can( $this->plugin->capability() );
	}

	protected function success( mixed $data = null, int $status = 200 ): \WP_REST_Response {
		return new \WP_REST_Response( $data, $status );
	}

	protected function error( string $code, string $message, int $status = 400, array $data = array() ): \WP_Error {
		return new \WP_Error( $this->plugin->prefix() . '_' . $code, $message, array_merge( array( 'status' => $status ), $data ) );
	}
}
