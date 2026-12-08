<?php
/**
 * Affiliate portal business logic.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliate_Portal_Service
 */
class NXTAF_Affiliate_Portal_Service {


	/**
	 * Portal DAO.
	 *
	 * @var NXTAF_Affiliate_Portal_DAO
	 */
	protected $portal_dao;

	/**
	 * Portal validator.
	 *
	 * @var NXTAF_Affiliate_Portal_Validator
	 */
	protected $validator;

	/**
	 * Affiliate service.
	 *
	 * @var NXTAF_Affiliate_Service
	 */
	protected $affiliate_service;

	/**
	 * Applications DAO.
	 *
	 * @var NXTAF_Application_DAO
	 */
	protected $application_dao;

	/**
	 * Identity resolver.
	 *
	 * @var NXTAF_Affiliate_Identity_Resolver
	 */
	protected $identity_resolver;

	/**
	 * Coupon service.
	 *
	 * @var NXTAF_Coupon_Service
	 */
	protected $coupon_service;

	/**
	 * Affiliates DAO.
	 *
	 * @var NXTAF_Affiliate_DAO
	 */
	protected $affiliate_dao;

	/**
	 * Portal page size.
	 *
	 * @var int
	 */
	protected $per_page = 10;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Affiliate_Portal_DAO        $portal_dao        Portal DAO.
	 * @param NXTAF_Affiliate_Portal_Validator  $validator         Portal validator.
	 * @param NXTAF_Affiliate_Service           $affiliate_service Affiliate service.
	 * @param NXTAF_Application_DAO             $application_dao   Applications DAO.
	 * @param NXTAF_Affiliate_Identity_Resolver $identity_resolver Identity resolver.
	 * @param NXTAF_Coupon_Service              $coupon_service    Coupon service.
	 * @param NXTAF_Affiliate_DAO               $affiliate_dao     Affiliates DAO.
	 */
	public function __construct( $portal_dao, $validator, $affiliate_service, $application_dao, $identity_resolver, $coupon_service, $affiliate_dao ) {
		$this->portal_dao        = $portal_dao;
		$this->validator         = $validator;
		$this->affiliate_service = $affiliate_service;
		$this->application_dao   = $application_dao;
		$this->identity_resolver = $identity_resolver;
		$this->coupon_service    = $coupon_service;
		$this->affiliate_dao     = $affiliate_dao;
	}

	/**
	 * Get the full portal context for the current request.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function get_portal_context( $raw_input ) {
		$request        = $this->validator->validate_request_args( $raw_input );
		$access_context = $this->resolve_access_context();
		$context        = array(
			'active_tab'     => $request['tab'],
			'tabs'           => $this->get_portal_tabs(),
			'access_state'   => isset( $access_context['state'] ) ? $access_context['state'] : 'unavailable',
			'access_title'   => isset( $access_context['title'] ) ? $access_context['title'] : '',
			'access_message' => isset( $access_context['message'] ) ? $access_context['message'] : '',
			'action_label'   => isset( $access_context['action_label'] ) ? $access_context['action_label'] : '',
			'action_url'     => isset( $access_context['action_url'] ) ? $access_context['action_url'] : '',
			'affiliate'      => array(),
			'tab_data'       => array(),
			'request'        => $request,
		);

		if ( 'granted' !== $context['access_state'] ) {
			return $context;
		}

		$affiliate                 = isset( $access_context['affiliate'] ) && is_array( $access_context['affiliate'] ) ? $access_context['affiliate'] : array();
		$affiliate_id              = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;
		$currency_options          = $this->get_currency_filter_options( $affiliate_id );
		$request['currency']       = $this->resolve_currency_selection(
			isset( $request['currency'] ) ? $request['currency'] : '',
			$currency_options
		);
		$request['payment_status'] = $this->normalize_frontend_payment_status(
			isset( $request['payment_status'] ) ? $request['payment_status'] : 'all'
		);
		$context['affiliate']      = $this->prepare_affiliate_identity( $affiliate );
		$context['request']        = $request;

		switch ( $request['tab'] ) {
			case 'commissions':
				$context['tab_data'] = $this->get_commissions_data( $affiliate, $request, $currency_options );
				break;

			case 'payments':
				$context['tab_data'] = $this->get_payments_data( $affiliate, $request, $currency_options );
				break;

			case 'coupons':
				$context['tab_data'] = $this->get_coupons_data( $affiliate, $request, $currency_options );
				break;

			case 'profile':
				$context['tab_data'] = $this->get_profile_data( $affiliate );
				break;

			case 'overview':
			default:
				$context['tab_data'] = $this->get_overview_data( $affiliate, $request, $currency_options );
				break;
		}

		return (array) apply_filters( 'nxtaf_portal_context', $context, $affiliate, $request, $this );
	}

	/**
	 * Save payment preferences for the current affiliate.
	 *
	 * @param  array $raw_input Raw submitted values.
	 * @return array<string, mixed>
	 */
	public function save_payment_preferences( $raw_input ) {
		$access_context = $this->resolve_access_context();

		if ( 'granted' !== ( isset( $access_context['state'] ) ? $access_context['state'] : '' ) ) {
			return NXTAF_Response::error( __( 'You are not allowed to update payment preferences.', 'nxt-affiliate' ) );
		}

		$validation = $this->validator->validate_payment_preferences( $raw_input, $this->get_payment_preference_methods() );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$affiliate    = isset( $access_context['affiliate'] ) && is_array( $access_context['affiliate'] ) ? $access_context['affiliate'] : array();
		$affiliate_id = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;

		if ( $affiliate_id < 1 ) {
			return NXTAF_Response::error( __( 'Affiliate account not found.', 'nxt-affiliate' ) );
		}

		$payload               = isset( $validation['data']['values'] ) && is_array( $validation['data']['values'] ) ? $validation['data']['values'] : array();
		$payload['updated_at'] = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$updated               = $this->affiliate_dao->update_affiliate( $affiliate_id, $payload );

		if ( ! $updated ) {
			return NXTAF_Response::error(
				__( 'Payment preferences could not be saved right now.', 'nxt-affiliate' ),
				array(),
				array(
					'values' => $payload,
				)
			);
		}

		$this->identity_resolver->clear_cache();

		return NXTAF_Response::success(
			__( 'Payment preferences saved.', 'nxt-affiliate' ),
			array(
				'values' => $payload,
			)
		);
	}

