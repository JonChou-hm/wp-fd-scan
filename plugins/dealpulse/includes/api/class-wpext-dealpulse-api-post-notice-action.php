<?php
/**
 * Api post notice action.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-post-notice-action.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * POST /wpext-dealpulse/v1/notices/action
 */
class WPEXT_Dealpulse_API_Post_Notice_Action extends WPEXT_DEALPULSE_API_Base {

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
		$this->route  = '/notices/action';
	}

	/**
	 * Get default args values.
	 */
	public function default_args_values() {
		return array(
			'notice_id'   => '',
			'ajax_action' => '',
		);
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$notice_id   = sanitize_key( $this->args['notice_id'] ?? '' );
		$ajax_action = sanitize_key( $this->args['ajax_action'] ?? '' );

		if ( '' === $notice_id || '' === $ajax_action ) {
			return $this->error_response(
				__( 'Missing notice action parameters.', 'dealpulse' ),
				null,
				400
			);
		}

		$result = WPEXT_Dealpulse_Notice_Manager::run_action( $notice_id, $ajax_action );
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
			__( 'Notice action completed.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_Dealpulse_API_Post_Notice_Action' );
