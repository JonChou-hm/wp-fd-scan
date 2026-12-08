<?php
/**
 * Api get deals.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-get-deals.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * GET /wpext-dealpulse/v1/deals
 */
class WPEXT_DEALPULSE_API_Get_Deals extends WPEXT_DEALPULSE_API_Base {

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
		$this->route      = '/deals';
		$this->public_api = false;
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$lang = WPEXT_Dealpulse_Locale_Registry::resolve_request_locale(
			isset( $this->args['lang'] ) ? sanitize_text_field( $this->args['lang'] ) : null
		);
		$list = WPEXT_Dealpulse_Deal_Repository::all( $lang );

		$this->response_code = 200;
		$this->total_count   = count( $list );

		return $this->success_response(
			$list,
			__( 'Deals loaded successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Get_Deals' );
