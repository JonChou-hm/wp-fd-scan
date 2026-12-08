<?php
/**
 * REST API: /health and /import.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Receiver's REST routes.
 *
 * Endpoints (namespace wp-news-sync-receiver/v1):
 *  - GET  /health  public: proves the plugin exists. With valid signed headers it also confirms authentication;
 *                  with invalid headers it answers 401 (this is what "Test connection" relies on).
 *  - POST /import  authenticated (permission_callback), idempotent import; see docs/PROTOCOL.md.
 *
 * Wrong methods answer 405 with an Allow header. All error responses are reshaped to {"success": false, "error_code": "...", "message": "..."} (SPEC §41).
 */
final class Rest {

	public const REST_NAMESPACE = 'wp-news-sync-receiver/v1';

	/**
	 * Largest accepted request body in bytes. Filterable through `knsrcv_max_body_bytes`.
	 */
	private const MAX_BODY_BYTES = 5 * MB_IN_BYTES;

	/**
	 * Authentication context of the request being served (set by the permission callbacks).
	 *
	 * @var array{request_id: string, source_site: string}|null
	 */
	private ?array $auth = null;

	/**
	 * Request whose authentication outcome is memoised in $memo.
	 *
	 * WordPress calls a route's permission_callback a second time after dispatch (rest_send_allow_header), which
	 * would count failures, rate limits and request IDs twice. The outcome is therefore computed once per request.
	 *
	 * @var WP_REST_Request|null
	 */
	private ?WP_REST_Request $memo_request = null;