	/**
	 * Get the tab list for the frontend portal.
	 *
	 * @return array<string, string>
	 */
	public function get_portal_tabs() {
		$tabs = array(
			'overview'    => __( 'Overview', 'nxt-affiliate' ),
			'commissions' => __( 'Commissions', 'nxt-affiliate' ),
			'payments'    => __( 'Payments', 'nxt-affiliate' ),
			'coupons'     => __( 'Coupons', 'nxt-affiliate' ),
			'profile'     => __( 'Profile', 'nxt-affiliate' ),
		);

		return (array) apply_filters( 'nxtaf_portal_tabs', $tabs, $this );
	}

	/**
	 * Resolve access state for the current frontend visitor.
	 *
	 * @return array<string, mixed>
	 */
	protected function resolve_access_context() {
		if ( ! is_user_logged_in() ) {
			return array(
				'state'        => 'login_required',
				'title'        => __( 'Login Required', 'nxt-affiliate' ),
				'message'      => __( 'Please log in to access your affiliate dashboard.', 'nxt-affiliate' ),
				'action_label' => __( 'Log In', 'nxt-affiliate' ),
				'action_url'   => NXTAF_Config::get_login_button_url( $this->get_current_frontend_url() ),
			);
		}

		$current_user = wp_get_current_user();
		$user_id      = isset( $current_user->ID ) ? absint( $current_user->ID ) : 0;
		$email        = isset( $current_user->user_email ) ? sanitize_email( (string) $current_user->user_email ) : '';
		$affiliate    = $this->identity_resolver->get_affiliate_by_wp_user_id( $user_id, true );

		if ( empty( $affiliate ) && '' !== $email ) {
			$affiliate = $this->identity_resolver->get_affiliate_by_email( $email, true );

			if ( ! empty( $affiliate ) ) {
				$affiliate = $this->affiliate_service->maybe_link_affiliate_to_wp_user( $affiliate, $user_id, $email );
			}
		}

		if ( empty( $affiliate ) ) {
			return $this->build_application_access_context( $email );
		}

		$affiliate = $this->affiliate_service->get_affiliate( isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0 );

		if ( empty( $affiliate ) ) {
			return $this->build_application_access_context( $email );
		}

		if ( $this->identity_resolver->is_affiliate_trashed( $affiliate ) ) {
			return array(
				'state'   => 'affiliate_unavailable',
				'title'   => __( 'Portal Unavailable', 'nxt-affiliate' ),
				'message' => __( 'This affiliate account is currently unavailable.', 'nxt-affiliate' ),
			);
		}

		if ( $this->identity_resolver->is_affiliate_pending_setup( $affiliate ) ) {
			return array(
				'state'   => 'pending_setup',
				'title'   => __( 'Account Setup In Progress', 'nxt-affiliate' ),
				'message' => __( 'Your affiliate account is being prepared. Please check back soon.', 'nxt-affiliate' ),
			);
		}

		if ( $this->identity_resolver->is_affiliate_inactive( $affiliate ) ) {
			return array(
				'state'   => 'inactive',
				'title'   => __( 'Affiliate Account Inactive', 'nxt-affiliate' ),
				'message' => __( 'Your affiliate account is inactive right now. Please contact the site administrator for help.', 'nxt-affiliate' ),
			);
		}

		if ( $this->identity_resolver->is_affiliate_suspended( $affiliate ) ) {
			return array(
				'state'   => 'suspended',
				'title'   => __( 'Affiliate Account Suspended', 'nxt-affiliate' ),
				'message' => __( 'Your affiliate account is suspended. Please contact the site administrator for more information.', 'nxt-affiliate' ),
			);
		}

		if ( $this->identity_resolver->is_affiliate_blocked( $affiliate ) ) {
			return array(
				'state'   => 'blocked',
				'title'   => __( 'Affiliate Account Blocked', 'nxt-affiliate' ),
				'message' => __( 'Your affiliate account is blocked. Please contact the site administrator if you believe this is incorrect.', 'nxt-affiliate' ),
			);
		}

		$portal_status = isset( $affiliate['portal_status'] ) ? (string) $affiliate['portal_status'] : '';

		if ( 'pending' === $portal_status ) {
			return array(
				'state'   => 'portal_pending',
				'title'   => __( 'Portal Access Pending', 'nxt-affiliate' ),
				'message' => __( 'Portal access is not enabled yet for your affiliate account.', 'nxt-affiliate' ),
			);
		}

		if ( 'disabled' === $portal_status ) {
			return array(
				'state'   => 'portal_disabled',
				'title'   => __( 'Portal Disabled', 'nxt-affiliate' ),
				'message' => __( 'Portal access is disabled for your affiliate account. Please contact the site administrator.', 'nxt-affiliate' ),
			);
		}

		return array(
			'state'     => 'granted',
			'title'     => __( 'Affiliate Dashboard', 'nxt-affiliate' ),
			'message'   => '',
			'affiliate' => $affiliate,
		);
	}

