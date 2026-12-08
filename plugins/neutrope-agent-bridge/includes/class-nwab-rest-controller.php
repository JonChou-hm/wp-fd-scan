<?php
/**
 * Thin REST transport.
 *
 * @package NeutropeWPAgentBridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Serve the authenticated read-only namespace.
 */
final class NWAB_REST_Controller {

	public const NWAB_REST_NAMESPACE = 'neutrope-wp-agent-bridge/v1';
	/**
	 * Namespace-local authentication service.
	 *
	 * @var NWAB_Auth
	 */
	private NWAB_Auth $auth;
	/**
	 * Read-only data collector.
	 *
	 * @var NWAB_Site_Info
	 */
	private NWAB_Site_Info $info;
	/**
	 * Private access-log service.
	 *
	 * @var NWAB_Logger
	 */
	private NWAB_Logger $logger;
	/**
	 * Requests already appended to the log.
	 *
	 * @var WeakMap
	 */
	private WeakMap $logged;

	/**
	 * Attach authentication, data collection and access logging.
	 *
	 * @param NWAB_Auth      $auth Namespace-local authentication service.
	 * @param NWAB_Site_Info $info Read-only data collector.
	 * @param NWAB_Logger    $logger Private access-log service.
	 */
	public function __construct( NWAB_Auth $auth, NWAB_Site_Info $info, NWAB_Logger $logger ) {
		$this->auth   = $auth;
		$this->info   = $info;
		$this->logger = $logger;
		$this->logged = new WeakMap();
	}

