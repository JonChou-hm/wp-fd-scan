<?php
/**
 * Api get admin notices.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-get-admin-notices.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * GET /wpext-dealpulse/v1/admin-notices
 */
class WPEXT_Dealpulse_API_Get_Admin_Notices extends WPEXT_DEALPULSE_API_Base {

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
		$this->method = WP_REST_Server::READABLE;
		$this->route  = '/admin-notices';
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$this->response_code = 200;
		return $this->success_response(
			array(
				'notices' => WPEXT_Dealpulse_Admin_Notices_Registry::get_notices(),
			),
			__( 'Notices loaded successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_Dealpulse_API_Get_Admin_Notices' );