	/**
	 * Build the access context when no affiliate profile is found.
	 *
	 * @param  string $email Current user email.
	 * @return array<string, mixed>
	 */
	protected function build_application_access_context( $email ) {
		$application = '' !== $email ? $this->application_dao->get_application_by_email( $email ) : null;

		if ( ! empty( $application ) ) {
			$status = isset( $application['status'] ) ? (string) $application['status'] : '';

			if ( in_array( $status, array( 'pending', 'pending_info' ), true ) ) {
				return array(
					'state'   => 'application_pending',
					'title'   => __( 'Application Under Review', 'nxt-affiliate' ),
					'message' => sprintf(
					/* translators: %s: application status label */
						__( 'Your affiliate application is currently %s.', 'nxt-affiliate' ),
						NXTAF_Config::get_status_label( $status )
					),
				);
			}

			if ( in_array( $status, array( 'rejected', 'blocked' ), true ) ) {
				return array(
					'state'   => 'application_restricted',
					'title'   => __( 'Application Restricted', 'nxt-affiliate' ),
					'message' => sprintf(
					/* translators: %s: application status label */
						__( 'Your affiliate application status is %s.', 'nxt-affiliate' ),
						NXTAF_Config::get_status_label( $status )
					),
				);
			}

			if ( 'approved' === $status ) {
				return array(
					'state'   => 'affiliate_pending_creation',
					'title'   => __( 'Affiliate Account Pending', 'nxt-affiliate' ),
					'message' => __( 'Your affiliate application was approved, but your portal access is not ready yet.', 'nxt-affiliate' ),
				);
			}
		}

		return array(
			'state'   => 'no_affiliate',
			'title'   => __( 'Affiliate Account Not Found', 'nxt-affiliate' ),
			'message' => __( 'We could not find an affiliate account for your login. If you have not applied yet, please use the affiliate registration form on this site.', 'nxt-affiliate' ),
		);
	}

	/**
	 * Build the Overview tab data.
	 *
	 * @param  array    $affiliate        Affiliate row.
	 * @param  array    $request          Sanitized request values.
	 * @param  string[] $currency_options Available currency filter options.
	 * @return array<string, mixed>
	 */
	protected function get_overview_data( $affiliate, $request, $currency_options ) {
		$affiliate_id       = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;
		$current_currency   = isset( $request['currency'] ) ? (string) $request['currency'] : '';
		$commission_summary = $this->portal_dao->get_commission_summary( $affiliate_id, $current_currency );
		$payment_summary    = $this->portal_dao->get_payment_summary( $affiliate_id, $current_currency );
		$active_coupons     = $this->portal_dao->get_active_coupon_count( $affiliate_id );
		$in_progress_amount = (float) $payment_summary['draft_amount_total'] + (float) $payment_summary['hold_amount_total'] + (float) $payment_summary['processing_amount_total'];
		$in_progress_count  = (int) $payment_summary['draft_count'] + (int) $payment_summary['hold_count'] + (int) $payment_summary['processing_count'];

		return $this->add_currency_filter_data(
			array(
				'cards' => array(
					$this->build_card(
						__( 'Current Commission', 'nxt-affiliate' ),
						$this->format_money( (float) $commission_summary['pending_amount_total'], $current_currency ),
						$this->format_count_label( (int) $commission_summary['pending_count'], __( 'pending commission', 'nxt-affiliate' ), __( 'pending commissions', 'nxt-affiliate' ) ),
						'info'
					),
					$this->build_card(
						__( 'Approved Commission', 'nxt-affiliate' ),
						$this->format_money( (float) $commission_summary['approved_amount_total'], $current_currency ),
						$this->format_count_label( (int) $commission_summary['approved_count'], __( 'approved commission', 'nxt-affiliate' ), __( 'approved commissions', 'nxt-affiliate' ) ),
						'success'
					),
					$this->build_card(
						__( 'Paid Commission', 'nxt-affiliate' ),
						$this->format_money( (float) $commission_summary['paid_amount_total'], $current_currency ),
						$this->format_count_label( (int) $commission_summary['paid_count'], __( 'paid commission', 'nxt-affiliate' ), __( 'paid commissions', 'nxt-affiliate' ) ),
						'success'
					),
					$this->build_card(
						__( 'Total Paid Out', 'nxt-affiliate' ),
						$this->format_money( (float) $payment_summary['paid_amount_total'], $current_currency ),
						$this->format_count_label( (int) $payment_summary['paid_count'], __( 'paid payout', 'nxt-affiliate' ), __( 'paid payouts', 'nxt-affiliate' ) ),
						'success'
					),
					$this->build_card(
						__( 'Active Coupons', 'nxt-affiliate' ),
						number_format_i18n( $active_coupons ),
						$this->format_count_label( $active_coupons, __( 'active coupon', 'nxt-affiliate' ), __( 'active coupons', 'nxt-affiliate' ) ),
						'success'
					),
					$this->build_card(
						__( 'In-Progress Payouts', 'nxt-affiliate' ),
						$this->format_money( $in_progress_amount, $current_currency ),
						$this->format_count_label( $in_progress_count, __( 'open payout batch', 'nxt-affiliate' ), __( 'open payout batches', 'nxt-affiliate' ) ),
						'warning'
					),
				),
			),
			$currency_options,
			$current_currency
		);
	}

