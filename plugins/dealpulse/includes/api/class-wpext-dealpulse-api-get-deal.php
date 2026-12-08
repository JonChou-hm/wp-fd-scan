<?php
/**
 * Api get deal.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-get-deal.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * GET /wpext-dealpulse/v1/deals/(?P<id>[\d]+)
 */
class WPEXT_DEALPULSE_API_Get_Deal extends WPEXT_DEALPULSE_API_Base {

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
		$this->method       = WP_REST_Server::READABLE;
		$this->route        = '/deals/(?P<id>[\d]+)';
		$this->request_args = array(
			'id' => array(
				'required'          => true,
				'validate_callback' => static function ( $param ) {
					return is_numeric( $param ) && (int) $param > 0;
				},
			),
		);
		$this->public_api   = false;
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$id   = (int) $this->get_sanitized_arg( 'id', 'integer' );
		$lang = WPEXT_Dealpulse_Locale_Registry::resolve_request_locale(
			isset( $this->args['lang'] ) ? sanitize_text_field( $this->args['lang'] ) : null
		);
		$item = WPEXT_Dealpulse_Deal_Repository::get( $id, $lang );

		if ( null === $item ) {
			return $this->error_response_not_found( __( 'Deal not found.', 'dealpulse' ) );
		}

		$this->response_code = 200;

		return $this->success_response(
			$item,
			__( 'Deal loaded successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Get_Deal' );
