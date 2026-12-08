<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Coupons admin controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Coupons_Controller
 */
class NXTAF_Coupons_Controller {

	/**
	 * Coupon service.
	 *
	 * @var NXTAF_Coupon_Service
	 */
	protected $coupon_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Coupon_Service $coupon_service Coupon service.
	 * @param NXTAF_Assets         $assets Assets manager.
	 */
	public function __construct( $coupon_service, $assets ) {
		$this->coupon_service = $coupon_service;
		$this->assets         = $assets;
	}

	/**
	 * Register controller hooks.
	 *
	 * @param NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_assets', 20 );
	}

	/**
	 * Enqueue coupon assets only on the Coupons screen.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix = '' ) {
		unset( $hook_suffix );

		if ( ! $this->is_coupons_screen() ) {
			return;
		}

		$this->assets->enqueue_admin_coupons_assets();
	}

	/**
	 * Render the Coupons module page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage coupon mappings.', 'nxt-affiliate' ) );
		}

		$action     = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( (string) $_GET['action'] ) ) : '';
		$mapping_id = isset( $_GET['mapping_id'] ) ? absint( wp_unslash( $_GET['mapping_id'] ) ) : 0;
		$coupon_id  = isset( $_GET['coupon_id'] ) ? absint( wp_unslash( $_GET['coupon_id'] ) ) : 0;

		if ( 'view' === $action && ( $mapping_id > 0 || $coupon_id > 0 ) ) {
			$this->render_view_page( $mapping_id, $coupon_id );
			return;
		}

		if ( 'edit' === $action && ( $mapping_id > 0 || $coupon_id > 0 ) ) {
			$this->render_edit_page( $mapping_id, $coupon_id );
			return;
		}

		$this->render_list_page();
	}

	/**
	 * Render the list page.
	 *
	 * @return void
	 */
	protected function render_list_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list filters do not change state.
		$query_args      = $this->coupon_service->prepare_list_query_args( $_GET );
		$list_data       = $this->coupon_service->get_coupons( $query_args );
		$visible_columns = $this->coupon_service->get_column_preferences( get_current_user_id() );
		$active_tab      = isset( $query_args['tab'] ) ? $query_args['tab'] : 'all';
		$is_unassigned   = 'unassigned' === $active_tab;

