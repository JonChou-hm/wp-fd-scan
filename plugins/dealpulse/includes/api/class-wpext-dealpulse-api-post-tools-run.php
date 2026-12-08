<?php
/**
 * Api post tools run.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-post-tools-run.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * POST /wpext-dealpulse/v1/tools/run
 */
class WPEXT_Dealpulse_API_Post_Tools_Run extends WPEXT_DEALPULSE_API_Base {

	/**
	 * Summary.
	 *
	 * @var mixed Summary.
	 */
	public static $ins;

	/**
	 * Get singleton instance.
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
		$this->method = WP_REST_Server::CREATABLE;
		$this->route  = '/tools/run';
	}

	/**
	 * Get default args values.
	 */
	public function default_args_values() {
		return array(
			'action' => '',
		);
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$action = sanitize_key( $this->args['action'] ?? '' );
		if ( '' === $action ) {
			return $this->error_response(
				__( 'Missing tools action.', 'dealpulse' ),
				null,
				400
			);
		}

		$result = WPEXT_Dealpulse_Tools_Service::run_action( $action );
		if ( is_wp_error( $result ) ) {
			return $this->error_response(
				$result->get_error_message(),
				$result,
				(int) ( $result->get_error_data()['status'] ?? 400 )
			);
		}

		$this->response_code = 200;
		return $this->success_response(
			$result,
			__( 'Action completed successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_Dealpulse_API_Post_Tools_Run' );
