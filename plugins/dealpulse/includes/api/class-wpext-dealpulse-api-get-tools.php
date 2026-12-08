<?php
/**
 * Api get tools.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-get-tools.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * GET /wpext-dealpulse/v1/tools
 */
class WPEXT_Dealpulse_API_Get_Tools extends WPEXT_DEALPULSE_API_Base {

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
		$this->route  = '/tools';
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$this->response_code = 200;
		return $this->success_response(
			array(
				'checks'  => WPEXT_Dealpulse_Tools_Service::get_checks(),
				'notices' => WPEXT_Dealpulse_Admin_Notices_Registry::get_notices(),
			),
			__( 'Tools loaded successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_Dealpulse_API_Get_Tools' );