	/**
	 * Build the Commissions tab data.
	 *
	 * @param  array    $affiliate        Affiliate row.
	 * @param  array    $request          Sanitized request values.
	 * @param  string[] $currency_options Available currency filter options.
	 * @return array<string, mixed>
	 */
	protected function get_commissions_data( $affiliate, $request, $currency_options ) {
		$affiliate_id       = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;
		$current_currency   = isset( $request['currency'] ) ? (string) $request['currency'] : '';
		$commission_summary = $this->portal_dao->get_commission_summary( $affiliate_id, $current_currency );
		$commission_list    = $this->portal_dao->get_commissions_by_affiliate(
			$affiliate_id,
			array(
				'status'   => isset( $request['commission_status'] ) ? $request['commission_status'] : 'all',
				'currency' => $current_currency,
				'paged'    => isset( $request['paged'] ) ? $request['paged'] : 1,
				'per_page' => $this->per_page,
			)
		);

		return $this->add_currency_filter_data(
			array(
				'cards'             => array(
					$this->build_card(
						__( 'Original Commission', 'nxt-affiliate' ),
						$this->format_money( (float) $commission_summary['original_amount_total'], $current_currency ),
						$this->format_count_label( (int) $commission_summary['total_count'], __( 'commission record', 'nxt-affiliate' ), __( 'commission records', 'nxt-affiliate' ) ),
						'info'
					),
					$this->build_card(
						__( 'Current Commission', 'nxt-affiliate' ),
						$this->format_money( (float) $commission_summary['current_amount_total'], $current_currency ),
						$this->format_count_label( (int) $commission_summary['total_count'], __( 'commission record', 'nxt-affiliate' ), __( 'commission records', 'nxt-affiliate' ) ),
						'info'
					),
					$this->build_card(
						__( 'Approved Commission', 'nxt-affiliate' ),
						$this->format_money( (float) $commission_summary['approved_amount_total'], $current_currency ),
						$this->format_count_label( (int) $commission_summary['approved_count'], __( 'approved commission', 'nxt-affiliate' ), __( 'approved commissions', 'nxt-affiliate' ) ),
						'success'
					),
					$this->build_card(
						__( 'Paid Commission', 'nxt-affiliate' ),
						$this->format_money( (float) $commission_summary['paid_amount_total'], $current_currency ),
						$this->format_count_label( (int) $commission_summary['paid_count'], __( 'paid commission', 'nxt-affiliate' ), __( 'paid commissions', 'nxt-affiliate' ) ),
						'success'
					),
					$this->build_card(
						__( 'Invalidated Amount', 'nxt-affiliate' ),
						$this->format_money( (float) $commission_summary['invalidated_amount_total'], $current_currency ),
						$this->format_count_label( (int) $commission_summary['invalidated_count'], __( 'invalidated commission', 'nxt-affiliate' ), __( 'invalidated commissions', 'nxt-affiliate' ) ),
						'danger'
					),
				),
				'status_field_name' => 'nxtaf_commission_status',
				'status_options'    => NXTAF_Config::get_commission_tabs(),
				'current_status'    => isset( $request['commission_status'] ) ? $request['commission_status'] : 'all',
				'rows'              => $this->map_commission_rows( isset( $commission_list['items'] ) ? $commission_list['items'] : array() ),
				'pagination'        => $this->build_pagination( $commission_list ),
			),
			$currency_options,
			$current_currency
		);
	}

	/**
	 * Build the Payments tab data.
	 *
	 * @param  array    $affiliate        Affiliate row.
	 * @param  array    $request          Sanitized request values.
	 * @param  string[] $currency_options Available currency filter options.
	 * @return array<string, mixed>
	 */
	protected function get_payments_data( $affiliate, $request, $currency_options ) {
		$affiliate_id     = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;
		$current_currency = isset( $request['currency'] ) ? (string) $request['currency'] : '';
		$payment_summary  = $this->portal_dao->get_payment_summary( $affiliate_id, $current_currency );
		$status_options   = $this->get_frontend_payment_status_options();
		$current_status   = $this->normalize_frontend_payment_status( isset( $request['payment_status'] ) ? $request['payment_status'] : 'all' );

		$payment_list = $this->portal_dao->get_payments_by_affiliate(
			$affiliate_id,
			array(
				'status'        => $current_status,
				'currency'      => $current_currency,
				'exclude_draft' => true,
				'paged'         => isset( $request['paged'] ) ? $request['paged'] : 1,
				'per_page'      => $this->per_page,
			)
		);

		return $this->add_currency_filter_data(
			array(
				'cards'             => array(
					$this->build_card(
						__( 'Hold Payouts', 'nxt-affiliate' ),
						$this->format_money( (float) $payment_summary['hold_amount_total'], $current_currency ),
						$this->format_count_label( (int) $payment_summary['hold_count'], __( 'held payout', 'nxt-affiliate' ), __( 'held payouts', 'nxt-affiliate' ) ),
						'warning'
					),
					$this->build_card(
						__( 'Processing Payouts', 'nxt-affiliate' ),
						$this->format_money( (float) $payment_summary['processing_amount_total'], $current_currency ),
						$this->format_count_label( (int) $payment_summary['processing_count'], __( 'processing payout', 'nxt-affiliate' ), __( 'processing payouts', 'nxt-affiliate' ) ),
						'info'
					),
					$this->build_card(
						__( 'Paid Payouts', 'nxt-affiliate' ),
						$this->format_money( (float) $payment_summary['paid_amount_total'], $current_currency ),
						$this->format_count_label( (int) $payment_summary['paid_count'], __( 'paid payout', 'nxt-affiliate' ), __( 'paid payouts', 'nxt-affiliate' ) ),
						'success'
					),
					$this->build_card(
						__( 'Cancelled Payouts', 'nxt-affiliate' ),
						$this->format_money( (float) $payment_summary['cancelled_amount_total'], $current_currency ),
						$this->format_count_label( (int) $payment_summary['cancelled_count'], __( 'cancelled payout', 'nxt-affiliate' ), __( 'cancelled payouts', 'nxt-affiliate' ) ),
						'danger'
					),
					$this->build_card(
						__( 'Last Paid Date', 'nxt-affiliate' ),
						$this->format_datetime( isset( $payment_summary['last_paid_at'] ) ? $payment_summary['last_paid_at'] : '' ),
						__( 'Most recent settled payout', 'nxt-affiliate' ),
						'muted'
					),
				),
				'status_field_name' => 'nxtaf_payment_status',
				'status_options'    => $status_options,
				'current_status'    => $current_status,
				'rows'              => $this->map_payment_rows( isset( $payment_list['items'] ) ? $payment_list['items'] : array() ),
				'pagination'        => $this->build_pagination( $payment_list ),
			),
			$currency_options,
			$current_currency
		);
	}

