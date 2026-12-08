<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Affiliates admin controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliates_Controller
 */
class NXTAF_Affiliates_Controller {

	/**
	 * Affiliate service.
	 *
	 * @var NXTAF_Affiliate_Service
	 */
	protected $affiliate_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Affiliate_Service $affiliate_service Affiliate service.
	 * @param NXTAF_Assets            $assets Assets manager.
	 */
	public function __construct( $affiliate_service, $assets ) {
		$this->affiliate_service = $affiliate_service;
		$this->assets            = $assets;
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
	 * Enqueue affiliates assets only on the affiliates screen.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix = '' ) {
		unset( $hook_suffix );

		if ( ! $this->is_affiliates_screen() ) {
			return;
		}

		$this->assets->enqueue_admin_affiliates_assets();
	}

	/**
	 * Render the Affiliates module page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage affiliates.', 'nxt-affiliate' ) );
		}

		$action       = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( (string) $_GET['action'] ) ) : '';
		$affiliate_id = isset( $_GET['affiliate_id'] ) ? absint( wp_unslash( $_GET['affiliate_id'] ) ) : 0;

		if ( 'view' === $action && $affiliate_id > 0 ) {
			$this->render_view_page( $affiliate_id );
			return;
		}

		if ( 'edit' === $action && $affiliate_id > 0 ) {
			$this->render_edit_page( $affiliate_id );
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
		$query_args      = $this->affiliate_service->prepare_list_query_args( $_GET );
		$list_data       = $this->affiliate_service->get_affiliates( $query_args );
		$visible_columns = $this->affiliate_service->get_column_preferences( get_current_user_id() );
		$active_status   = isset( $query_args['affiliate_status'] ) ? $query_args['affiliate_status'] : 'all';
		$is_trash_view   = 'trash' === $active_status;

		NXTAF_Affiliates_Page::render(
			array(
				'page_slug'           => NXTAF_Config::get_affiliates_page_slug(),
				'page_title'          => __( 'Affiliates', 'nxt-affiliate' ),
				'statuses'            => NXTAF_Config::get_affiliate_statuses(),
				'status_counts'       => $this->affiliate_service->count_affiliates_by_status(),
				'active_status'       => $active_status,
				'is_trash_view'       => $is_trash_view,
				'filters'             => $query_args,
				'columns'             => NXTAF_Config::get_affiliate_columns(),
				'visible_columns'     => $visible_columns,
				'bulk_actions'        => $this->get_bulk_actions_for_view( $is_trash_view ),
				'portal_statuses'     => NXTAF_Config::get_portal_statuses(),
				'source_types'        => NXTAF_Config::get_affiliate_source_types(),
				'linked_user_options' => array(
					''         => __( 'Any linked user', 'nxt-affiliate' ),
					'linked'   => __( 'Linked user', 'nxt-affiliate' ),
					'unlinked' => __( 'No linked user', 'nxt-affiliate' ),
				),
				'list'                => $list_data,
			)
		);
	}

	/**
	 * Render the affiliate view page.
	 *
	 * @param int $affiliate_id Affiliate ID.
	 * @return void
	 */
	protected function render_view_page( $affiliate_id ) {
		$affiliate = $this->affiliate_service->get_affiliate( $affiliate_id );

		if ( empty( $affiliate ) ) {
			wp_die( esc_html__( 'Affiliate not found.', 'nxt-affiliate' ) );
		}

		NXTAF_Affiliate_View_Page::render(
			array(
				'page_slug'  => NXTAF_Config::get_affiliates_page_slug(),
				'page_title' => __( 'View Affiliate', 'nxt-affiliate' ),
				'affiliate'  => $affiliate,
			)
		);
	}

