<?php
/**
 * Api post deal.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-post-deal.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * POST /wpext-dealpulse/v1/deals
 */
class WPEXT_DEALPULSE_API_Post_Deal extends WPEXT_DEALPULSE_API_Base {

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
		$this->method     = WP_REST_Server::CREATABLE;
		$this->route      = '/deals';
		$this->public_api = false;
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$body = $this->args;
		if ( isset( $body['deal'] ) && is_array( $body['deal'] ) ) {
			$body = $body['deal'];
		}

		$editing_allowed = $this->check_deal_editing_allowed( is_array( $body ) ? $body : array(), 'create' );
		if ( is_wp_error( $editing_allowed ) ) {
			return $editing_allowed;
		}

		$lang = WPEXT_Dealpulse_Locale_Registry::resolve_request_locale(
			isset( $this->args['lang'] ) ? sanitize_text_field( $this->args['lang'] ) : null
		);
		$item = WPEXT_Dealpulse_Deal_Repository::create( is_array( $body ) ? $body : array(), $lang );

		if ( is_wp_error( $item ) ) {
			return $this->error_response( $item->get_error_message(), $item, 400 );
		}

		$this->response_code = 201;

		return $this->success_response(
			$item,
			__( 'Deal created successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Post_Deal' );
