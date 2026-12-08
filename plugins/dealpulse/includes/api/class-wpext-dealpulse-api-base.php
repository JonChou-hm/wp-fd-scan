<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
if ( ! defined( 'ABSPATH' ) ) {
/**
 * class-wpext-dealpulse-api-base.
 *
 * @package WPEXT_Dealpulse
 */
	exit;
}

/**
 * REST API base.
 *
 * @package WPEXT_Dealpulse
 */
abstract class WPEXT_DEALPULSE_API_Base {

	/**
	 * Summary.
	 * @var string|null
	 */
	public $route = null;

	/**
	 * Summary.
	 * @var string|null
	 */
	public $method = null;

	/**
	 * Summary.
	 * @var int
	 */
	public $response_code = 200;

	/**
	 * Summary.
	 * @var array<string, mixed>
	 */
	public $args = array();

	/**
	 * Summary.
	 * @var array<string, mixed>
	 */
	public $request_args = array();

	/**
	 * Summary.
	 * @var bool
	 */
	public $public_api = false;

	/**
	 * Summary.
	 * @var int
	 */
	public $total_count = 0;

	/**
	 * Current REST request (set in api_call()).
	 *
	 * @var WP_REST_Request|null
	 */
	protected $request = null;

	/**
	 * Summary.
	 * @return array<string, mixed>
	 */
	public function default_args_values() {
		return array();
	}

	/**
	 * Constructor.
	 */
	public function __construct() {}

	/**
	 * Summary.
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_call( WP_REST_Request $request ) {
		if ( function_exists( 'wp_nocache_headers' ) ) {
			wp_nocache_headers();
		}

		$params = WP_REST_Server::EDITABLE === $this->method || WP_REST_Server::CREATABLE === $this->method
			? $request->get_params()
			: false;

		if ( false === $params ) {
			$query_params   = $request->get_query_params();
			$query_params   = is_array( $query_params ) ? $query_params : array();
			$request_params = $request->get_params();
			$request_params = is_array( $request_params ) ? $request_params : array();
			$params         = array_replace( $query_params, $request_params );
		}

		$this->request = $request;
		$this->args    = wp_parse_args( $params, $this->default_args_values() );

		try {
			return $this->process_api_call();
		} catch ( Throwable $e ) {
			$this->response_code = 500;

			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'DealPulse API error: ' . $e->getMessage() );
			}

			return $this->error_response(
				__( 'An unexpected error occurred.', 'dealpulse' ),
				null,
				500,
				'wpext_dealpulse_api_server_error'
			);
		}
	}

	/**
	 * Summary.
	 * @return WP_REST_Response|WP_Error
	 */
	abstract public function process_api_call();

	/**
	 * REST error (WP_Error). WordPress maps this to JSON with `code`, `message`, `data.status`.
	 *
	 * @param string|array  $message Message string, or legacy empty array as first arg (ignored).
	 * @param WP_Error|null $wp_error Optional WP_Error to merge message/data from.
	 * @param int           $code HTTP-style status (400, 404, 500, …). 0 keeps or defaults to 400.
	 * @param string        $error_code Machine-readable WP_Error code slug.
	 * @return WP_Error
	 */
	public function error_response( $message = '', $wp_error = null, $code = 0, $error_code = 'wpext_dealpulse_api_error' ) {
		if ( 0 !== absint( $code ) ) {
			$this->response_code = absint( $code );
		} elseif ( empty( $this->response_code ) || $this->response_code < 400 ) {
			$this->response_code = 400;
		}

		$data = array();
		if ( $wp_error instanceof WP_Error ) {
			$message = $wp_error->get_error_message();
			$data    = $wp_error->get_error_data();
		}

		if ( is_array( $message ) ) {
			$message = '';
		}

		if ( ! is_string( $message ) ) {
			$message = __( 'Request could not be processed.', 'dealpulse' );
		}

		$status = $this->response_code >= 400 && $this->response_code < 600
			? $this->response_code
			: 400;

		$payload = array_merge(
			array( 'status' => $status ),
			is_array( $data ) ? $data : array()
		);

		return new WP_Error( sanitize_key( $error_code ), $message, $payload );
	}

