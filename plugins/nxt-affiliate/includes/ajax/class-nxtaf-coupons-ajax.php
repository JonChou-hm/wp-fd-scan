<?php
/**
 * AJAX endpoints for the Coupons admin page.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Coupons_Ajax
 */
class NXTAF_Coupons_Ajax {


	/**
	 * Coupon service.
	 *
	 * @var NXTAF_Coupon_Service
	 */
	protected $coupon_service;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Coupon_Service $coupon_service Coupon service.
	 */
	public function __construct( $coupon_service ) {
		$this->coupon_service = $coupon_service;
	}

	/**
	 * Register AJAX hooks.
	 *
	 * @param  NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'wp_ajax_nxtaf_save_coupon_columns', $this, 'save_column_preferences' );
		$loader->add_action( 'wp_ajax_nxtaf_bulk_coupon_action', $this, 'bulk_action' );
		$loader->add_action( 'wp_ajax_nxtaf_sync_coupon_mappings', $this, 'sync_coupon_mappings' );
	}

	/**
	 * Save coupon column preferences.
	 *
	 * @return void
	 */
	public function save_column_preferences() {
		$this->authorize_request();

		$request = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$columns = isset( $request['columns'] ) && is_array( $request['columns'] ) ? $request['columns'] : array();
		$result  = $this->coupon_service->save_column_preferences( get_current_user_id(), $columns );

		$this->send_service_response( $result );
	}

	/**
	 * Run a bulk action.
	 *
	 * @return void
	 */
	public function bulk_action() {
		$this->authorize_request();

		$request     = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$action_type = isset( $request['action_type'] ) ? sanitize_key( (string) $request['action_type'] ) : '';
		$ids         = isset( $request['ids'] ) && is_array( $request['ids'] ) ? $request['ids'] : array();
		$result      = $this->coupon_service->perform_bulk_action( $action_type, $ids );

		$this->send_service_response( $result );
	}

	/**
	 * Run the global WooCommerce coupon sync.
	 *
	 * @return void
	 */
	public function sync_coupon_mappings() {
		$this->authorize_request();
		$this->send_service_response( $this->coupon_service->sync_all_coupon_statuses() );
	}

	/**
	 * Validate capability and nonce.
	 *
	 * @return void
	 */
	protected function authorize_request() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You are not allowed to manage coupon mappings.', 'nxt-affiliate' ),
				),
				403
			);
		}

		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'nxtaf_admin_nonce' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Security check failed. Please refresh and try again.', 'nxt-affiliate' ),
				),
				403
			);
		}
	}

	/**
	 * Send a normalized response.
	 *
	 * @param  array $result Service result.
	 * @return void
	 */
	protected function send_service_response( $result ) {
		if ( NXTAF_Response::is_success( $result ) ) {
			wp_send_json_success(
				array(
					'message' => $result['message'],
					'data'    => isset( $result['data'] ) ? $result['data'] : array(),
				)
			);
		}

		wp_send_json_error(
			array(
				'message' => $result['message'],
				'errors'  => isset( $result['errors'] ) ? $result['errors'] : array(),
				'data'    => isset( $result['data'] ) ? $result['data'] : array(),
			),
			400
		);
	}
}