	/**
	 * Build the Coupons tab data.
	 *
	 * @param  array    $affiliate        Affiliate row.
	 * @param  array    $request          Sanitized request values.
	 * @param  string[] $currency_options Available currency filter options.
	 * @return array<string, mixed>
	 */
	protected function get_coupons_data( $affiliate, $request, $currency_options ) {
		$affiliate_id     = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;
		$current_currency = isset( $request['currency'] ) ? (string) $request['currency'] : '';
		$coupon_list      = $this->coupon_service->get_coupons(
			array(
				'tab'            => 'all',
				'search'         => '',
				'mapping_status' => 'all' !== $request['coupon_status'] ? $request['coupon_status'] : '',
				'coupon_status'  => '',
				'affiliate_id'   => $affiliate_id,
				'date_from'      => '',
				'date_to'        => '',
				'date_from_utc'  => '',
				'date_to_utc'    => '',
				'discount_type'  => '',
				'expiry_state'   => '',
				'paged'          => isset( $request['paged'] ) ? $request['paged'] : 1,
				'per_page'       => $this->per_page,
				'orderby'        => 'created_at',
				'order'          => 'DESC',
			)
		);
		$coupon_ids       = wp_list_pluck( isset( $coupon_list['items'] ) ? $coupon_list['items'] : array(), 'coupon_id' );
		$metrics          = $this->portal_dao->get_coupon_performance_by_coupon_ids( $affiliate_id, $coupon_ids, $current_currency );
		$active_count     = $this->portal_dao->get_active_coupon_count( $affiliate_id );

		return $this->add_currency_filter_data(
			array(
				'cards'             => array(
					$this->build_card(
						__( 'Active Coupons', 'nxt-affiliate' ),
						number_format_i18n( $active_count ),
						$this->format_count_label( $active_count, __( 'active coupon', 'nxt-affiliate' ), __( 'active coupons', 'nxt-affiliate' ) ),
						'success'
					),
					$this->build_card(
						__( 'Tracked Wins', 'nxt-affiliate' ),
						number_format_i18n( $this->sum_coupon_metric( $metrics, 'tracked_count' ) ),
						__( 'Tracked coupon attributions', 'nxt-affiliate' ),
						'info'
					),
					$this->build_card(
						__( 'Current Commission', 'nxt-affiliate' ),
						$this->format_money( $this->sum_coupon_metric( $metrics, 'current_amount_total' ), $current_currency ),
						__( 'Pending and approved coupon earnings', 'nxt-affiliate' ),
						'info'
					),
					$this->build_card(
						__( 'Paid Amount', 'nxt-affiliate' ),
						$this->format_money( $this->sum_coupon_metric( $metrics, 'paid_amount_total' ), $current_currency ),
						__( 'Settled coupon earnings', 'nxt-affiliate' ),
						'success'
					),
				),
				'status_field_name' => 'nxtaf_coupon_status',
				'status_options'    => array( 'all' => __( 'All', 'nxt-affiliate' ) ) + NXTAF_Config::get_coupon_mapping_statuses(),
				'current_status'    => isset( $request['coupon_status'] ) ? $request['coupon_status'] : 'all',
				'rows'              => $this->map_coupon_rows( isset( $coupon_list['items'] ) ? $coupon_list['items'] : array(), $metrics, $current_currency ),
				'pagination'        => $this->build_pagination( $coupon_list ),
				'notice'            => $this->coupon_service->get_woocommerce_notice(),
			),
			$currency_options,
			$current_currency
		);
	}

	/**
	 * Build the Profile tab data.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return array<string, mixed>
	 */
	protected function get_profile_data( $affiliate ) {
		$identity_rows = array(
			array(
				'label' => __( 'Affiliate Number', 'nxt-affiliate' ),
				'value' => isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '',
			),
			array(
				'label' => __( 'Full Name', 'nxt-affiliate' ),
				'value' => isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : '',
			),
			array(
				'label' => __( 'Email', 'nxt-affiliate' ),
				'value' => isset( $affiliate['email'] ) ? $affiliate['email'] : '',
			),
			array(
				'label' => __( 'Referral Code', 'nxt-affiliate' ),
				'value' => isset( $affiliate['referral_code'] ) ? $affiliate['referral_code'] : '',
			),
			array(
				'label' => __( 'Affiliate Status', 'nxt-affiliate' ),
				'value' => isset( $affiliate['display_affiliate_status_label'] ) ? $affiliate['display_affiliate_status_label'] : '',
			),
			array(
				'label' => __( 'Portal Status', 'nxt-affiliate' ),
				'value' => isset( $affiliate['display_portal_status_label'] ) ? $affiliate['display_portal_status_label'] : '',
			),
			array(
				'label' => __( 'Joined Date', 'nxt-affiliate' ),
				'value' => $this->format_datetime( isset( $affiliate['created_at'] ) ? $affiliate['created_at'] : '' ),
			),
		);

		return array(
			'identity_rows'             => $identity_rows,
			'payment_methods'           => $this->get_payment_preference_methods(),
			'payment_preference_values' => $this->get_payment_preference_values( $affiliate ),
		);
	}

	/**
	 * Prepare a minimal affiliate identity summary.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return array<string, string|int>
	 */
	protected function prepare_affiliate_identity( $affiliate ) {
		return array(
			'id'                     => isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0,
			'full_name'              => isset( $affiliate['full_name'] ) ? (string) $affiliate['full_name'] : '',
			'affiliate_number'       => isset( $affiliate['affiliate_number'] ) ? (string) $affiliate['affiliate_number'] : '',
			'referral_code'          => isset( $affiliate['referral_code'] ) ? (string) $affiliate['referral_code'] : '',
			'affiliate_status'       => isset( $affiliate['display_affiliate_status'] ) ? (string) $affiliate['display_affiliate_status'] : '',
			'affiliate_status_label' => isset( $affiliate['display_affiliate_status_label'] ) ? (string) $affiliate['display_affiliate_status_label'] : '',
			'portal_status'          => isset( $affiliate['display_portal_status'] ) ? (string) $affiliate['display_portal_status'] : '',
			'portal_status_label'    => isset( $affiliate['display_portal_status_label'] ) ? (string) $affiliate['display_portal_status_label'] : '',
		);
	}

