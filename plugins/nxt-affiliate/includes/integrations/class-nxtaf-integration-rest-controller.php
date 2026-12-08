<?php
/**
 * Authenticated REST bridge for the runtime contract.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Integration_REST_Controller
 */
class NXTAF_Integration_REST_Controller {


	/**
	 * Runtime contract.
	 *
	 * @var NXTAF_Runtime_Contract
	 */
	protected $contract;

	/**
	 * Integration auth service.
	 *
	 * @var NXTAF_Integration_Auth_Service
	 */
	protected $auth_service;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Runtime_Contract         $contract     Runtime contract.
	 * @param NXTAF_Integration_Auth_Service $auth_service Integration auth service.
	 */
	public function __construct( $contract, $auth_service ) {
		$this->contract     = $contract;
		$this->auth_service = $auth_service;
	}

	/**
	 * Register hooks.
	 *
	 * @param  NXTAF_Loader $loader Hook loader.
	 * @return void
	 */
	public function register( $loader ) {
		if ( ! $loader instanceof NXTAF_Loader ) {
			return;
		}

		$loader->add_action( 'rest_api_init', $this, 'register_routes', 10, 0 );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'nxtaf/v1',
			'/contract/query',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_query' ),
				'permission_callback' => array( $this, 'can_run_query' ),
			)
		);

		register_rest_route(
			'nxtaf/v1',
			'/contract/command',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_command' ),
				'permission_callback' => array( $this, 'can_run_command' ),
			)
		);
	}

	/**
	 * Check whether the current request may run one contract query.
	 *
	 * @param  WP_REST_Request $request REST request.
	 * @return true|WP_Error
	 */
	public function can_run_query( $request ) {
		if ( ! $this->auth_service instanceof NXTAF_Integration_Auth_Service ) {
			return new WP_Error(
				'nxtaf_contract_query_unavailable',
				__( 'The integration authorization service is unavailable.', 'nxt-affiliate' ),
				array( 'status' => 503 )
			);
		}

		$query_key     = $this->get_request_key( $request, 'query_key' );
		$authorization = $this->auth_service->authorize_contract_query( $query_key, $this->get_rest_auth_context() );

		if ( NXTAF_Response::is_success( $authorization ) ) {
			return true;
		}

		return new WP_Error(
			'nxtaf_contract_query_forbidden',
			isset( $authorization['message'] ) ? $authorization['message'] : __( 'The requested contract query is not allowed.', 'nxt-affiliate' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Check whether the current request may run one contract command.
	 *
	 * @param  WP_REST_Request $request REST request.
	 * @return true|WP_Error
	 */
	public function can_run_command( $request ) {
		if ( ! $this->auth_service instanceof NXTAF_Integration_Auth_Service ) {
			return new WP_Error(
				'nxtaf_contract_command_unavailable',
				__( 'The integration authorization service is unavailable.', 'nxt-affiliate' ),
				array( 'status' => 503 )
			);
		}

		$command       = $this->get_request_key( $request, 'command' );
		$authorization = $this->auth_service->authorize_contract_command( $command, $this->get_rest_auth_context() );

		if ( NXTAF_Response::is_success( $authorization ) ) {
			return true;
		}

		return new WP_Error(
			'nxtaf_contract_command_forbidden',
			isset( $authorization['message'] ) ? $authorization['message'] : __( 'The requested contract command is not allowed.', 'nxt-affiliate' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Run one contract query over REST.
	 *
	 * @param  WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function handle_query( $request ) {
		if ( ! $this->contract instanceof NXTAF_Runtime_Contract ) {
			return new WP_REST_Response(
				NXTAF_Response::error( __( 'The runtime contract is unavailable.', 'nxt-affiliate' ) ),
				503
			);
		}

		$query_key = $this->get_request_key( $request, 'query_key' );
		$args      = $this->get_request_array( $request, 'args' );
		$result    = $this->contract->query( $query_key, $args, $this->get_rest_auth_context() );
		$response  = rest_ensure_response( $result );

		if ( $response instanceof WP_REST_Response ) {
			$response->set_status( NXTAF_Response::is_success( $result ) ? 200 : 400 );
		}

		return $response;
	}

	/**
	 * Run one contract command over REST.
	 *
	 * @param  WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function handle_command( $request ) {
		if ( ! $this->contract instanceof NXTAF_Runtime_Contract ) {
			return new WP_REST_Response(
				NXTAF_Response::error( __( 'The runtime contract is unavailable.', 'nxt-affiliate' ) ),
				503
			);
		}

		$command  = $this->get_request_key( $request, 'command' );
		$payload  = $this->get_request_array( $request, 'payload' );
		$result   = $this->contract->command( $command, $payload, $this->get_rest_auth_context() );
		$response = rest_ensure_response( $result );

		if ( $response instanceof WP_REST_Response ) {
			$response->set_status( NXTAF_Response::is_success( $result ) ? 200 : 400 );
		}

		return $response;
	}

	/**
	 * Build REST auth context for the runtime contract.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_rest_auth_context() {
		return array(
			'channel' => 'rest',
			'user_id' => get_current_user_id(),
		);
	}

	/**
	 * Get one normalized string request key.
	 *
	 * @param  WP_REST_Request $request   REST request.
	 * @param  string          $field_key Field key.
	 * @return string
	 */
	protected function get_request_key( $request, $field_key ) {
		if ( ! $request instanceof WP_REST_Request ) {
			return '';
		}

		$value = $request->get_param( $field_key );
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Get one request array field.
	 *
	 * @param  WP_REST_Request $request   REST request.
	 * @param  string          $field_key Field key.
	 * @return array
	 */
	protected function get_request_array( $request, $field_key ) {
		if ( ! $request instanceof WP_REST_Request ) {
			return array();
		}

		$value = $request->get_param( $field_key );
		return is_array( $value ) ? $value : array();
	}
}
