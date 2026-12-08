<?php
/**
 * Api put deal.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-put-deal.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * PUT /wpext-dealpulse/v1/deals/(?P<id>[\d]+)
 */
class WPEXT_DEALPULSE_API_Put_Deal extends WPEXT_DEALPULSE_API_Base {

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
		$this->method       = WP_REST_Server::EDITABLE;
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
		$id = (int) $this->get_sanitized_arg( 'id', 'integer' );

		$body = $this->args;
		if ( isset( $body['deal'] ) && is_array( $body['deal'] ) ) {
			$body = $body['deal'];
		}

		$editing_allowed = $this->check_deal_editing_allowed(
			array_merge( is_array( $body ) ? $body : array(), array( 'id' => $id ) ),
			'update'
		);
		if ( is_wp_error( $editing_allowed ) ) {
			return $editing_allowed;
		}

		$locale = isset( $body['locale'] )
			? sanitize_text_field( $body['locale'] )
			: ( isset( $this->args['lang'] ) ? sanitize_text_field( $this->args['lang'] ) : null );
		$locale = WPEXT_Dealpulse_Locale_Registry::resolve_request_locale( $locale );

		$item = WPEXT_Dealpulse_Deal_Repository::update( $id, is_array( $body ) ? $body : array(), $locale );

		if ( is_wp_error( $item ) ) {
			return $this->error_response( $item->get_error_message(), $item, 404 );
		}

		$this->response_code = 200;

		return $this->success_response(
			$item,
			__( 'Deal saved successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Put_Deal' );