	/**
	 * Register authenticated GET endpoints with shared authorization.
	 *
	 * @return void No return value.
	 */
	public function register_routes(): void {
		foreach ( array( 'health', 'site' ) as $endpoint ) {
			register_rest_route(
				self::NWAB_REST_NAMESPACE,
				'/' . $endpoint,
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, $endpoint ),
					'permission_callback' => array( $this->auth, 'authorize' ),
				)
			);
		}
		foreach ( array( 'plugins', 'theme', 'cron', 'options', 'posts', 'posts/(?P<id>[1-9][0-9]{0,9})', 'posts/(?P<id>[1-9][0-9]{0,9})/meta' ) as $endpoint ) {
			register_rest_route(
				self::NWAB_REST_NAMESPACE,
				'/' . $endpoint,
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'inventory' ),
					'permission_callback' => array( $this->auth, 'authorize' ),
				)
			);
		}
	}

	/**
	 * Dispatch bounded inventory using the existing authentication and envelope.
	 *
	 * @param WP_REST_Request $request Authenticated request.
	 * @return WP_REST_Response|WP_Error Result or fixed rejection.
	 */
	public function inventory( WP_REST_Request $request ) {
		$route   = substr( untrailingslashit( $request->get_route() ), strlen( '/' . self::NWAB_REST_NAMESPACE . '/' ) );
		$kind    = explode( '/', $route )[0];
		$is_meta = str_ends_with( $route, '/meta' );
		$id      = $request->get_url_params()['id'] ?? null;
		$allowed = array();
		if ( in_array( $kind, array( 'plugins', 'cron' ), true ) ) {
			$allowed = array( 'limit' );
		} elseif ( 'options' === $kind || $is_meta ) {
			$allowed = array( 'key' );
		} elseif ( 'posts' === $kind && null === $id ) {
			$allowed = array( 'page', 'per_page' );
		}
		$params = $request->get_query_params();
		unset( $params['rest_route'] );
		if ( array_diff( array_keys( $params ), $allowed ) || '' !== (string) $request->get_body() ) {
			return NWAB_Inventory::invalid();
		}
		$key = $params['key'] ?? null;
		if ( null !== $key && ! is_string( $key ) ) {
			return NWAB_Inventory::invalid();
		}
		$limit    = NWAB_Inventory::number( $params['limit'] ?? null, 50, 100 );
		$page     = NWAB_Inventory::number( $params['page'] ?? null, 1, 10000 );
		$per_page = NWAB_Inventory::number( $params['per_page'] ?? null, 20, 100 );
		$id       = NWAB_Inventory::number( $id, 0, 2147483647 );
		if ( false === $limit || false === $page || false === $per_page || false === $id ) {
			return NWAB_Inventory::invalid();
		}
		switch ( $kind ) {
			case 'plugins':
				$data = NWAB_Inventory::plugins( $limit );
				break;
			case 'theme':
				$data = NWAB_Inventory::theme();
				break;
			case 'cron':
				$data = NWAB_Inventory::cron( $limit );
				break;
			case 'options':
				$data = NWAB_Inventory::options( $key );
				break;
			case 'posts':
				$data = $id ? NWAB_Inventory::post( $id, $is_meta, $key ) : NWAB_Inventory::posts( $page, $per_page );
				break;
			default:
				return NWAB_Inventory::invalid();
		}
		return is_wp_error( $data ) ? $data : $this->success( $data );
	}

	/**
	 * Check the exact namespace boundary without matching siblings.
	 *
	 * @param string $route REST route without query parameters.
	 *
	 * @return bool Whether the condition or operation succeeded.
	 */
	public static function owns_route( string $route ): bool {
		$base = '/' . self::NWAB_REST_NAMESPACE;
		return $base === $route || str_starts_with( $route, $base . '/' );
	}

	/**
	 * Reject non-GET requests within the plugin namespace.
	 *
	 * @param mixed           $result Existing pre-dispatch result.
	 * @param WP_REST_Server  $server REST server invoking the filter.
	 * @param WP_REST_Request $request Current REST request.
	 *
	 * @return mixed Result preserving the caller contract.
	 */
	public function pre_dispatch( $result, WP_REST_Server $server, WP_REST_Request $request ) {
		if ( self::owns_route( $request->get_route() ) ) {
			$this->auth->begin( $request );
			$http_method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
			if ( ! ( 'POST' === $request->get_method() && 'POST' === $http_method && NWAB_Pages::route( $request->get_route() ) ) && ( 'GET' !== $request->get_method() || 'GET' !== $http_method ) ) {
				return new WP_Error( 'nwab_method_not_allowed', __( 'Only GET requests are supported.', 'neutrope-agent-bridge' ), array( 'status' => 405 ) );
			}
		}
		return $result;
	}

	/**
	 * Wrap public data with success metadata.
	 *
	 * @param array $data Public response data.
	 *
	 * @return WP_REST_Response Public REST response.
	 */
	private function success( array $data ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'ok'   => true,
				'data' => $data,
				'meta' => array(
					'plugin_version' => NWAB_VERSION,
					'generated_at'   => gmdate( 'Y-m-d\TH:i:s\Z' ),
				),
			),
			200
		);
	}

	/**
	 * Return health metadata for the authenticated token.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 *
	 * @return WP_REST_Response Public REST response.
	 */
	public function health( WP_REST_Request $request ): WP_REST_Response {
		return $this->success( $this->info->health( $this->auth->context( $request )['token'] ) );
	}

	/**
	 * Return the read-only site inventory.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 *
	 * @return WP_REST_Response Public REST response.
	 */
	public function site( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Preserve the core REST callback signature; this endpoint needs no request fields.
		return $this->success( $this->info->site() );
	}

	/**
	 * Apply private headers and log each request once.
	 *
	 * @param mixed           $response Current response or error.
	 * @param WP_REST_Server  $server REST server invoking the filter.
	 * @param WP_REST_Request $request Current REST request.
	 *
	 * @return mixed Result preserving the caller contract.
	 */
	public function post_dispatch( $response, WP_REST_Server $server, WP_REST_Request $request ) {
		if ( ! self::owns_route( $request->get_route() ) ) {
			return $response;
		}
		$response = is_wp_error( $response ) ? rest_convert_error_to_response( $response ) : rest_ensure_response( $response );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'X-Robots-Tag', 'noindex, nofollow' );
		$context = $this->auth->context( $request );
		if ( NWAB_Pages::route( $request->get_route() ) ) {
			$context['page_id'] = $context['page_id'] ?? (int) ( $request->get_url_params()['id'] ?? 0 );
		}
		if ( 0 < $context['retry_after'] ) {
			$response->header( 'Retry-After', (string) $context['retry_after'] );
		}
		if ( 400 <= $response->get_status() && 'ok' === $context['result'] ) {
			$context['result'] = 'error';
		}
		if ( ! isset( $this->logged[ $request ] ) && empty( $context['audit_logged'] ) ) {
			$this->logger->write( $request, $response->get_status(), $context );
			$this->logged[ $request ] = true;
		}
		return $response;
	}

	/**
	 * Reapply private headers after core envelope and cookie handling.
	 *
	 * @param bool            $served Whether a previous handler served the response.
	 * @param mixed           $response Current response or error.
	 * @param WP_REST_Request $request Current REST request.
	 * @param WP_REST_Server  $server REST server invoking the filter.
	 *
	 * @return bool Whether the condition or operation succeeded.
	 */
	public function pre_serve( bool $served, $response, WP_REST_Request $request, WP_REST_Server $server ): bool {
		if ( self::owns_route( $request->get_route() ) ) {
			$server->send_header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
			$server->send_header( 'Pragma', 'no-cache' );
			$server->send_header( 'X-Robots-Tag', 'noindex, nofollow' );
			$retry = $this->auth->context( $request )['retry_after'];
			if ( 0 < $retry ) {
				$server->send_header( 'Retry-After', (string) $retry );
			}
		}
		return $served;
	}
}