	/**
	 * Render the affiliate edit page.
	 *
	 * @param int $affiliate_id Affiliate ID.
	 * @return void
	 */
	protected function render_edit_page( $affiliate_id ) {
		$affiliate = $this->affiliate_service->get_affiliate( $affiliate_id );

		if ( empty( $affiliate ) ) {
			wp_die( esc_html__( 'Affiliate not found.', 'nxt-affiliate' ) );
		}

		$form_values = $this->extract_edit_form_values( $affiliate );
		$form_errors = array();

		if ( $this->is_edit_submission( $affiliate_id ) ) {
			$result = $this->handle_edit_submission( $affiliate_id );

			if ( NXTAF_Response::is_success( $result ) ) {
				$redirect_url = add_query_arg(
					array(
						'page'         => NXTAF_Config::get_affiliates_page_slug(),
						'action'       => 'edit',
						'affiliate_id' => $affiliate_id,
						'updated'      => 1,
					),
					admin_url( 'admin.php' )
				);

				wp_safe_redirect( $redirect_url );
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

		NXTAF_Affiliate_Edit_Page::render(
			array(
				'page_slug'       => NXTAF_Config::get_affiliates_page_slug(),
				'page_title'      => __( 'Edit Affiliate', 'nxt-affiliate' ),
				'affiliate'       => $affiliate,
				'values'          => $form_values,
				'errors'          => $form_errors,
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query arg used for a post-save success notice only.
				'updated'         => isset( $_GET['updated'] ) && absint( $_GET['updated'] ),
				'statuses'        => NXTAF_Config::get_affiliate_statuses(),
				'portal_statuses' => NXTAF_Config::get_portal_statuses(),
			)
		);
	}

	/**
	 * Handle an edit submission.
	 *
	 * @param int $affiliate_id Affiliate ID.
	 * @return array<string, mixed>
	 */
	protected function handle_edit_submission( $affiliate_id ) {
		check_admin_referer( 'nxtaf_save_affiliate', 'nxtaf_affiliate_nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nested array is sanitized in the service validator.
		$raw_input = isset( $_POST['nxtaf_affiliate'] ) && is_array( $_POST['nxtaf_affiliate'] )
			? wp_unslash( $_POST['nxtaf_affiliate'] )
			: array();

		return $this->affiliate_service->update_affiliate( $affiliate_id, $raw_input );
	}

	/**
	 * Determine whether the current request is an edit submission.
	 *
	 * @param int $affiliate_id Affiliate ID.
	 * @return bool
	 */
	protected function is_edit_submission( $affiliate_id ) {
		$request_method = isset( $_SERVER['REQUEST_METHOD'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
			: 'GET';

		if ( 'POST' !== strtoupper( $request_method ) ) {
			return false;
		}

		$nonce = isset( $_POST['nxtaf_affiliate_nonce'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['nxtaf_affiliate_nonce'] ) )
			: '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'nxtaf_save_affiliate' ) ) {
			return false;
		}

		$post_affiliate_id = isset( $_POST['affiliate_id'] ) ? absint( wp_unslash( $_POST['affiliate_id'] ) ) : 0;
		$form_action       = isset( $_POST['nxtaf_affiliate_form_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['nxtaf_affiliate_form_action'] ) ) : '';

		return 'save' === $form_action && $post_affiliate_id === $affiliate_id;
	}

	/**
	 * Extract editable values from an affiliate record.
	 *
	 * @param array $affiliate Affiliate data.
	 * @return array<string, mixed>
	 */
	protected function extract_edit_form_values( $affiliate ) {
		return array(
			'full_name'           => isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : '',
			'email'               => isset( $affiliate['email'] ) ? $affiliate['email'] : '',
			'username'            => isset( $affiliate['username'] ) ? $affiliate['username'] : '',
			'website_profile_url' => isset( $affiliate['website_profile_url'] ) ? $affiliate['website_profile_url'] : '',
			'phone_number'        => isset( $affiliate['phone_number'] ) ? $affiliate['phone_number'] : '',
			'whatsapp_number'     => isset( $affiliate['whatsapp_number'] ) ? $affiliate['whatsapp_number'] : '',
			'address_line_1'      => isset( $affiliate['address_line_1'] ) ? $affiliate['address_line_1'] : '',
			'address_line_2'      => isset( $affiliate['address_line_2'] ) ? $affiliate['address_line_2'] : '',
			'town_city'           => isset( $affiliate['town_city'] ) ? $affiliate['town_city'] : '',
			'state_county'        => isset( $affiliate['state_county'] ) ? $affiliate['state_county'] : '',
			'country_region'      => isset( $affiliate['country_region'] ) ? $affiliate['country_region'] : '',
			'postcode_zip'        => isset( $affiliate['postcode_zip'] ) ? $affiliate['postcode_zip'] : '',
			'referral_code'       => isset( $affiliate['referral_code'] ) ? $affiliate['referral_code'] : '',
			'affiliate_status'    => isset( $affiliate['affiliate_status'] ) ? $affiliate['affiliate_status'] : 'active',
			'portal_status'       => isset( $affiliate['portal_status'] ) ? $affiliate['portal_status'] : 'pending',
			'notes'               => isset( $affiliate['notes'] ) ? $affiliate['notes'] : '',
		);
	}

	/**
	 * Determine whether the current admin screen is the Affiliates module.
	 *
	 * @return bool
	 */
	protected function is_affiliates_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection from the admin page query string.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';

		return NXTAF_Config::get_affiliates_page_slug() === $page;
	}

	/**
	 * Get the bulk actions available for the current view.
	 *
	 * @param bool $is_trash_view Whether the Trash tab is active.
	 * @return array<string, string>
	 */
	protected function get_bulk_actions_for_view( $is_trash_view ) {
		$all_actions = NXTAF_Config::get_affiliate_bulk_actions();

		if ( $is_trash_view ) {
			return array_intersect_key(
				$all_actions,
				array_flip(
					array(
						'restore',
						'delete_permanently',
					)
				)
			);
		}

		return array_intersect_key(
			$all_actions,
			array_flip(
				array(
					'activate',
					'inactivate',
					'suspend',
					'block',
					'enable_portal',
					'disable_portal',
					'move_to_trash',
				)
			)
		);
	}
}