		NXTAF_Coupons_Page::render(
			array(
				'page_slug'          => NXTAF_Config::get_coupons_page_slug(),
				'page_title'         => __( 'Coupons', 'nxt-affiliate' ),
				'active_tab'         => $active_tab,
				'is_unassigned_view' => $is_unassigned,
				'tabs'               => NXTAF_Config::get_coupon_tabs(),
				'status_counts'      => $this->coupon_service->count_mappings_by_status(),
				'filters'            => $query_args,
				'columns'            => NXTAF_Config::get_coupon_columns(),
				'visible_columns'    => $visible_columns,
				'bulk_actions'       => NXTAF_Config::get_coupon_bulk_actions(),
				'mapping_statuses'   => NXTAF_Config::get_coupon_mapping_statuses(),
				'coupon_statuses'    => NXTAF_Config::get_coupon_status_snapshots(),
				'affiliate_options'  => $this->coupon_service->get_filter_affiliate_options(),
				'discount_types'     => $this->coupon_service->get_discount_type_options(),
				'expiry_states'      => NXTAF_Config::get_coupon_expiry_states(),
				'dependency_notice'  => $this->coupon_service->get_woocommerce_notice(),
				'woo_available'      => $this->coupon_service->is_woocommerce_available(),
				'list'               => $list_data,
			)
		);
	}

	/**
	 * Render the mapping view page.
	 *
	 * @param int $mapping_id Mapping ID.
	 * @param int $coupon_id Coupon ID.
	 * @return void
	 */
	protected function render_view_page( $mapping_id, $coupon_id ) {
		$context = $this->coupon_service->get_mapping_context( $mapping_id, $coupon_id );

		if ( empty( $context ) ) {
			wp_die( esc_html__( 'Coupon mapping not found.', 'nxt-affiliate' ) );
		}

		NXTAF_Coupon_Mapping_View_Page::render(
			array(
				'page_slug'         => NXTAF_Config::get_coupons_page_slug(),
				'page_title'        => __( 'View Coupon Mapping', 'nxt-affiliate' ),
				'context'           => $context,
				'dependency_notice' => $this->coupon_service->get_woocommerce_notice(),
			)
		);
	}

	/**
	 * Render the edit page.
	 *
	 * @param int $mapping_id Mapping ID.
	 * @param int $coupon_id Coupon ID.
	 * @return void
	 */
	protected function render_edit_page( $mapping_id, $coupon_id ) {
		$context = $this->coupon_service->get_mapping_context( $mapping_id, $coupon_id );

		if ( empty( $context ) ) {
			wp_die( esc_html__( 'Coupon mapping not found.', 'nxt-affiliate' ) );
		}

		$form_values = $this->extract_form_values( $context );
		$form_errors = array();
		$updated     = false;

		if ( $this->is_edit_submission( $mapping_id, $coupon_id ) ) {
			$result = $this->handle_edit_submission( $mapping_id, $coupon_id );

			if ( NXTAF_Response::is_success( $result ) ) {
				$redirect_mapping_id = isset( $result['data']['mapping_id'] ) ? absint( $result['data']['mapping_id'] ) : 0;
				$redirect_coupon_id  = isset( $result['data']['coupon_id'] ) ? absint( $result['data']['coupon_id'] ) : 0;
				$redirect_args       = array(
					'page'    => NXTAF_Config::get_coupons_page_slug(),
					'action'  => 'edit',
					'updated' => 1,
				);

				if ( $redirect_mapping_id > 0 ) {
					$redirect_args['mapping_id'] = $redirect_mapping_id;
				} else {
					$redirect_args['coupon_id'] = $redirect_coupon_id > 0 ? $redirect_coupon_id : $coupon_id;
				}

				wp_safe_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) );
				exit;
			}

			$form_errors = isset( $result['errors'] ) ? $result['errors'] : array();

			if ( ! empty( $result['message'] ) && ! isset( $form_errors['form'] ) ) {
				$form_errors['form'] = $result['message'];
			}

			$form_values = isset( $result['data']['values'] ) && is_array( $result['data']['values'] )
				? $result['data']['values']
				: $form_values;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query arg used for a post-save notice only.
		if ( isset( $_GET['updated'] ) && absint( $_GET['updated'] ) ) {
			$updated = true;
		}

		NXTAF_Coupon_Mapping_Edit_Page::render(
			array(
				'page_slug'         => NXTAF_Config::get_coupons_page_slug(),
				'page_title'        => __( 'Edit Coupon Assignment', 'nxt-affiliate' ),
				'context'           => $context,
				'values'            => $form_values,
				'errors'            => $form_errors,
				'updated'           => $updated,
				'dependency_notice' => $this->coupon_service->get_woocommerce_notice(),
				'affiliate_options' => $this->coupon_service->get_assignment_affiliate_options(
					isset( $form_values['affiliate_id'] ) ? absint( $form_values['affiliate_id'] ) : 0
				),
				'mapping_statuses'  => NXTAF_Config::get_coupon_editable_mapping_statuses(),
			)
		);
	}

	/**
	 * Handle an edit submission.
	 *
	 * @param int $mapping_id Mapping ID.
	 * @param int $coupon_id Coupon ID.
	 * @return array<string, mixed>
	 */
	protected function handle_edit_submission( $mapping_id, $coupon_id ) {
		check_admin_referer( 'nxtaf_save_coupon_mapping', 'nxtaf_coupon_nonce' );

		$form_action = isset( $_POST['nxtaf_coupon_form_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['nxtaf_coupon_form_action'] ) ) : 'save';
		$coupon_id   = isset( $_POST['coupon_id'] ) ? absint( wp_unslash( $_POST['coupon_id'] ) ) : $coupon_id;

		if ( 'unassign' === $form_action && $mapping_id > 0 ) {
			return $this->coupon_service->unassign_affiliate( $mapping_id );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nested array is sanitized in the coupon service validator.
		$raw_input = isset( $_POST['nxtaf_coupon_mapping'] ) && is_array( $_POST['nxtaf_coupon_mapping'] )
			? wp_unslash( $_POST['nxtaf_coupon_mapping'] )
			: array();

		return $this->coupon_service->save_mapping_from_form( $mapping_id, $coupon_id, $raw_input, get_current_user_id() );
	}

	/**
	 * Determine whether the current request is an edit submission.
	 *
	 * @param int $mapping_id Mapping ID.
	 * @param int $coupon_id Coupon ID.
	 * @return bool
	 */
	protected function is_edit_submission( $mapping_id, $coupon_id ) {
		$request_method = isset( $_SERVER['REQUEST_METHOD'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
			: 'GET';

		if ( 'POST' !== strtoupper( $request_method ) ) {
			return false;
		}

		$nonce = isset( $_POST['nxtaf_coupon_nonce'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['nxtaf_coupon_nonce'] ) )
			: '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'nxtaf_save_coupon_mapping' ) ) {
			return false;
		}

		$post_mapping_id = isset( $_POST['mapping_id'] ) ? absint( wp_unslash( $_POST['mapping_id'] ) ) : 0;
		$post_coupon_id  = isset( $_POST['coupon_id'] ) ? absint( wp_unslash( $_POST['coupon_id'] ) ) : 0;
		$form_action     = isset( $_POST['nxtaf_coupon_form_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['nxtaf_coupon_form_action'] ) ) : '';

		if ( ! in_array( $form_action, array( 'save', 'unassign' ), true ) ) {
			return false;
		}

		if ( $mapping_id > 0 ) {
			return $post_mapping_id === $mapping_id;
		}

		return $coupon_id > 0 && $post_coupon_id === $coupon_id;
	}

	/**
	 * Extract editable form values from a mapping context.
	 *
	 * @param array $context Mapping context.
	 * @return array<string, mixed>
	 */
	protected function extract_form_values( $context ) {
		$mapping          = isset( $context['mapping'] ) && is_array( $context['mapping'] ) ? $context['mapping'] : array();
		$editable_statuses = NXTAF_Config::get_coupon_editable_mapping_statuses();
		$mapping_status    = isset( $mapping['mapping_status'] ) ? sanitize_key( (string) $mapping['mapping_status'] ) : 'active';

		if ( ! isset( $editable_statuses[ $mapping_status ] ) ) {
			$mapping_status = 'inactive';
		}

		return array(
			'affiliate_id'   => isset( $mapping['affiliate_id'] ) ? absint( $mapping['affiliate_id'] ) : 0,
			'mapping_status' => $mapping_status,
			'notes'          => isset( $mapping['notes'] ) ? $mapping['notes'] : '',
		);
	}

	/**
	 * Determine whether the current admin screen is the Coupons module.
	 *
	 * @return bool
	 */
	protected function is_coupons_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection from the admin page query string.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';

		return NXTAF_Config::get_coupons_page_slug() === $page;
	}
}
