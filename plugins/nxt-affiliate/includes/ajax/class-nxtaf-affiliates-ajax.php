<?php
/**
 * AJAX endpoints for the Affiliates admin page.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliates_Ajax
 */
class NXTAF_Affiliates_Ajax {


	/**
	 * Affiliate service.
	 *
	 * @var NXTAF_Affiliate_Service
	 */
	protected $affiliate_service;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Affiliate_Service $affiliate_service Affiliate service.
	 */
	public function __construct( $affiliate_service ) {
		$this->affiliate_service = $affiliate_service;
	}

	/**
	 * Register AJAX hooks.
	 *
	 * @param  NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'wp_ajax_nxtaf_save_affiliate_columns', $this, 'save_column_preferences' );
		$loader->add_action( 'wp_ajax_nxtaf_quick_edit_affiliate', $this, 'quick_edit' );
		$loader->add_action( 'wp_ajax_nxtaf_bulk_affiliate_action', $this, 'bulk_action' );
		$loader->add_action( 'wp_ajax_nxtaf_run_affiliate_action', $this, 'single_action' );
	}

	/**
	 * Save affiliate column preferences.
	 *
	 * @return void
	 */
	public function save_column_preferences() {
		$this->authorize_request();

		$request = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$columns = isset( $request['columns'] ) && is_array( $request['columns'] ) ? $request['columns'] : array();
		$result  = $this->affiliate_service->save_column_preferences( get_current_user_id(), $columns );

		$this->send_service_response( $result );
	}

	/**
	 * Save quick edit values.
	 *
	 * @return void
	 */
	public function quick_edit() {
		$this->authorize_request();

		$request      = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$affiliate_id = isset( $request['id'] ) ? absint( $request['id'] ) : 0;
		$result       = $this->affiliate_service->quick_edit( $affiliate_id, $request );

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
		$result      = $this->affiliate_service->perform_bulk_action( $action_type, $ids );

		$this->send_service_response( $result );
	}

	/**
	 * Run a single affiliate action.
	 *
	 * @return void
	 */
	public function single_action() {
		$this->authorize_request();

		$request      = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce is verified in authorize_request().
		$action_type  = isset( $request['action_type'] ) ? sanitize_key( (string) $request['action_type'] ) : '';
		$affiliate_id = isset( $request['id'] ) ? absint( $request['id'] ) : 0;

		switch ( $action_type ) {
			case 'move_to_trash':
				$result = $this->affiliate_service->move_to_trash( $affiliate_id, get_current_user_id() );
				break;

			case 'restore':
				$result = $this->affiliate_service->restore_from_trash( $affiliate_id );
				break;

			case 'delete_permanently':
				$result = $this->affiliate_service->delete_affiliate_permanently( $affiliate_id );
				break;

			default:
				$result = NXTAF_Response::error( __( 'Invalid affiliate action.', 'nxt-affiliate' ) );
				break;
		}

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
					'message' => __( 'You are not allowed to manage affiliates.', 'nxt-affiliate' ),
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
