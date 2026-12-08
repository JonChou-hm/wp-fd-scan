<?php
/**
 * Api get deal tabs.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-get-deal-tabs.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * GET /wpext-dealpulse/v1/deals/tabs
 */
class WPEXT_DEALPULSE_API_Get_Deal_Tabs extends WPEXT_DEALPULSE_API_Base {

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
		$this->method     = WP_REST_Server::READABLE;
		$this->route      = '/deals/tabs';
		$this->public_api = false;
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$tabs = WPEXT_Dealpulse_Deal_Tab_Registry::get_tabs();

		$this->response_code = 200;
		$this->total_count   = count( $tabs );

		return $this->success_response(
			$tabs,
			__( 'Deal tabs loaded successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Get_Deal_Tabs' );
