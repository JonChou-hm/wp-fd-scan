<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
if ( ! defined( 'ABSPATH' ) ) {
/**
 * class-wpext-dealpulse-api-get-rules.
 *
 * @package WPEXT_Dealpulse
 */
	exit;
}

/**
 * GET /wpext-dealpulse/v1/rules
 *
 * @package WPEXT_Dealpulse
 */
class WPEXT_DEALPULSE_API_Get_Rules extends WPEXT_DEALPULSE_API_Base {

	/**
	 * Summary.
	 * @var self|null
	 */
	public static $ins;

	/**
	 * Summary.
	 * @return self
	 */
	public static function get_instance() {
		if ( null === self::$ins ) {
			self::$ins = new self();
		}

		return self::$ins;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct();
		$this->method       = WP_REST_Server::READABLE;
		$this->route        = '/rules';
		$this->request_args = array();
		$this->public_api   = false;
	}

	/**
	 * Summary.
	 * @return WP_REST_Response|WP_Error
	 */
	public function process_api_call() {
		$rules = array(
			array(
				'id'    => 1,
				'title' => __( 'Example rule', 'dealpulse' ),
			),
			array(
				'id'    => 2,
				'title' => __( 'Example rule two', 'dealpulse' ),
			),
			array(
				'id'    => 3,
				'title' => __( 'Example rule three', 'dealpulse' ),
			),
		);

		/**
		 * Filter rules returned by GET /rules.
		 *
		 * @param array<int, array<string, mixed>> $rules Rows.
		 */
		$rules = apply_filters( 'wpext_dealpulse_rest_rules', $rules );

		if ( ! is_array( $rules ) ) {
			return $this->error_response_bad_request(
				__( 'Invalid rules data after filter; expected an array.', 'dealpulse' )
			);
		}

		$this->response_code = 200;
		$this->total_count   = count( $rules );

		return $this->success_response(
			$rules,
			__( 'Rules loaded successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Get_Rules' );