	/**
	 * Shorthand for validation / bad-request errors.
	 *
	 * @param string $message Human-readable message.
	 * @param int    $status HTTP status (default 400).
	 * @return WP_Error
	 */
	public function error_response_bad_request( $message, $status = 400 ) {
		return $this->error_response( $message, null, $status, 'wpext_dealpulse_api_bad_request' );
	}

	/**
	 * Shorthand for not-found style errors.
	 *
	 * @param string $message Human-readable message.
	 * @return WP_Error
	 */
	public function error_response_not_found( $message ) {
		return $this->error_response( $message, null, 404, 'wpext_dealpulse_api_not_found' );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $result_array Result payload.
	 * @param string               $message Message.
	 * @return WP_REST_Response
	 */
	public function success_response( $result_array, $message = '' ) {
		$body = array(
			'code'    => $this->response_code,
			'message' => $message,
			'result'  => $result_array,
		);

		if ( ! empty( $this->total_count ) ) {
			$body['total_count'] = (int) $this->total_count;
		}

		return rest_ensure_response( $body );
	}

	/**
	 * Summary.
	 * @param string               $key Key.
	 * @param string               $type text_field|integer|email|key|bool.
	 * @param array<string, mixed> $collection Source.
	 * @return mixed|false
	 */
	public function get_sanitized_arg( $key = '', $type = 'text_field', $collection = '' ) {
		if ( ! is_array( $collection ) ) {
			$collection = $this->args;
		}

		if ( '' === $key ) {
			return false;
		}

		if ( ! isset( $collection[ $key ] ) || '' === $collection[ $key ] ) {
			return false;
		}

		$raw = $collection[ $key ];

		switch ( $type ) {
			case 'integer':
				return absint( $raw );
			case 'email':
				return sanitize_email( $raw );
			case 'key':
				return sanitize_key( $raw );
			case 'bool':
				return rest_sanitize_boolean( $raw );
			case 'text_field':
			default:
				return sanitize_text_field( (string) $raw );
		}
	}

	/**
	 * Summary.
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function rest_permission_callback( WP_REST_Request $request ) {
		return WPEXT_Dealpulse_Security::rest_admin_permission( $request );
	}

	/**
	 * Optional override for public read routes.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function rest_public_permission_callback( WP_REST_Request $request ) {
		return WPEXT_Dealpulse_Security::rest_public_read_permission( $request );
	}

	/**
	 * Whether the current deal write (create, update, delete, import) is allowed.
	 *
	 * DealPulse never blocks writes itself. Extensions can return false or a
	 * WP_Error from the `wpext_dealpulse_can_save_deal` filter to stop a write.
	 *
	 * @param array<string, mixed>|null $deal_data Deal payload being written (defaults to request args).
	 * @param string                    $context   create|update|delete|import (empty when unknown).
	 * @return true|WP_Error
	 */
	protected function check_deal_editing_allowed( $deal_data = null, $context = '' ) {
		$deal_data = is_array( $deal_data ) ? $deal_data : $this->args;

		/**
		 * Filter whether a deal may be saved through the REST API.
		 *
		 * @param bool|WP_Error           $allowed   True to allow, false or WP_Error to block.
		 * @param array<string, mixed>    $deal_data Deal payload being written.
		 * @param WP_REST_Request|null    $request   Current REST request.
		 * @param string                  $context   create|update|delete|import.
		 */
		$allowed = apply_filters( 'wpext_dealpulse_can_save_deal', true, $deal_data, $this->request, sanitize_key( (string) $context ) );

		if ( is_wp_error( $allowed ) ) {
			$data = $allowed->get_error_data();
			if ( ! is_array( $data ) || empty( $data['status'] ) ) {
				$allowed->add_data( array_merge( is_array( $data ) ? $data : array(), array( 'status' => 403 ) ) );
			}
			return $allowed;
		}

		if ( false === $allowed ) {
			return new WP_Error(
				'wpext_dealpulse_deal_save_blocked',
				__( 'This deal cannot be saved right now.', 'dealpulse' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}
}