	/**
	 * Memoised outcome for $memo_request.
	 *
	 * @var array{request_id: string, source_site: string}|WP_Error|null
	 */
	private $memo = null;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'shape_response' ), 10, 3 );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/health',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'health' ),
				'permission_callback' => array( $this, 'health_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/import',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import' ),
				'permission_callback' => array( $this, 'import_permission' ),
			)
		);
	}

	/**
	 * Health is public, but credentials that are present must be valid.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function health_permission( WP_REST_Request $request ) {
		if ( ! Auth::has_credentials( $request ) ) {
			$this->auth = null;
			return true;
		}

		$result     = $this->authenticate_once( $request, false );
		$this->auth = is_wp_error( $result ) ? null : $result;

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Import requires valid credentials.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function import_permission( WP_REST_Request $request ) {
		$result     = $this->authenticate_once( $request );
		$this->auth = is_wp_error( $result ) ? null : $result;

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Authenticates a request at most once, however often WordPress invokes the permission callback.
	 *
	 * @param WP_REST_Request $request      Request.
	 * @param bool            $check_replay Whether to enforce replay protection.
	 * @return array{request_id: string, source_site: string}|WP_Error
	 */
	private function authenticate_once( WP_REST_Request $request, bool $check_replay = true ) {
		if ( $this->memo_request !== $request ) {
			$this->memo_request = $request;
			$this->memo         = Auth::authenticate( $request, $check_replay );
		}

		return $this->memo;
	}

	/**
	 * GET /health.
	 *
	 * @return WP_REST_Response
	 */
	public function health(): WP_REST_Response {
		$data = array(
			'success'          => true,
			// Protocol identifier, not this plugin's slug: every Publisher matches this exact string to recognise a
			// Receiver ("Receiver not detected at this URL" otherwise), so it stays as the protocol defined it.
			'plugin'           => 'wp-news-sync-receiver',
			'plugin_version'   => KNSRCV_VERSION,
			'version'          => KNSRCV_VERSION,
			'protocol_version' => KNSRCV_PROTOCOL_VERSION,
		);

		if ( null !== $this->auth ) {
			$data['authenticated'] = true;
			$data['test_mode']     = (bool) Settings::get( 'test_mode' );
		}

		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * POST /import.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import( WP_REST_Request $request ) {
		$start = microtime( true );
		$auth  = $this->auth;

		if ( null === $auth ) {
			// Cannot happen when the permission callback ran; fail closed anyway.
			return new WP_Error( 'AUTH_FAILED', __( 'Authentication failed.', 'kloos-newsroom-sync-receiver' ), array( 'status' => 401 ) );
		}

		$context = array(
			'source_site' => $auth['source_site'],
			'request_id'  => $auth['request_id'],
		);

		try {
			$result = $this->process( $request, $auth, $context );
		} catch ( \Throwable $e ) {
			Logger::log( 'error', sprintf( 'Unhandled %s: %s', get_class( $e ), $e->getMessage() ), $context );
			$result = new WP_Error( 'INTERNAL_ERROR', __( 'Internal error.', 'kloos-newsroom-sync-receiver' ), array( 'status' => 500 ) );
		}

		$context['duration_ms'] = Utils::elapsed_ms( $start );

		if ( is_wp_error( $result ) ) {
			$status = (int) ( $result->get_error_data()['status'] ?? 500 );
			Logger::log(
				'error',
				$result->get_error_code() . ': ' . $result->get_error_message(),
				array_merge(
					$context,
					array(
						'http_status' => $status,
						'status'      => 'failed',
					)
				)
			);

			return $result;
		}

		$this->log_success( $result, $context );

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Decodes, validates and imports.
	 *
	 * @param WP_REST_Request                                $request Request.
	 * @param array{request_id: string, source_site: string} $auth    Authentication context.
	 * @param array<string, mixed>                           $context Log context, filled with operation and central post ID.
	 * @return array<string, mixed>|WP_Error
	 */
	private function process( WP_REST_Request $request, array $auth, array &$context ) {
		$body = $request->get_body();

		/**
		 * Filters the maximum accepted request body size in bytes.
		 *
		 * @param int $bytes Limit.
		 */
		$limit = (int) apply_filters( 'knsrcv_max_body_bytes', self::MAX_BODY_BYTES );

		if ( strlen( $body ) > $limit ) {
			return new WP_Error( 'INVALID_PAYLOAD', __( 'Request body is too large.', 'kloos-newsroom-sync-receiver' ), array( 'status' => 413 ) );
		}

		$data = json_decode( $body, true, 32 );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return new WP_Error( 'INVALID_PAYLOAD', __( 'Request body is not valid JSON.', 'kloos-newsroom-sync-receiver' ), array( 'status' => 400 ) );
		}

		$payload = Payload::validate( $data, $auth['request_id'] );

		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$context['operation']       = $payload['operation'];
		$context['central_post_id'] = $payload['post']['central_post_id'];

		if ( ! hash_equals( $auth['source_site'], $payload['source']['site_id'] ) ) {
			return new WP_Error( 'AUTH_FAILED', __( 'This source site is not accepted by this receiver.', 'kloos-newsroom-sync-receiver' ), array( 'status' => 401 ) );
		}

		return Importer::import( $payload );
	}

	/**
	 * Writes the success log line (one per request).
	 *
	 * @param array<string, mixed> $result  Importer response.
	 * @param array<string, mixed> $context Log context.
	 * @return void
	 */
	private function log_success( array $result, array $context ): void {
		$parts = array( sprintf( '%s (local post %d)', $result['operation'], $result['local_post_id'] ) );

		foreach ( $result['notices'] as $notice ) {
			$parts[] = $notice;
		}

		foreach ( $result['warnings'] as $warning ) {
			$parts[] = 'WARNING: ' . $warning;
		}

		Logger::log(
			$result['warnings'] ? 'warning' : 'info',
			implode( ' | ', $parts ),
			array_merge(
				$context,
				array(
					'local_post_id' => $result['local_post_id'],
					'http_status'   => 200,
					'status'        => $result['warnings'] ? 'warnings' : 'success',
				)
			)
		);
	}

	/**
	 * Reshapes error responses of this namespace to the protocol's error format and adds safe headers.
	 *
	 * @param \WP_HTTP_Response $result  Response.
	 * @param WP_REST_Server    $server  Server.
	 * @param WP_REST_Request   $request Request.
	 * @return \WP_HTTP_Response
	 */
	public function shape_response( $result, $server, $request ) {
		unset( $server );

		if ( ! $result instanceof WP_REST_Response || 0 !== strpos( $request->get_route(), '/' . self::REST_NAMESPACE . '/' ) ) {
			return $result;
		}

		$result->header( 'Cache-Control', 'no-store' );

		if ( ! $result->is_error() ) {
			return $result;
		}

		$data = $result->get_data();

		if ( is_array( $data ) && isset( $data['error_code'] ) ) {
			return $result; // Already shaped.
		}

		$code  = is_array( $data ) && isset( $data['code'] ) ? strtoupper( (string) $data['code'] ) : 'INTERNAL_ERROR';
		$route = $request->get_route();

		// WordPress answers "wrong method on an existing route" with 404 rest_no_route; the protocol wants 405 + Allow.
		$allowed = array(
			'/' . self::REST_NAMESPACE . '/health' => 'GET',
			'/' . self::REST_NAMESPACE . '/import' => 'POST',
		);

		if ( 404 === $result->get_status() && 'REST_NO_ROUTE' === $code && isset( $allowed[ $route ] ) ) {
			$result->set_status( 405 );
			$result->header( 'Allow', $allowed[ $route ] );
			$code = 'METHOD_NOT_ALLOWED';
			$data = array( 'message' => __( 'Method not allowed.', 'kloos-newsroom-sync-receiver' ) );
		}

		if ( 429 === $result->get_status() ) {
			$result->header( 'Retry-After', '60' );
		}

		// WordPress rejects malformed JSON before our permission callback runs; keep the protocol's code.
		if ( 'REST_INVALID_JSON' === $code ) {
			$code = 'INVALID_PAYLOAD';
			$data = array( 'message' => __( 'Request body is not valid JSON.', 'kloos-newsroom-sync-receiver' ) );
		}

		$message = is_array( $data ) && isset( $data['message'] ) ? (string) $data['message'] : '';

		$result->set_data(
			array(
				'success'    => false,
				'error_code' => $code,
				'message'    => $message,
			)
		);

		return $result;
	}
}
