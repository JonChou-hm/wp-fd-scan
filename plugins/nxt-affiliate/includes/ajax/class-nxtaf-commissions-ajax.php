<?php
/**
 * AJAX endpoints for the Commissions admin page.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Commissions_Ajax
 */
class NXTAF_Commissions_Ajax {


	/**
	 * Commission service.
	 *
	 * @var NXTAF_Commission_Service
	 */
	protected $commission_service;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Commission_Service $commission_service Commission service.
	 */
	public function __construct( $commission_service ) {
		$this->commission_service = $commission_service;
	}

	/**
	 * Register AJAX hooks.
	 *
	 * @param  NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'wp_ajax_nxtaf_save_commission_columns', $this, 'save_column_preferences' );
		$loader->add_action( 'wp_ajax_nxtaf_update_commission_status', $this, 'update_status' );
	}

	/**
	 * Save commission column preferences.
	 *
	 * @return void
	 */
	public function save_column_preferences() {
		$this->authorize_request();

		$request = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$columns = isset( $request['columns'] ) && is_array( $request['columns'] ) ? $request['columns'] : array();
		$result  = $this->commission_service->save_column_preferences( get_current_user_id(), $columns );

		$this->send_service_response( $result );
	}

	/**
	 * Update one commission status via AJAX.
	 *
	 * @return void
	 */
	public function update_status() {
		$this->authorize_request();

		$request          = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$commission_id    = isset( $request['commission_id'] ) ? absint( $request['commission_id'] ) : 0;
		$action_type      = isset( $request['action_type'] ) ? sanitize_key( (string) $request['action_type'] ) : '';
		$reason_code      = isset( $request['reason_code'] ) ? sanitize_key( (string) $request['reason_code'] ) : '';
		$notes            = isset( $request['notes'] ) ? NXTAF_Sanitizer::clean_textarea( $request['notes'] ) : '';
		$action_reason    = isset( $request['action_reason'] ) ? NXTAF_Sanitizer::clean_textarea( $request['action_reason'] ) : '';
		$payment_method   = isset( $request['payment_method'] ) ? $request['payment_method'] : '';
		$reference_number = isset( $request['reference_number'] ) ? NXTAF_Sanitizer::clean_text( $request['reference_number'] ) : '';
		$result           = $this->commission_service->perform_status_action( $commission_id, $action_type, $reason_code, $notes, $action_reason, $payment_method, $reference_number );

		$this->send_service_response( $result );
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
					'message' => __( 'You are not allowed to manage affiliate commissions.', 'nxt-affiliate' ),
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
