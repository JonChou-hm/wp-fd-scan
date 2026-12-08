<?php
/** REST route registration and HTTP transport for research lists. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class CBAH_List_REST_Controller {
	private $lists;
	public function __construct( CBAH_List_Tabs $lists ) {
		$this->lists = $lists;
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}
	public function register_rest_routes() {
		register_rest_route( CBAH_List_Tabs::REST_NAMESPACE, '/detail', array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => array( $this->lists, 'report_detail' ),
			'permission_callback' => '__return_true',
			'args' => array(
				'type' => array( 'required' => true, 'type' => 'string', 'enum' => array( 'sector', 'macro' ) ),
				'id' => array( 'required' => true, 'type' => 'integer', 'minimum' => 1, 'sanitize_callback' => 'absint' ),
			),
		) );
		register_rest_route(
			CBAH_List_Tabs::REST_NAMESPACE,
			'/list',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_rest_list' ),
				'permission_callback' => '__return_true', // Read-only; returns content already public on the dashboard.
				'args'                => array(
					'tab'  => array( 'required' => true, 'type' => 'string', 'enum' => $this->lists->get_supported_tabs() ),
					'page' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'sanitize_callback' => 'absint' ),
					'type' => array( 'type' => 'string', 'default' => 'all', 'enum' => array( 'all', 'Bonds', 'Bills' ) ),
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_rest_list( $request ) {
		return rest_ensure_response(
			$this->lists->get_list_page( (string) $request->get_param( 'tab' ), (int) $request->get_param( 'page' ), (string) $request->get_param( 'type' ) )
		);
	}}
