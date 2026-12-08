<?php
/**
 * Api get active deals.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-get-active-deals.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * GET /wpext-dealpulse/v1/deals/active
 */
class WPEXT_DEALPULSE_API_Get_Active_Deals extends WPEXT_DEALPULSE_API_Base {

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
		$this->route        = '/deals/active';
		$this->public_api   = true;
		$this->request_args = array(
			'product_id' => array(
				'required'          => false,
				'default'           => 0,
				'sanitize_callback' => 'absint',
			),
			'locale'     => array(
				'required'          => false,
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/**
	 * Get default args values.
	 */
	public function default_args_values() {
		return array(
			'product_id' => 0,
			'locale'     => '',
		);
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$product_id   = absint( $this->args['product_id'] ?? 0 );
		$locale_param = sanitize_text_field( $this->args['locale'] ?? '' );
		$context      = array( 'allow_no_product' => ! $product_id );

		if ( $product_id ) {
			$context['product_id'] = $product_id;
		}
		if ( $locale_param ) {
			$context['locale'] = $locale_param;
		}

		$deals = WPEXT_Dealpulse_Deal_Engine::get_running_deals( $context );
		$payload   = array();

		foreach ( $deals as $deal ) {
			$pid       = ! empty( $product_id ) ? $product_id : WPEXT_Dealpulse_Rule_Helpers::get_product_id_from_context( $context );
			$payload[] = WPEXT_Dealpulse_Component_Registry::build_payload( $deal, $pid );
		}

		$this->response_code = 200;
		$this->total_count   = count( $payload );

		return $this->success_response(
			$payload,
			__( 'Active deals loaded.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Get_Active_Deals' );
