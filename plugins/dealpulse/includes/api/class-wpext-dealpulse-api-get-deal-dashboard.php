<?php
/**
 * Get deal dashboard endpoint.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET /wpext-dealpulse/v1/deals/dashboard
 */
class WPEXT_Dealpulse_API_Get_Deal_Dashboard extends WPEXT_DEALPULSE_API_Base {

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
		$this->route      = '/deals/dashboard';
		$this->public_api = false;
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$lang    = WPEXT_Dealpulse_Locale_Registry::resolve_request_locale(
			isset( $this->args['lang'] ) ? sanitize_text_field( $this->args['lang'] ) : null
		);
		$payload = WPEXT_Dealpulse_Deal_Dashboard_Service::get_payload( $lang );

		$this->response_code = 200;
		$this->total_count   = (int) ( $payload['stats']['total'] ?? 0 );

		return $this->success_response(
			$payload,
			__( 'Deal dashboard loaded successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_Dealpulse_API_Get_Deal_Dashboard' );
