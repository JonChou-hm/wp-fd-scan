<?php
/**
 * DisputeGuard Connect API client (wraps wp_remote_request).
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Api;

use DisputeGuard\WooCommerce\Config;
use DisputeGuard\WooCommerce\Logger;
use DisputeGuard\WooCommerce\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Thin JSON client for the Connect API (docs/api/openapi.yaml).
 */
class Client {

	const DEFAULT_TIMEOUT = 15;
	const BULK_TIMEOUT    = 45;

	/**
	 * Settings (credentials).
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 * @param Logger   $logger   Logger.
	 */
	public function __construct( Settings $settings, Logger $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	/**
	 * Exchange a one-time connect code for credentials. Unauthenticated.
	 *
	 * @param string $code Connect code.
	 */
	public function exchange_code( string $code ): Response {
		return $this->request( 'POST', '/connect/exchange', array( 'code' => $code ), array( 'auth' => false ) );
	}

	/**
	 * GET /source (connection check).
	 *
	 * @param string|null $token Optional token override (manual connect validation).
	 */
	public function get_source( ?string $token = null ): Response {
		return $this->request( 'GET', '/source', null, array( 'token' => $token ) );
	}

	/**
	 * PATCH /source.
	 *
	 * @param array<string, mixed> $attributes SourceUpdate.
	 * @param string|null          $token      Optional token override.
	 */
	public function update_source( array $attributes, ?string $token = null ): Response {
		return $this->request( 'PATCH', '/source', $attributes, array( 'token' => $token ) );
	}

	/**
	 * POST /orders.
	 *
	 * @param array<string, mixed> $order OrderInput.
	 */
	public function upsert_order( array $order ): Response {
		return $this->request( 'POST', '/orders', $order );
	}

	/**
	 * POST /orders/batch (max 100).
	 *
	 * @param array<int, array<string, mixed>> $orders OrderInput list.
	 */
	public function upsert_orders( array $orders ): Response {
		return $this->request( 'POST', '/orders/batch', array( 'orders' => array_values( $orders ) ), array( 'timeout' => self::BULK_TIMEOUT ) );
	}

	/**
	 * POST /events (max 100).
	 *
	 * @param array<int, array<string, mixed>> $events EventInput list.
	 */
	public function create_events( array $events ): Response {
		return $this->request( 'POST', '/events', array( 'events' => array_values( $events ) ), array( 'timeout' => self::BULK_TIMEOUT ) );
	}

	/**
	 * GET /disputes.
	 *
	 * @param array<string, scalar> $query Query (status, order_external_id, page, per_page).
	 */
	public function list_disputes( array $query = array() ): Response {
		return $this->request( 'GET', '/disputes', null, array( 'query' => $query ) );
	}

	/**
	 * POST /disputes/{id}/evidence (async evidence answer).
	 *
	 * @param string               $dispute_id Dispute id.
	 * @param array<string, mixed> $evidence   EvidenceResponse.
	 */
	public function submit_evidence( string $dispute_id, array $evidence ): Response {
		return $this->request( 'POST', '/disputes/' . rawurlencode( $dispute_id ) . '/evidence', $evidence, array( 'timeout' => self::BULK_TIMEOUT ) );
	}

	/**
	 * Perform a request.
	 *
	 * @param string                    $method  HTTP method.
	 * @param string                    $path    Path relative to the API base, e.g. "/orders".
	 * @param array<string, mixed>|null $body    JSON body.
	 * @param array<string, mixed>      $options auth (bool), token (?string), timeout (int), query (array).
	 */
	public function request( string $method, string $path, ?array $body = null, array $options = array() ): Response {
		$auth  = ! isset( $options['auth'] ) || false !== $options['auth'];
		$token = isset( $options['token'] ) && is_string( $options['token'] ) && '' !== $options['token'] ? $options['token'] : $this->settings->token();

		if ( $auth && '' === $token ) {
			return new Response( 401, array(), __( 'DisputeGuard is not connected.', 'disputeguard' ) );
		}

		$url = Config::api_base() . $path;
		if ( ! empty( $options['query'] ) && is_array( $options['query'] ) ) {
			$url .= '?' . http_build_query( $options['query'], '', '&' );
		}

		$headers = array(
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
			'User-Agent'   => Config::user_agent(),
		);
		if ( $auth ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		$args = array(
			'method'      => strtoupper( $method ),
			'timeout'     => isset( $options['timeout'] ) ? (int) $options['timeout'] : self::DEFAULT_TIMEOUT,
			'redirection' => 0,
			'headers'     => $headers,
			'user-agent'  => Config::user_agent(),
			'data_format' => 'body',
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		/**
		 * Filters the HTTP args for a Connect API request.
		 *
		 * @param array  $args   wp_remote_request() args.
		 * @param string $method HTTP method.
		 * @param string $path   API path.
		 */
		$args = (array) apply_filters( 'disputeguard_api_request_args', $args, $method, $path );

		$raw      = wp_remote_request( $url, $args );
		$response = self::parse( $raw );

		if ( ! $response->ok() && ! ( 404 === $response->status() && 'GET' === $args['method'] ) ) {
			$this->logger->warning(
				sprintf( 'API %s %s failed: %s', $args['method'], $path, $response->summary() ),
				array( 'status' => $response->status() )
			);
		}

		return $response;
	}

	/**
	 * Convert a wp_remote_request() result into a Response.
	 *
	 * @param array<string, mixed>|\WP_Error $raw Raw result.
	 */
	public static function parse( $raw ): Response {
		if ( is_wp_error( $raw ) ) {
			return Response::transport_error( $raw->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $raw );
		$body   = (string) wp_remote_retrieve_body( $raw );
		$data   = '' !== $body ? json_decode( $body, true ) : array();
		$data   = is_array( $data ) ? $data : array();

		$retry_after = wp_remote_retrieve_header( $raw, 'retry-after' );
		$retry_after = is_numeric( $retry_after ) ? (int) $retry_after : 0;

		if ( $status >= 200 && $status < 300 ) {
			return new Response( $status, $data, '', array(), $retry_after );
		}

		$message = isset( $data['message'] ) && is_string( $data['message'] ) ? $data['message'] : '';
		if ( '' === $message ) {
			$message = 0 === $status ? 'Empty response' : 'Unexpected response';
		}
		$errors = isset( $data['errors'] ) && is_array( $data['errors'] ) ? $data['errors'] : array();

		return new Response( $status, $data, $message, $errors, $retry_after );
	}
}
