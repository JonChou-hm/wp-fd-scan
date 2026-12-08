<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Payments admin controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Payments_Controller
 */
class NXTAF_Payments_Controller {

	/**
	 * Payment service.
	 *
	 * @var NXTAF_Payment_Service
	 */
	protected $payment_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Payment_Service $payment_service Payment service.
	 * @param NXTAF_Assets          $assets Assets manager.
	 */
	public function __construct( $payment_service, $assets ) {
		$this->payment_service = $payment_service;
		$this->assets          = $assets;
	}

	/**
	 * Register controller hooks.
	 *
	 * @param NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_assets', 20 );
		$loader->add_action( 'admin_post_nxtaf_create_payments', $this, 'handle_create_payments' );
	}

	/**
	 * Enqueue payment assets only on the Payments screens.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix = '' ) {
		unset( $hook_suffix );

		if ( ! $this->is_payments_screen() ) {
			return;
		}

		$this->assets->enqueue_admin_payments_assets();
	}

	/**
	 * Render the Payments module page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage affiliate payments.', 'nxt-affiliate' ) );
		}

		$action     = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( (string) $_GET['action'] ) ) : '';
		$payment_id = isset( $_GET['payment_id'] ) ? absint( wp_unslash( $_GET['payment_id'] ) ) : 0;

		if ( 'view' === $action && $payment_id > 0 ) {
			$this->render_view_page( $payment_id );
			return;
		}

		if ( 'create' === $action ) {
			$this->render_create_page();
			return;
		}

		$this->render_list_page();
	}

	/**
	 * Handle create-payment submission.
	 *
	 * @return void
	 */
	public function handle_create_payments() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage affiliate payments.', 'nxt-affiliate' ) );
		}

		check_admin_referer( 'nxtaf_create_payments', 'nxtaf_payments_nonce' );

		$request = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nested payload is sanitized in the service layer.
		$result  = $this->payment_service->create_payments_from_request( $request );

		if ( NXTAF_Response::is_success( $result ) ) {
			$redirect_url = add_query_arg(
				array(
					'page'                => NXTAF_Config::get_payments_page_slug(),
					'payments-created'    => 1,
					'payment-count'       => isset( $result['data']['payments_created'] ) ? (int) $result['data']['payments_created'] : 0,
					'affiliate-count'     => isset( $result['data']['affiliates_processed'] ) ? (int) $result['data']['affiliates_processed'] : 0,
					'commission-count'    => isset( $result['data']['commissions_included'] ) ? (int) $result['data']['commissions_included'] : 0,
					'total-adjustment'    => isset( $result['data']['total_adjustment_amount'] ) ? rawurlencode( (string) $result['data']['total_adjustment_amount'] ) : '0',
					'total-payable'       => isset( $result['data']['total_net_payable_amount'] ) ? rawurlencode( (string) $result['data']['total_net_payable_amount'] ) : '0',
				),
				admin_url( 'admin.php' )
			);
			wp_safe_redirect( $redirect_url );
			exit;
		}

		$redirect_args = array(
			'page'          => NXTAF_Config::get_payments_page_slug(),
			'action'        => 'create',
			'payment-error' => rawurlencode( $result['message'] ),
		);

		foreach ( array( 'filter_search' => 'search', 'filter_affiliate_id' => 'affiliate_id', 'filter_date_from' => 'date_from', 'filter_date_to' => 'date_to' ) as $source_key => $target_key ) {
			if ( isset( $request[ $source_key ] ) && '' !== (string) $request[ $source_key ] ) {
				$redirect_args[ $target_key ] = $request[ $source_key ];
			}
		}

		wp_safe_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render the Payments list page.
	 *
	 * @return void
	 */
	protected function render_list_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list filters do not change state.
		$query_args      = $this->payment_service->prepare_list_query_args( $_GET );
		$list_data       = $this->payment_service->get_payments( $query_args );
		$visible_columns = $this->payment_service->get_column_preferences( get_current_user_id() );
		$active_tab      = isset( $query_args['tab'] ) ? $query_args['tab'] : 'all';

		NXTAF_Payments_Page::render(
			array(
				'page_slug'         => NXTAF_Config::get_payments_page_slug(),
				'page_title'        => __( 'Payments', 'nxt-affiliate' ),
				'active_tab'        => $active_tab,
				'tabs'              => NXTAF_Config::get_payment_tabs(),
				'status_counts'     => $this->payment_service->count_payments_by_status(),
				'filters'           => $query_args,
				'columns'           => NXTAF_Config::get_payment_columns(),
				'visible_columns'   => $visible_columns,
				'statuses'          => NXTAF_Config::get_payment_statuses(),
				'payment_methods'   => NXTAF_Config::get_payment_methods(),
				'affiliate_options' => $this->payment_service->get_filter_affiliate_options(),
				'list'              => $list_data,
				'admin_notice'      => $this->get_admin_notice(),
			)
		);
	}

	/**
	 * Render the create-payment workspace.
	 *
	 * @return void
	 */
	protected function render_create_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list filters do not change state.
		$query_args = $this->payment_service->prepare_workspace_query_args( $_GET );
		$list_data  = $this->payment_service->get_eligible_commissions_by_filters( $query_args );

		NXTAF_Payment_Create_Page::render(
			array(
				'page_slug'         => NXTAF_Config::get_payments_page_slug(),
				'page_title'        => __( 'Create Payments', 'nxt-affiliate' ),
				'filters'           => $query_args,
				'list'              => $list_data,
				'payment_methods'   => NXTAF_Config::get_payment_methods(),
				'affiliate_options' => $this->payment_service->get_filter_affiliate_options(),
				'selection_summary' => $this->payment_service->get_payment_summary_for_selection( $query_args, array() ),
				'admin_notice'      => $this->get_admin_notice(),
			)
		);
	}

	/**
	 * Render the payment detail page.
	 *
	 * @param int $payment_id Payment ID.
	 * @return void
	 */
	protected function render_view_page( $payment_id ) {
		$context = $this->payment_service->get_payment_context( $payment_id );

		if ( empty( $context ) ) {
			wp_die( esc_html__( 'Payment not found.', 'nxt-affiliate' ) );
		}

		NXTAF_Payment_View_Page::render(
			array(
				'page_slug'     => NXTAF_Config::get_payments_page_slug(),
				'page_title'    => __( 'View Payment', 'nxt-affiliate' ),
				'context'       => $context,
				'payment_methods' => NXTAF_Config::get_payment_methods(),
				'admin_notice'  => $this->get_admin_notice(),
			)
		);
	}

	/**
	 * Build a dismissible admin notice from redirect args.
	 *
	 * @return array<string, string>
	 */
	protected function get_admin_notice() {
		$notice = array(
			'type'    => '',
			'message' => '',
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice message from redirect query args.
		if ( ! empty( $_GET['payments-created'] ) ) {
			$payment_count    = isset( $_GET['payment-count'] ) ? absint( wp_unslash( $_GET['payment-count'] ) ) : 0;
			$affiliate_count  = isset( $_GET['affiliate-count'] ) ? absint( wp_unslash( $_GET['affiliate-count'] ) ) : 0;
			$commission_count = isset( $_GET['commission-count'] ) ? absint( wp_unslash( $_GET['commission-count'] ) ) : 0;
			$total_adjustment = isset( $_GET['total-adjustment'] ) ? (float) wp_unslash( $_GET['total-adjustment'] ) : 0.0;
			$total_payable    = isset( $_GET['total-payable'] ) ? (float) wp_unslash( $_GET['total-payable'] ) : 0.0;
			$notice['type']   = 'success';
			$notice['message'] = sprintf(
				/* translators: 1: payments created, 2: affiliates processed, 3: commissions included, 4: total adjustment amount, 5: total payable amount */
				__( 'Draft payments created: %1$d. Affiliates processed: %2$d. Commissions included: %3$d. Adjustments applied: %4$s. Total payable amount: %5$s.', 'nxt-affiliate' ),
				$payment_count,
				$affiliate_count,
				$commission_count,
				number_format_i18n( $total_adjustment, 2 ),
				number_format_i18n( $total_payable, 2 )
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice message from redirect query args.
		if ( ! empty( $_GET['payment-error'] ) ) {
			$notice['type']    = 'error';
			$notice['message'] = sanitize_text_field( wp_unslash( (string) $_GET['payment-error'] ) );
		}

		return $notice;
	}

	/**
	 * Determine whether the current admin screen is the Payments module.
	 *
	 * @return bool
	 */
	protected function is_payments_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection from the admin page query string.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';

		return NXTAF_Config::get_payments_page_slug() === $page;
	}
}