	/**
	 * Get allowed frontend payment preference methods.
	 *
	 * @return array<string, string>
	 */
	protected function get_payment_preference_methods() {
		$methods = NXTAF_Config::get_payment_methods();

		unset( $methods['manual'] );
		unset( $methods['other'] );

		return $methods;
	}

	/**
	 * Get the current payment preference form values.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return array<string, string>
	 */
	protected function get_payment_preference_values( $affiliate ) {
		$methods          = $this->get_payment_preference_methods();
		$default_method   = ! empty( $methods ) ? (string) key( $methods ) : '';
		$preferred_method = isset( $affiliate['preferred_payment_method'] ) ? (string) $affiliate['preferred_payment_method'] : '';

		if ( '' === $preferred_method || ! isset( $methods[ $preferred_method ] ) ) {
			$preferred_method = $default_method;
		}

		return array(
			'preferred_payment_method'   => $preferred_method,
			'payout_paypal_email'        => isset( $affiliate['payout_paypal_email'] ) ? (string) $affiliate['payout_paypal_email'] : '',
			'payout_upi_id'              => isset( $affiliate['payout_upi_id'] ) ? (string) $affiliate['payout_upi_id'] : '',
			'payout_bank_account_name'   => isset( $affiliate['payout_bank_account_name'] ) ? (string) $affiliate['payout_bank_account_name'] : '',
			'payout_bank_account_number' => isset( $affiliate['payout_bank_account_number'] ) ? (string) $affiliate['payout_bank_account_number'] : '',
			'payout_bank_name'           => isset( $affiliate['payout_bank_name'] ) ? (string) $affiliate['payout_bank_name'] : '',
			'payout_bank_ifsc_code'      => isset( $affiliate['payout_bank_ifsc_code'] ) ? (string) $affiliate['payout_bank_ifsc_code'] : '',
		);
	}

	/**
	 * Add shared currency filter data to one tab payload.
	 *
	 * @param  array    $tab_data         Tab payload.
	 * @param  string[] $currency_options Available currencies.
	 * @param  string   $current_currency Selected currency.
	 * @return array<string, mixed>
	 */
	protected function add_currency_filter_data( $tab_data, $currency_options, $current_currency ) {
		$tab_data['currency_options'] = $this->format_currency_options( $currency_options );
		$tab_data['current_currency'] = $current_currency;

		return $tab_data;
	}

	/**
	 * Get real currency options for one affiliate.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return string[]
	 */
	protected function get_currency_filter_options( $affiliate_id ) {
		$currencies = $this->portal_dao->get_affiliate_currencies( $affiliate_id );

		if ( empty( $currencies ) ) {
			$fallback = $this->get_default_currency();

			return '' !== $fallback ? array( $fallback ) : array();
		}

		return $currencies;
	}

	/**
	 * Resolve the selected currency against the affiliate's real currencies.
	 *
	 * @param  string   $requested_currency Currency from request.
	 * @param  string[] $currency_options   Allowed currencies.
	 * @return string
	 */
	protected function resolve_currency_selection( $requested_currency, $currency_options ) {
		$requested_currency = strtoupper( trim( (string) $requested_currency ) );
		$currency_options   = array_values( array_filter( array_map( 'strval', (array) $currency_options ) ) );

		if ( '' !== $requested_currency && in_array( $requested_currency, $currency_options, true ) ) {
			return $requested_currency;
		}

		if ( ! empty( $currency_options ) ) {
			return (string) $currency_options[0];
		}

		return $this->get_default_currency();
	}

	/**
	 * Format currency options for filter dropdowns.
	 *
	 * @param  string[] $currencies Currency codes.
	 * @return array<string, string>
	 */
	protected function format_currency_options( $currencies ) {
		$options = array();

		foreach ( (array) $currencies as $currency ) {
			$currency = strtoupper( trim( (string) $currency ) );

			if ( '' !== $currency ) {
				$options[ $currency ] = $currency;
			}
		}

		return $options;
	}

	/**
	 * Build a card structure.
	 *
	 * @param  string $title Card title.
	 * @param  string $value Card value.
	 * @param  string $meta  Card meta.
	 * @param  string $tone  Card tone.
	 * @return array<string, string>
	 */
	protected function build_card( $title, $value, $meta = '', $tone = 'default' ) {
		return array(
			'title' => $title,
			'value' => $value,
			'meta'  => $meta,
			'tone'  => $tone,
		);
	}

	/**
	 * Build pagination data for frontend lists.
	 *
	 * @param  array $paged_list Paginated list structure.
	 * @return array<string, int>
	 */
	protected function build_pagination( $paged_list ) {
		return array(
			'paged'    => isset( $paged_list['paged'] ) ? (int) $paged_list['paged'] : 1,
			'pages'    => isset( $paged_list['pages'] ) ? (int) $paged_list['pages'] : 0,
			'per_page' => isset( $paged_list['per_page'] ) ? (int) $paged_list['per_page'] : $this->per_page,
			'total'    => isset( $paged_list['total'] ) ? (int) $paged_list['total'] : 0,
		);
	}

