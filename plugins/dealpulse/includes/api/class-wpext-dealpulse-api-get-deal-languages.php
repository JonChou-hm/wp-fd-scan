<?php
/**
 * Get deal languages endpoint.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET /wpext-dealpulse/v1/deals/languages
 */
class WPEXT_DEALPULSE_API_Get_Deal_Languages extends WPEXT_DEALPULSE_API_Base {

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
		$this->route      = '/deals/languages';
		$this->public_api = false;
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$this->response_code = 200;

		return $this->success_response(
			WPEXT_Dealpulse_Locale_Registry::export_for_admin(),
			__( 'Languages loaded.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Get_Deal_Languages' );
