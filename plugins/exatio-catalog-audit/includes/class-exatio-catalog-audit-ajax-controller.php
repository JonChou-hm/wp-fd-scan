<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles authenticated admin AJAX endpoints for scan lifecycle.
 */
class Exatio_Catalog_Audit_Ajax_Controller {

	/**
	 * Scanner service.
	 *
	 * @var Exatio_Catalog_Audit_Scanner
	 */
	private $scanner;

	/**
	 * Config service.
	 *
	 * @var Exatio_Catalog_Audit_Config
	 */
	private $config;

	/**
	 * Constructor.
	 *
	 * @param Exatio_Catalog_Audit_Scanner $scanner Scanner service.
	 */
	public function __construct( Exatio_Catalog_Audit_Scanner $scanner ) {
		$this->scanner = $scanner;
		$this->config  = new Exatio_Catalog_Audit_Config();
	}

	/**
	 * Registers AJAX endpoints.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_ajax_exatio_catalog_audit_start_scan', array( $this, 'handle_start_scan' ) );
		add_action( 'wp_ajax_exatio_catalog_audit_poll_scan', array( $this, 'handle_poll_scan' ) );
		add_action( 'wp_ajax_exatio_catalog_audit_cancel_scan', array( $this, 'handle_cancel_scan' ) );
		add_action( 'wp_ajax_exatio_catalog_audit_get_run', array( $this, 'handle_get_run' ) );
		add_action( 'wp_ajax_exatio_catalog_audit_get_history', array( $this, 'handle_get_history' ) );
	}

	/**
	 * Handles scan start request.
	 *
	 * @return void
	 */
	public function handle_start_scan() {
		if ( ! $this->can_manage_scans() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to run catalog scans.', 'exatio-catalog-audit' ) ), 403 );
		}

		check_ajax_referer( 'exatio_catalog_audit_scan_nonce', 'nonce' );

		$history_page     = $this->get_history_page_from_request( $_POST );
		$history_per_page = $this->get_history_per_page_from_request( $_POST );
		$result           = $this->scanner->start_scan( $history_page, $history_per_page );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Handles scan poll request.
	 *
	 * @return void
	 */
	public function handle_poll_scan() {
		if ( ! $this->can_manage_scans() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to view scan progress.', 'exatio-catalog-audit' ) ), 403 );
		}

		check_ajax_referer( 'exatio_catalog_audit_scan_nonce', 'nonce' );

		$run_id           = isset( $_POST['run_id'] ) ? absint( wp_unslash( $_POST['run_id'] ) ) : 0;
		$history_page     = $this->get_history_page_from_request( $_POST );
		$history_per_page = $this->get_history_per_page_from_request( $_POST );
		$result           = $this->scanner->poll_scan( $run_id, $history_page, $history_per_page );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Handles scan cancel request.
	 *
	 * @return void
	 */
	public function handle_cancel_scan() {
		if ( ! $this->can_manage_scans() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to cancel scans.', 'exatio-catalog-audit' ) ), 403 );
		}

		check_ajax_referer( 'exatio_catalog_audit_scan_nonce', 'nonce' );

		$run_id           = isset( $_POST['run_id'] ) ? absint( wp_unslash( $_POST['run_id'] ) ) : 0;
		$history_page     = $this->get_history_page_from_request( $_POST );
		$history_per_page = $this->get_history_per_page_from_request( $_POST );
		$result           = $this->scanner->cancel_scan( $run_id, $history_page, $history_per_page );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Handles request for a specific historical run payload.
	 *
	 * @return void
	 */
	public function handle_get_run() {
		if ( ! $this->can_manage_scans() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to view scan results.', 'exatio-catalog-audit' ) ), 403 );
		}

		check_ajax_referer( 'exatio_catalog_audit_scan_nonce', 'nonce' );

		$run_id           = isset( $_POST['run_id'] ) ? absint( wp_unslash( $_POST['run_id'] ) ) : 0;
		$history_page     = $this->get_history_page_from_request( $_POST );
		$history_per_page = $this->get_history_per_page_from_request( $_POST );
		$result           = $this->scanner->get_run_payload( $run_id, $history_page, $history_per_page );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Handles request for history list only.
	 *
	 * @return void
	 */
	public function handle_get_history() {
		if ( ! $this->can_manage_scans() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to view scan history.', 'exatio-catalog-audit' ) ), 403 );
		}

		check_ajax_referer( 'exatio_catalog_audit_scan_nonce', 'nonce' );

		$history_page     = $this->get_history_page_from_request( $_POST );
		$history_per_page = $this->get_history_per_page_from_request( $_POST );
		$result           = $this->scanner->get_run_history( $history_page, $history_per_page );

		wp_send_json_success( $result );
	}

	/**
	 * Returns requested history page from request payload.
	 *
	 * @return int
	 */
	private function get_history_page_from_request( array $request_data ) {
		$page = isset( $request_data['history_page'] ) ? absint( wp_unslash( $request_data['history_page'] ) ) : 1;

		return max( 1, $page );
	}

	/**
	 * Returns requested history page size from request payload.
	 *
	 * @return int
	 */
	private function get_history_per_page_from_request( array $request_data ) {
		$per_page = isset( $request_data['history_per_page'] ) ? absint( wp_unslash( $request_data['history_per_page'] ) ) : 20;

		if ( $per_page <= 0 ) {
			$per_page = 20;
		}

		return min( 100, $per_page );
	}

	/**
	 * Returns whether current user can use scan UI.
	 *
	 * @return bool
	 */
	private function can_manage_scans() {
		$capability = $this->config->get_manage_capability();

		return current_user_can( $capability );
	}
}