	/**
	 * Map commission rows for display.
	 *
	 * @param  array $rows Raw rows.
	 * @return array<int, array<string, string>>
	 */
	protected function map_commission_rows( $rows ) {
		$mapped = array();

		foreach ( (array) $rows as $row ) {
			$status = isset( $row['status'] ) ? (string) $row['status'] : '';
			$tone   = $this->get_status_tone( $status );

			$mapped[] = array(
				'date'                    => $this->format_datetime( isset( $row['created_at'] ) ? $row['created_at'] : '' ),
				'commission_number'       => isset( $row['commission_number'] ) ? (string) $row['commission_number'] : '',
				'order_id'                => isset( $row['order_id'] ) && absint( $row['order_id'] ) > 0 ? (string) absint( $row['order_id'] ) : __( 'N/A', 'nxt-affiliate' ),
				'coupon_code'             => isset( $row['coupon_code_snapshot'] ) && '' !== $row['coupon_code_snapshot'] ? NXTAF_Config::format_coupon_code_for_display( (string) $row['coupon_code_snapshot'] ) : __( 'N/A', 'nxt-affiliate' ),
				'original_amount'         => $this->format_money( isset( $row['original_amount'] ) ? (float) $row['original_amount'] : 0, isset( $row['currency'] ) ? $row['currency'] : '' ),
				'original_amount_tone'    => 'info',
				'current_amount'          => $this->format_money( isset( $row['commission_amount'] ) ? (float) $row['commission_amount'] : 0, isset( $row['currency'] ) ? $row['currency'] : '' ),
				'current_amount_tone'     => $tone,
				'invalidated_amount'      => $this->format_money( isset( $row['invalidated_amount'] ) ? (float) $row['invalidated_amount'] : 0, isset( $row['currency'] ) ? $row['currency'] : '' ),
				'invalidated_amount_tone' => ( isset( $row['invalidated_amount'] ) && (float) $row['invalidated_amount'] > 0 ) ? 'danger' : 'muted',
				'status'                  => NXTAF_Config::get_commission_status_label( $status ),
				'status_tone'             => $tone,
			);
		}

		return $mapped;
	}

	/**
	 * Map payment rows for display.
	 *
	 * @param  array $rows Raw rows.
	 * @return array<int, array<string, string>>
	 */
	protected function map_payment_rows( $rows ) {
		$mapped = array();

		foreach ( (array) $rows as $row ) {
			$status = isset( $row['status'] ) ? (string) $row['status'] : '';
			$tone   = $this->get_status_tone( $status );

			$mapped[] = array(
				'payment_number'         => isset( $row['payment_number'] ) ? (string) $row['payment_number'] : '',
				'date'                   => $this->format_datetime( isset( $row['created_at'] ) ? $row['created_at'] : '' ),
				'gross_amount'           => $this->format_money( isset( $row['gross_amount'] ) ? (float) $row['gross_amount'] : 0, isset( $row['currency'] ) ? $row['currency'] : '' ),
				'gross_amount_tone'      => $tone,
				'adjustment_amount'      => $this->format_money( isset( $row['adjustment_amount'] ) ? (float) $row['adjustment_amount'] : 0, isset( $row['currency'] ) ? $row['currency'] : '' ),
				'adjustment_amount_tone' => $this->get_adjustment_tone( isset( $row['adjustment_amount'] ) ? (float) $row['adjustment_amount'] : 0 ),
				'net_amount'             => $this->format_money( isset( $row['net_amount'] ) ? (float) $row['net_amount'] : 0, isset( $row['currency'] ) ? $row['currency'] : '' ),
				'net_amount_tone'        => $tone,
				'payment_method'         => NXTAF_Config::get_payment_method_label( isset( $row['payment_method'] ) ? $row['payment_method'] : '' ),
				'reference'              => isset( $row['reference_number'] ) && '' !== $row['reference_number'] ? (string) $row['reference_number'] : __( 'N/A', 'nxt-affiliate' ),
				'status'                 => NXTAF_Config::get_payment_status_label( $status ),
				'status_tone'            => $tone,
			);
		}

		return $mapped;
	}

	/**
	 * Map coupon rows for display.
	 *
	 * @param  array  $rows     Coupon mapping rows.
	 * @param  array  $metrics  Coupon metric map.
	 * @param  string $currency Selected currency.
	 * @return array<int, array<string, string>>
	 */
	protected function map_coupon_rows( $rows, $metrics, $currency ) {
		$mapped = array();

		foreach ( (array) $rows as $row ) {
			$coupon_id = isset( $row['coupon_id'] ) ? absint( $row['coupon_id'] ) : 0;
			$metric    = isset( $metrics[ $coupon_id ] ) ? $metrics[ $coupon_id ] : array();
			$status    = isset( $row['mapping_status'] ) ? (string) $row['mapping_status'] : '';

			$mapped[] = array(
				'coupon_code'             => NXTAF_Config::format_coupon_code_for_display( isset( $row['coupon_code_display'] ) ? (string) $row['coupon_code_display'] : ( isset( $row['coupon_code_snapshot'] ) ? (string) $row['coupon_code_snapshot'] : '' ) ),
				'status'                  => isset( $row['mapping_status_label'] ) ? (string) $row['mapping_status_label'] : NXTAF_Config::get_coupon_mapping_status_label( $status ),
				'status_tone'             => $this->get_status_tone( $status ),
				'discount'                => isset( $row['amount_display'] ) ? (string) $row['amount_display'] : __( 'Unavailable', 'nxt-affiliate' ),
				'discount_type'           => isset( $row['discount_type'] ) ? (string) $row['discount_type'] : __( 'Unavailable', 'nxt-affiliate' ),
				'tracked_count'           => number_format_i18n( isset( $metric['tracked_count'] ) ? (int) $metric['tracked_count'] : 0 ),
				'current_commission'      => $this->format_money( isset( $metric['current_amount_total'] ) ? (float) $metric['current_amount_total'] : 0, $currency ),
				'current_commission_tone' => 'info',
				'paid_amount'             => $this->format_money( isset( $metric['paid_amount_total'] ) ? (float) $metric['paid_amount_total'] : 0, $currency ),
				'paid_amount_tone'        => 'success',
				'last_activity'           => $this->format_datetime( isset( $metric['last_activity_at'] ) ? $metric['last_activity_at'] : '' ),
			);
		}

		return $mapped;
	}

