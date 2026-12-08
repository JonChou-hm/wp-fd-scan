<?php
/**
 * Get deal rule types endpoint.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET /wpext-dealpulse/v1/deals/rule-types
 */
class WPEXT_DEALPULSE_API_Get_Deal_Rule_Types extends WPEXT_DEALPULSE_API_Base {

	/**
	 * Static instance.
	 *
	 * @var mixed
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
		$this->method     = WP_REST_Server::READABLE;
		$this->route      = '/deals/rule-types';
		$this->public_api = false;
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$export = WPEXT_Dealpulse_Rule_Type_Registry::export_for_rest();

		$this->response_code = 200;

		return $this->success_response(
			$export,
			__( 'Rule types loaded successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Get_Deal_Rule_Types' );
