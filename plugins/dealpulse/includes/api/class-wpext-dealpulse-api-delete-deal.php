<?php
/**
 * Api delete deal.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-delete-deal.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * DELETE /wpext-dealpulse/v1/deals/(?P<id>[\d]+)
 */
class WPEXT_DEALPULSE_API_Delete_Deal extends WPEXT_DEALPULSE_API_Base {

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
		$this->method       = WP_REST_Server::DELETABLE;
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

		$editing_allowed = $this->check_deal_editing_allowed( array( 'id' => $id ), 'delete' );
		if ( is_wp_error( $editing_allowed ) ) {
			return $editing_allowed;
		}

		$result = WPEXT_Dealpulse_Deal_Repository::delete( $id );

		if ( is_wp_error( $result ) ) {
			return $this->error_response( $result->get_error_message(), $result, 404 );
		}

		$this->response_code = 200;

		return $this->success_response(
			array(
				'deleted' => true,
				'id'      => $id,
			),
			__( 'Deal deleted successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Delete_Deal' );