	/**
	 * Sum one coupon metric field across a map.
	 *
	 * @param  array  $metrics Metric map.
	 * @param  string $key     Field key.
	 * @return float|int
	 */
	protected function sum_coupon_metric( $metrics, $key ) {
		$total = 0;

		foreach ( (array) $metrics as $metric ) {
			if ( isset( $metric[ $key ] ) ) {
				$total += $metric[ $key ];
			}
		}

		return $total;
	}

	/**
	 * Format an amount for the frontend portal.
	 *
	 * @param  float  $amount   Amount.
	 * @param  string $currency Currency code.
	 * @return string
	 */
	protected function format_money( $amount, $currency ) {
		$amount   = round( (float) $amount, 6 );
		$currency = trim( (string) $currency );

		if ( '' !== $currency ) {
			return sprintf(
			/* translators: 1: formatted amount, 2: currency code */
				__( '%1$s %2$s', 'nxt-affiliate' ),
				number_format_i18n( $amount, 2 ),
				$currency
			);
		}

		return number_format_i18n( $amount, 2 );
	}

	/**
	 * Format a stored UTC datetime for portal display.
	 *
	 * @param  string $datetime UTC datetime string.
	 * @return string
	 */
	protected function format_datetime( $datetime ) {
		$datetime = is_string( $datetime ) ? trim( $datetime ) : '';

		if ( '' === $datetime ) {
			return __( 'N/A', 'nxt-affiliate' );
		}

		return NXTAF_Datetime_Helper::format_utc_datetime_for_site( $datetime );
	}

	/**
	 * Format a singular/plural count label.
	 *
	 * @param  int    $count    Item count.
	 * @param  string $singular Singular label.
	 * @param  string $plural   Plural label.
	 * @return string
	 */
	protected function format_count_label( $count, $singular, $plural ) {
		$count = absint( $count );
		$label = 1 === $count ? $singular : $plural;

		return sprintf(
		/* translators: 1: item count, 2: item label */
			__( '%1$s %2$s', 'nxt-affiliate' ),
			number_format_i18n( $count ),
			$label
		);
	}

	/**
	 * Get the payment status options available in the frontend filter.
	 *
	 * @return array<string, string>
	 */
	protected function get_frontend_payment_status_options() {
		$options = NXTAF_Config::get_payment_tabs();

		unset( $options['draft'] );

		return $options;
	}

	/**
	 * Normalize the frontend payment status filter.
	 *
	 * @param  string $status Requested payment status.
	 * @return string
	 */
	protected function normalize_frontend_payment_status( $status ) {
		$status  = sanitize_key( (string) $status );
		$options = $this->get_frontend_payment_status_options();

		return isset( $options[ $status ] ) ? $status : 'all';
	}

	/**
	 * Get a display tone for one status key.
	 *
	 * @param  string $status Status key.
	 * @return string
	 */
	protected function get_status_tone( $status ) {
		$status = sanitize_key( (string) $status );

		if ( in_array( $status, array( 'active', 'enabled', 'approved', 'paid', 'tracked', 'valid' ), true ) ) {
			return 'success';
		}

		if ( in_array( $status, array( 'pending', 'hold', 'pending_setup' ), true ) ) {
			return 'warning';
		}

		if ( in_array( $status, array( 'processing' ), true ) ) {
			return 'info';
		}

		if ( in_array( $status, array( 'rejected', 'invalidated', 'blocked', 'suspended', 'cancelled' ), true ) ) {
			return 'danger';
		}

		if ( in_array( $status, array( 'draft', 'inactive', 'disabled', 'archived' ), true ) ) {
			return 'muted';
		}

		return 'default';
	}

	/**
	 * Get a display tone for an adjustment amount.
	 *
	 * @param  float $amount Adjustment amount.
	 * @return string
	 */
	protected function get_adjustment_tone( $amount ) {
		$amount = (float) $amount;

		if ( $amount > 0 ) {
			return 'info';
		}

		if ( $amount < 0 ) {
			return 'danger';
		}

		return 'muted';
	}

	/**
	 * Get the best available default currency for display.
	 *
	 * @return string
	 */
	protected function get_default_currency() {
		if ( function_exists( 'get_woocommerce_currency' ) ) {
			$currency = get_woocommerce_currency();

			if ( is_string( $currency ) && '' !== $currency ) {
				return $currency;
			}
		}

		$currency = get_option( 'woocommerce_currency', '' );
		return is_string( $currency ) ? $currency : '';
	}

	/**
	 * Get the current frontend URL for redirects.
	 *
	 * @return string
	 */
	protected function get_current_frontend_url() {
		$scheme = is_ssl() ? 'https://' : 'http://';
		$host   = sanitize_text_field( $this->get_server_value( 'HTTP_HOST', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$uri    = (string) $this->get_server_value( 'REQUEST_URI', FILTER_SANITIZE_URL );

		if ( '' === $host ) {
			return home_url( '/' );
		}

		$uri = '/' . ltrim( $uri, '/' );

		return wp_validate_redirect( $scheme . $host . $uri, home_url( '/' ) );
	}

	/**
	 * Get one sanitized server value as a scalar string.
	 *
	 * @param  string $key       Server key.
	 * @param  int    $filter_id Filter identifier.
	 * @return string
	 */
	protected function get_server_value( $key, $filter_id ) {
		$value = filter_input( INPUT_SERVER, $key, $filter_id, FILTER_REQUIRE_SCALAR );

		return is_string( $value ) ? $value : '';
	}
}
