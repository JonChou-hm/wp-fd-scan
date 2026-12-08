<?php
/**
 * AJAX endpoints for the Payments admin pages.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Payments_Ajax
 */
class NXTAF_Payments_Ajax {


	/**
	 * Payment service.
	 *
	 * @var NXTAF_Payment_Service
	 */
	protected $payment_service;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Payment_Service $payment_service Payment service.
	 */
	public function __construct( $payment_service ) {
		$this->payment_service = $payment_service;
	}

	/**
	 * Register AJAX hooks.
	 *
	 * @param  NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'wp_ajax_nxtaf_save_payment_columns', $this, 'save_column_preferences' );
		$loader->add_action( 'wp_ajax_nxtaf_get_payment_selection_summary', $this, 'get_selection_summary' );
		$loader->add_action( 'wp_ajax_nxtaf_update_draft_payment', $this, 'update_draft_payment' );
		$loader->add_action( 'wp_ajax_nxtaf_hold_payment', $this, 'hold_payment' );
		$loader->add_action( 'wp_ajax_nxtaf_resume_payment', $this, 'resume_payment' );
		$loader->add_action( 'wp_ajax_nxtaf_mark_payment_paid', $this, 'mark_payment_paid' );
		$loader->add_action( 'wp_ajax_nxtaf_cancel_payment', $this, 'cancel_payment' );
	}

	/**
	 * Save payment column preferences.
	 *
	 * @return void
	 */
	public function save_column_preferences() {
		$this->authorize_request();

		$request = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$columns = isset( $request['columns'] ) && is_array( $request['columns'] ) ? $request['columns'] : array();
		$result  = $this->payment_service->save_column_preferences( get_current_user_id(), $columns );

		$this->send_service_response( $result );
	}

	/**
	 * Return the server-side selection summary for the create-payment workspace.
	 *
	 * @return void
	 */
	public function get_selection_summary() {
		$this->authorize_request();

		$request   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$filters   = $this->payment_service->prepare_workspace_query_args(
			array(
				'search'       => isset( $request['search'] ) ? $request['search'] : '',
				'affiliate_id' => isset( $request['affiliate_id'] ) ? $request['affiliate_id'] : 0,
				'currency'     => isset( $request['currency'] ) ? $request['currency'] : '',
				'date_from'    => isset( $request['date_from'] ) ? $request['date_from'] : '',
				'date_to'      => isset( $request['date_to'] ) ? $request['date_to'] : '',
			)
		);
		$selection = array(
			'commission_ids'      => isset( $request['commission_ids'] ) ? $request['commission_ids'] : array(),
			'select_all_matching' => ! empty( $request['select_all_matching'] ),
		);
		$summary   = $this->payment_service->get_payment_summary_for_selection( $filters, $selection );

		wp_send_json_success(
			array(
				'message' => '',
				'data'    => $summary,
			)
		);
	}

	/**
	 * Mark one payment as paid.
	 *
	 * @return void
	 */
	public function mark_payment_paid() {
		$this->authorize_request();

		$request          = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$payment_id       = isset( $request['payment_id'] ) ? absint( $request['payment_id'] ) : 0;
		$payment_method   = isset( $request['payment_method'] ) ? $request['payment_method'] : '';
		$reference_number = isset( $request['reference_number'] ) ? NXTAF_Sanitizer::clean_text( $request['reference_number'] ) : '';
		$notes            = isset( $request['notes'] ) ? NXTAF_Sanitizer::clean_textarea( $request['notes'] ) : '';
		$result           = $this->payment_service->mark_payment_paid( $payment_id, $payment_method, $reference_number, $notes, get_current_user_id() );

		$this->send_service_response( $result );
	}

	/**
	 * Update one draft payment.
	 *
	 * @return void
	 */
	public function update_draft_payment() {
		$this->authorize_request();

		$request = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$result  = $this->payment_service->update_draft_payment( $request );

		$this->send_service_response( $result );
	}

	/**
	 * Move one payment to Hold.
	 *
	 * @return void
	 */
	public function hold_payment() {
		$this->authorize_request();

		$request     = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$payment_id  = isset( $request['payment_id'] ) ? absint( $request['payment_id'] ) : 0;
		$hold_reason = isset( $request['hold_reason'] ) ? NXTAF_Sanitizer::clean_textarea( $request['hold_reason'] ) : '';
		$result      = $this->payment_service->put_payment_on_hold( $payment_id, $hold_reason );

		$this->send_service_response( $result );
	}

	/**
	 * Resume one payment from Hold.
	 *
	 * @return void
	 */
	public function resume_payment() {
		$this->authorize_request();

		$request    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$payment_id = isset( $request['payment_id'] ) ? absint( $request['payment_id'] ) : 0;
		$result     = $this->payment_service->resume_payment_from_hold( $payment_id );

		$this->send_service_response( $result );
	}

	/**
	 * Cancel one payment.
	 *
	 * @return void
	 */
	public function cancel_payment() {
		$this->authorize_request();

		$request       = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$payment_id    = isset( $request['payment_id'] ) ? absint( $request['payment_id'] ) : 0;
		$cancel_reason = isset( $request['cancel_reason'] ) ? NXTAF_Sanitizer::clean_textarea( $request['cancel_reason'] ) : '';
		$result        = $this->payment_service->cancel_payment( $payment_id, $cancel_reason );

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
					'message' => __( 'You are not allowed to manage affiliate payments.', 'nxt-affiliate' ),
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
