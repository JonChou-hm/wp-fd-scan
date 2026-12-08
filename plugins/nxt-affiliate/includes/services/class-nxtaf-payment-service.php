<?php
/**
 * Payment business logic.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Payment_Service
 */
class NXTAF_Payment_Service {


	/**
	 * Payment DAO.
	 *
	 * @var NXTAF_Payment_DAO
	 */
	protected $payment_dao;

	/**
	 * Payment-item DAO.
	 *
	 * @var NXTAF_Payment_Item_DAO
	 */
	protected $payment_item_dao;

	/**
	 * Payment validator.
	 *
	 * @var NXTAF_Payment_Validator
	 */
	protected $validator;

	/**
	 * Commission DAO.
	 *
	 * @var NXTAF_Commission_DAO
	 */
	protected $commission_dao;

	/**
	 * Affiliate DAO.
	 *
	 * @var NXTAF_Affiliate_DAO
	 */
	protected $affiliate_dao;

	/**
	 * Audit service.
	 *
	 * @var NXTAF_Audit_Service|null
	 */
	protected $audit_service;

	/**
	 * Affiliate summary cache.
	 *
	 * @var array<int, array<string, mixed>|false>
	 */
	protected $affiliate_cache = array();

	/**
	 * User label cache.
	 *
	 * @var array<int, string>
	 */
	protected $user_label_cache = array();

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Payment_DAO        $payment_dao      Payment DAO.
	 * @param NXTAF_Payment_Item_DAO   $payment_item_dao Payment item DAO.
	 * @param NXTAF_Payment_Validator  $validator        Payment validator.
	 * @param NXTAF_Commission_DAO     $commission_dao   Commission DAO.
	 * @param NXTAF_Affiliate_DAO      $affiliate_dao    Affiliate DAO.
	 * @param NXTAF_Audit_Service|null $audit_service    Audit service.
	 */
	public function __construct( $payment_dao, $payment_item_dao, $validator, $commission_dao, $affiliate_dao, $audit_service = null ) {
		$this->payment_dao      = $payment_dao;
		$this->payment_item_dao = $payment_item_dao;
		$this->validator        = $validator;
		$this->commission_dao   = $commission_dao;
		$this->affiliate_dao    = $affiliate_dao;
		$this->audit_service    = $audit_service;
	}

	/**
	 * Prepare payment list query arguments.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function prepare_list_query_args( $raw_input ) {
		$args = $this->validator->validate_list_args( $raw_input );

		$args['date_from_utc'] = ! empty( $args['date_from'] )
		? NXTAF_Datetime_Helper::local_date_to_utc_boundary( $args['date_from'], 'start' )
		: '';
		$args['date_to_utc']   = ! empty( $args['date_to'] )
		? NXTAF_Datetime_Helper::local_date_to_utc_boundary( $args['date_to'], 'end' )
		: '';

		return $args;
	}

	/**
	 * Prepare payment-workspace query arguments.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function prepare_workspace_query_args( $raw_input ) {
		$args = $this->validator->validate_workspace_args( $raw_input );

		$args['date_from_utc'] = ! empty( $args['date_from'] )
		? NXTAF_Datetime_Helper::local_date_to_utc_boundary( $args['date_from'], 'start' )
		: '';
		$args['date_to_utc']   = ! empty( $args['date_to'] )
		? NXTAF_Datetime_Helper::local_date_to_utc_boundary( $args['date_to'], 'end' )
		: '';

		return $args;
	}

	/**
	 * Get payment rows for the admin list page.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_payments( $args ) {
		$list                 = $this->payment_dao->get_payments( $args );
		$missing_snapshot_ids = array();

		foreach ( $list['items'] as $payment ) {
			$payment_id = isset( $payment['id'] ) ? absint( $payment['id'] ) : 0;

			if ( $payment_id > 0 && '' === $this->build_affiliate_label_from_values( isset( $payment['affiliate_name'] ) ? (string) $payment['affiliate_name'] : '', isset( $payment['affiliate_number_label'] ) ? (string) $payment['affiliate_number_label'] : '' ) ) {
				$missing_snapshot_ids[] = $payment_id;
			}
		}

		$snapshot_meta = $this->payment_dao->get_payment_meta_by_ids( $missing_snapshot_ids );

		foreach ( $list['items'] as $index => $payment ) {
			$payment_id = isset( $payment['id'] ) ? absint( $payment['id'] ) : 0;

			if ( $payment_id > 0 && isset( $snapshot_meta[ $payment_id ] ) ) {
				$payment['meta_json'] = $snapshot_meta[ $payment_id ];
			}

			$list['items'][ $index ] = $this->hydrate_payment_for_list( $payment );
		}

		return $list;
	}

	/**
	 * Count payment rows by tab.
	 *
	 * @return array<string, int>
	 */
	public function count_payments_by_status() {
		return $this->payment_dao->count_payments_by_status();
	}

	/**
	 * Get saved payment-column preferences for the current admin user.
	 *
	 * @param  int $user_id User ID.
	 * @return string[]
	 */
	public function get_column_preferences( $user_id ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return NXTAF_Config::get_default_payment_columns();
		}

		$columns = get_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'payment_visible_columns' ), true );

		if ( ! is_array( $columns ) ) {
			return NXTAF_Config::get_default_payment_columns();
		}

		return $this->validator->sanitize_columns( $columns );
	}

	/**
	 * Save column preferences for the current admin user.
	 *
	 * @param  int   $user_id User ID.
	 * @param  array $columns Column keys.
	 * @return array<string, mixed>
	 */
	public function save_column_preferences( $user_id, $columns ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return NXTAF_Response::error( __( 'User not found.', 'nxt-affiliate' ) );
		}

		$columns = $this->validator->sanitize_columns( $columns );
		update_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'payment_visible_columns' ), $columns );

		return NXTAF_Response::success(
			__( 'Column preferences saved.', 'nxt-affiliate' ),
			array(
				'columns' => $columns,
			)
		);
	}

	/**
	 * Get affiliate options for payment filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_filter_affiliate_options() {
		$affiliates = $this->affiliate_dao->get_affiliates_for_coupon_filters(
			array(
				'id',
				'affiliate_number',
				'full_name',
				'affiliate_status',
				'is_trashed',
			)
		);
		$options    = array();

		foreach ( $affiliates as $affiliate ) {
			$affiliate_id = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;

			if ( $affiliate_id < 1 ) {
				continue;
			}

			$options[] = array(
				'id'    => $affiliate_id,
				'label' => $this->build_affiliate_option_label( $affiliate ),
			);
		}

		return $options;
	}

	/**
	 * Get eligible commissions for the create-payment workspace.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_eligible_commissions_by_filters( $args ) {
		$list = $this->commission_dao->get_eligible_commissions_for_payment( $args );

		foreach ( $list['items'] as $index => $commission ) {
			$list['items'][ $index ] = $this->hydrate_workspace_commission( $commission );
		}

		return $list;
	}

	/**
	 * Put one payment on Hold.
	 *
	 * @param  int    $payment_id Payment ID.
	 * @param  string $reason     Hold reason.
	 * @return array<string, mixed>
	 */
	public function put_payment_on_hold( $payment_id, $reason ) {
		$validation = $this->validator->validate_hold_request( $payment_id, $reason );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$payment_id = $validation['data']['id'];
		$lock_name  = $this->payment_dao->acquire_payment_lock( 'hold_' . $payment_id, 10 );

		if ( '' === $lock_name ) {
			return NXTAF_Response::error( __( 'This payment is already being updated. Please wait a moment and try again.', 'nxt-affiliate' ) );
		}

		$payment = $this->payment_dao->get_payment( $payment_id );

		if ( empty( $payment ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'Payment not found.', 'nxt-affiliate' ) );
		}

		$current_status = isset( $payment['status'] ) ? (string) $payment['status'] : '';

		if ( ! $this->can_transition_payment_status( $current_status, 'hold' ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'Only draft or processing payments can be moved to Hold.', 'nxt-affiliate' ) );
		}

		$updated = $this->payment_dao->update_payment(
			$payment_id,
			array(
				'status'      => 'hold',
				'hold_reason' => $validation['data']['hold_reason'],
				'updated_at'  => NXTAF_Datetime_Helper::get_current_utc_mysql(),
			)
		);

		$this->payment_dao->release_payment_lock( $lock_name );

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The payment could not be moved to Hold.', 'nxt-affiliate' ) );
		}

		$payment = $this->payment_dao->get_payment( $payment_id );
		$this->dispatch_payment_event(
			'payment_on_hold',
			is_array( $payment ) ? $payment : array(),
			array(
				'previous_status' => $current_status,
				'hold_reason'     => $validation['data']['hold_reason'],
			)
		);

		return NXTAF_Response::success( __( 'Payment moved to Hold.', 'nxt-affiliate' ), array( 'payment' => $payment ) );
	}

	/**
	 * Resume one payment from Hold back to Draft.
	 *
	 * @param  int $payment_id Payment ID.
	 * @return array<string, mixed>
	 */
	public function resume_payment_from_hold( $payment_id ) {
		$validation = $this->validator->validate_resume_request( $payment_id );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$payment_id = $validation['data']['id'];
		$lock_name  = $this->payment_dao->acquire_payment_lock( 'resume_' . $payment_id, 10 );

		if ( '' === $lock_name ) {
			return NXTAF_Response::error( __( 'This payment is already being updated. Please wait a moment and try again.', 'nxt-affiliate' ) );
		}

		$payment = $this->payment_dao->get_payment( $payment_id );

		if ( empty( $payment ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'Payment not found.', 'nxt-affiliate' ) );
		}

		$current_status = isset( $payment['status'] ) ? (string) $payment['status'] : '';

		if ( 'hold' !== $current_status || ! $this->can_transition_payment_status( $current_status, 'draft' ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'Only held payments can be resumed.', 'nxt-affiliate' ) );
		}

		$updated = $this->payment_dao->update_payment(
			$payment_id,
			array(
				'status'     => 'draft',
				'updated_at' => NXTAF_Datetime_Helper::get_current_utc_mysql(),
			)
		);

		$this->payment_dao->release_payment_lock( $lock_name );

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The payment could not be resumed.', 'nxt-affiliate' ) );
		}

		$payment = $this->payment_dao->get_payment( $payment_id );
		$this->dispatch_payment_event(
			'payment_resumed',
			is_array( $payment ) ? $payment : array(),
			array(
				'previous_status' => 'hold',
				'hold_reason'     => isset( $payment['hold_reason'] ) ? (string) $payment['hold_reason'] : '',
			)
		);

		return NXTAF_Response::success( __( 'Payment resumed and moved back to Draft.', 'nxt-affiliate' ), array( 'payment' => $payment ) );
	}

	/**
	 * Get the server-side selection summary for the create-payment workspace.
	 *
	 * @param  array $filters   Workspace filters.
	 * @param  array $selection Selection payload.
	 * @return array<string, mixed>
	 */
	public function get_payment_summary_for_selection( $filters, $selection ) {
		$selection       = is_array( $selection ) ? $selection : array();
		$selected_ids    = $this->sanitize_id_list( isset( $selection['commission_ids'] ) ? $selection['commission_ids'] : array() );
		$select_all      = ! empty( $selection['select_all_matching'] );
		$summary_payload = array(
			'commission_count'          => 0,
			'partial_refund_count'      => 0,
			'affiliate_count'           => 0,
			'total_original_amount'     => 0.0,
			'total_invalidated_amount'  => 0.0,
			'total_payable_amount'      => 0.0,
			'total_original_display'    => $this->format_money( 0, '' ),
			'total_invalidated_display' => $this->format_money( 0, '' ),
			'total_payable_display'     => $this->format_money( 0, '' ),
		);

		if ( $select_all ) {
			$summary = $this->commission_dao->get_eligible_commission_summary_for_payment( $filters );
		} elseif ( ! empty( $selected_ids ) ) {
			$summary = $this->commission_dao->get_eligible_commission_summary_for_payment(
				array(
					'commission_ids' => $selected_ids,
				)
			);
		} else {
			$summary = array();
		}

		if ( empty( $summary ) ) {
			return $summary_payload;
		}

		$currency = '';

		if ( $select_all && ! empty( $filters['currency'] ) ) {
			$currency = (string) $filters['currency'];
		} elseif ( ! empty( $selected_ids ) ) {
			$rows = $this->commission_dao->get_eligible_commissions_by_ids_for_payment( $selected_ids );

			if ( ! empty( $rows ) ) {
				$currencies = array_values(
					array_unique(
						array_filter(
							array_map(
								static function ( $row ) {
									return isset( $row['currency'] ) ? (string) $row['currency'] : '';
								},
								$rows
							)
						)
					)
				);

				if ( 1 === count( $currencies ) ) {
						$currency = $currencies[0];
				}
			}
		}

		return array(
			'commission_count'          => isset( $summary['commission_count'] ) ? (int) $summary['commission_count'] : 0,
			'partial_refund_count'      => isset( $summary['partial_refund_count'] ) ? (int) $summary['partial_refund_count'] : 0,
			'affiliate_count'           => isset( $summary['affiliate_count'] ) ? (int) $summary['affiliate_count'] : 0,
			'total_original_amount'     => isset( $summary['total_original_amount'] ) ? (float) $summary['total_original_amount'] : 0,
			'total_invalidated_amount'  => isset( $summary['total_invalidated_amount'] ) ? (float) $summary['total_invalidated_amount'] : 0,
			'total_payable_amount'      => isset( $summary['total_payable_amount'] ) ? (float) $summary['total_payable_amount'] : 0,
			'total_original_display'    => $this->format_money( isset( $summary['total_original_amount'] ) ? (float) $summary['total_original_amount'] : 0, $currency ),
			'total_invalidated_display' => $this->format_money( isset( $summary['total_invalidated_amount'] ) ? (float) $summary['total_invalidated_amount'] : 0, $currency ),
			'total_payable_display'     => $this->format_money( isset( $summary['total_payable_amount'] ) ? (float) $summary['total_payable_amount'] : 0, $currency ),
		);
	}

	/**
	 * Create one or more draft payments from selected commissions.
	 *
	 * @param  int[] $commission_ids Selected commission IDs.
	 * @param  array $payment_data   Sanitized payment data.
	 * @return array<string, mixed>
	 * @throws Exception When the draft payout transaction cannot be completed.
	 */
	public function create_payments_from_commissions( $commission_ids, $payment_data ) {
		$commission_ids = $this->sanitize_id_list( $commission_ids );
		$payment_data   = is_array( $payment_data ) ? $payment_data : array();
		$lock_name      = $this->payment_dao->acquire_payment_lock( 'batch_create', 10 );

		if ( '' === $lock_name ) {
			return NXTAF_Response::error( __( 'A payment batch is already being created. Please wait a moment and try again.', 'nxt-affiliate' ) );
		}

		$validation = $this->validate_commissions_for_payment( $commission_ids, $payment_data );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return $validation;
		}

		$groups    = isset( $validation['data']['groups'] ) ? $validation['data']['groups'] : array();
		$summary   = isset( $validation['data']['summary'] ) ? $validation['data']['summary'] : array();
		$timestamp = NXTAF_Datetime_Helper::get_current_utc_mysql();

		if ( ! $this->payment_dao->begin_transaction() ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'The payment transaction could not be started.', 'nxt-affiliate' ) );
		}

		$created_payment_ids = array();

		try {
			foreach ( $groups as $group ) {
				$payment_id = $this->insert_payment_group( $group, $payment_data, $summary, $timestamp );

				if ( $payment_id < 1 ) {
					throw new Exception( __( 'One or more draft payments could not be created.', 'nxt-affiliate' ) );
				}

				$created_payment_ids[] = $payment_id;
			}

			if ( ! $this->payment_dao->commit_transaction() ) {
				throw new Exception( __( 'The payment transaction could not be committed.', 'nxt-affiliate' ) );
			}
		} catch ( Exception $exception ) {
			$this->payment_dao->rollback_transaction();
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( $exception->getMessage() );
		}

		$this->payment_dao->release_payment_lock( $lock_name );

		foreach ( $created_payment_ids as $payment_id ) {
			$payment = $this->payment_dao->get_payment( $payment_id );

			if ( is_array( $payment ) ) {
				$this->dispatch_payment_event(
					'payment_created',
					$payment,
					array(
						'status' => 'draft',
					)
				);
			}
		}

		return NXTAF_Response::success(
			__( 'Draft payments created.', 'nxt-affiliate' ),
			array(
				'payment_ids'              => $created_payment_ids,
				'payments_created'         => count( $created_payment_ids ),
				'affiliates_processed'     => isset( $summary['affiliate_count'] ) ? (int) $summary['affiliate_count'] : count( $groups ),
				'commissions_included'     => isset( $summary['commission_count'] ) ? (int) $summary['commission_count'] : 0,
				'total_payable_amount'     => isset( $summary['total_payable_amount'] ) ? (float) $summary['total_payable_amount'] : 0,
				'total_adjustment_amount'  => $this->round_amount( ( isset( $payment_data['adjustment_amount'] ) ? (float) $payment_data['adjustment_amount'] : 0 ) * count( $created_payment_ids ) ),
				'total_net_payable_amount' => $this->round_amount(
					( isset( $summary['total_payable_amount'] ) ? (float) $summary['total_payable_amount'] : 0 ) +
						( ( isset( $payment_data['adjustment_amount'] ) ? (float) $payment_data['adjustment_amount'] : 0 ) * count( $created_payment_ids ) )
				),
			)
		);
	}

	/**
	 * Create draft payments from a validated workspace request.
	 *
	 * @param  array $raw_input Raw POST payload.
	 * @return array<string, mixed>
	 */
	public function create_payments_from_request( $raw_input ) {
		$validation = $this->validator->validate_create_request( $raw_input );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$data = $validation['data'];

		if ( ! empty( $data['select_all_matching'] ) ) {
			$commission_ids = $this->commission_dao->get_eligible_commission_ids_for_payment( $this->prepare_workspace_query_args( $data['filters'] ) );
		} else {
			$commission_ids = isset( $data['commission_ids'] ) ? $data['commission_ids'] : array();
		}

		if ( empty( $commission_ids ) ) {
			return NXTAF_Response::error( __( 'No eligible commissions matched the current payout selection.', 'nxt-affiliate' ) );
		}

		return $this->create_payments_from_commissions(
			$commission_ids,
			array(
				'payment_method'    => isset( $data['payment_method'] ) ? $data['payment_method'] : '',
				'adjustment_amount' => isset( $data['adjustment_amount'] ) ? (float) $data['adjustment_amount'] : 0,
				'adjustment_reason' => isset( $data['adjustment_reason'] ) ? $data['adjustment_reason'] : '',
				'notes'             => isset( $data['notes'] ) ? $data['notes'] : '',
				'payment_origin'    => 'payout_batch',
				'filters'           => $this->prepare_workspace_query_args( $data['filters'] ),
			)
		);
	}

	/**
	 * Update editable draft-payment fields.
	 *
	 * @param  array $raw_input Raw request payload.
	 * @return array<string, mixed>
	 */
	public function update_draft_payment( $raw_input ) {
		$validation = $this->validator->validate_draft_update_request( $raw_input );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$payment_id = $validation['data']['id'];
		$lock_name  = $this->payment_dao->acquire_payment_lock( 'update_' . $payment_id, 10 );

		if ( '' === $lock_name ) {
			return NXTAF_Response::error( __( 'This payment is already being updated. Please wait a moment and try again.', 'nxt-affiliate' ) );
		}

		$payment = $this->payment_dao->get_payment( $payment_id );

		if ( empty( $payment ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'Payment not found.', 'nxt-affiliate' ) );
		}

		if ( 'draft' !== ( isset( $payment['status'] ) ? $payment['status'] : '' ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'Only draft payments can be edited through this workflow.', 'nxt-affiliate' ) );
		}

		$existing_adjustment = $this->round_amount( isset( $payment['adjustment_amount'] ) ? $payment['adjustment_amount'] : 0 );
		$new_adjustment      = $this->round_amount( $validation['data']['adjustment_amount'] );
		$adjustment_changed  = $existing_adjustment !== $new_adjustment;
		$adjustment_reason   = isset( $validation['data']['adjustment_reason'] ) ? trim( (string) $validation['data']['adjustment_reason'] ) : '';
		$gross_amount        = $this->round_amount( isset( $payment['gross_amount'] ) ? $payment['gross_amount'] : 0 );
		$net_amount          = $this->round_amount( $gross_amount + $new_adjustment );

		if ( $adjustment_changed && '' === $adjustment_reason ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'An adjustment reason is required when the draft adjustment amount changes.', 'nxt-affiliate' ) );
		}

		if ( $net_amount < 0 ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'The payout adjustment would make this draft payment negative. Reduce the deduction before saving.', 'nxt-affiliate' ) );
		}

		$update_data = array(
			'payment_method'    => isset( $validation['data']['payment_method'] ) ? $validation['data']['payment_method'] : '',
			'adjustment_amount' => $new_adjustment,
			'net_amount'        => $net_amount,
			'notes'             => isset( $validation['data']['notes'] ) ? $validation['data']['notes'] : '',
			'updated_at'        => NXTAF_Datetime_Helper::get_current_utc_mysql(),
		);

		if ( $adjustment_changed ) {
			$update_data['adjustment_reason'] = $adjustment_reason;
		}

		$updated = $this->payment_dao->update_payment( $payment_id, $update_data );
		$this->payment_dao->release_payment_lock( $lock_name );

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The draft payment could not be updated.', 'nxt-affiliate' ) );
		}

		$payment = $this->payment_dao->get_payment( $payment_id );
		$this->dispatch_payment_event(
			'payment_updated',
			is_array( $payment ) ? $payment : array(),
			array(
				'adjustment_changed'      => $adjustment_changed,
				'previous_adjustment'     => $existing_adjustment,
				'updated_adjustment'      => $new_adjustment,
				'updated_payment_method'  => isset( $update_data['payment_method'] ) ? $update_data['payment_method'] : '',
				'updated_adjustment_note' => $adjustment_changed ? $adjustment_reason : '',
			)
		);

		return NXTAF_Response::success( __( 'Draft payment updated.', 'nxt-affiliate' ), array( 'payment' => $payment ) );
	}

	/**
	 * Validate commissions for payout creation and group them by affiliate.
	 *
	 * @param  int[] $commission_ids Commission IDs.
	 * @param  array $payment_data   Sanitized payment data.
	 * @return array<string, mixed>
	 */
	public function validate_commissions_for_payment( $commission_ids, $payment_data = array() ) {
		$commission_ids = $this->sanitize_id_list( $commission_ids );
		$payment_data   = is_array( $payment_data ) ? $payment_data : array();

		if ( empty( $commission_ids ) ) {
			return NXTAF_Response::error( __( 'Select at least one eligible commission before creating payments.', 'nxt-affiliate' ) );
		}

		$commissions = $this->commission_dao->get_eligible_commissions_by_ids_for_payment( $commission_ids );

		if ( count( $commissions ) !== count( $commission_ids ) ) {
			return NXTAF_Response::error( __( 'One or more selected commissions are no longer eligible for payout. Please refresh the workspace and try again.', 'nxt-affiliate' ) );
		}

		$groups  = array();
		$summary = array(
			'commission_count'         => 0,
			'partial_refund_count'     => 0,
			'affiliate_count'          => 0,
			'total_original_amount'    => 0.0,
			'total_invalidated_amount' => 0.0,
			'total_payable_amount'     => 0.0,
		);

		foreach ( $commissions as $commission ) {
			$affiliate_id = isset( $commission['affiliate_id'] ) ? absint( $commission['affiliate_id'] ) : 0;

			if ( $affiliate_id < 1 ) {
				return NXTAF_Response::error( __( 'Every payout commission must belong to an affiliate.', 'nxt-affiliate' ) );
			}

			if ( ! isset( $groups[ $affiliate_id ] ) ) {
				$groups[ $affiliate_id ] = array(
					'affiliate_id'          => $affiliate_id,
					'affiliate_label'       => $this->build_affiliate_label_from_values(
						isset( $commission['affiliate_name'] ) ? (string) $commission['affiliate_name'] : '',
						isset( $commission['affiliate_number_label'] ) ? (string) $commission['affiliate_number_label'] : ''
					),
					'currency'              => isset( $commission['currency'] ) ? (string) $commission['currency'] : '',
					'gross_amount'          => 0.0,
					'commission_count'      => 0,
					'partial_refund_count'  => 0,
					'original_amount_total' => 0.0,
					'invalidated_total'     => 0.0,
					'commissions'           => array(),
				);
			}

			if ( ! isset( $summary['selected_currency'] ) ) {
				$summary['selected_currency'] = (string) $commission['currency'];
			}

			if ( '' !== $summary['selected_currency'] && '' !== (string) $commission['currency'] && $summary['selected_currency'] !== (string) $commission['currency'] ) {
				return NXTAF_Response::error( __( 'Selected commissions contain multiple currencies. Filter by one currency and create separate payouts.', 'nxt-affiliate' ) );
			}

			$groups[ $affiliate_id ]['currency']               = '' !== $groups[ $affiliate_id ]['currency'] ? $groups[ $affiliate_id ]['currency'] : (string) $commission['currency'];
			$groups[ $affiliate_id ]['gross_amount']          += (float) $commission['commission_amount'];
			$groups[ $affiliate_id ]['commission_count']      += 1;
			$groups[ $affiliate_id ]['partial_refund_count']  += ( (float) $commission['invalidated_amount'] > 0 ? 1 : 0 );
			$groups[ $affiliate_id ]['original_amount_total'] += (float) $commission['original_amount'];
			$groups[ $affiliate_id ]['invalidated_total']     += (float) $commission['invalidated_amount'];
			$groups[ $affiliate_id ]['commissions'][]          = $commission;

			$summary['commission_count']         += 1;
			$summary['partial_refund_count']     += ( (float) $commission['invalidated_amount'] > 0 ? 1 : 0 );
			$summary['total_original_amount']    += (float) $commission['original_amount'];
			$summary['total_invalidated_amount'] += (float) $commission['invalidated_amount'];
			$summary['total_payable_amount']     += (float) $commission['commission_amount'];
		}

		$summary['affiliate_count'] = count( $groups );
		$adjustment_amount          = isset( $payment_data['adjustment_amount'] ) ? $this->round_amount( $payment_data['adjustment_amount'] ) : 0.0;

		foreach ( $groups as $affiliate_id => $group ) {
			$groups[ $affiliate_id ]['gross_amount'] = $this->round_amount( $group['gross_amount'] );
			$groups[ $affiliate_id ]['net_amount']   = $this->round_amount( $groups[ $affiliate_id ]['gross_amount'] + $adjustment_amount );

			if ( $groups[ $affiliate_id ]['net_amount'] < 0 ) {
				return NXTAF_Response::error(
					sprintf(
					/* translators: %s: affiliate label */
						__( 'The payout adjustment would make the draft payment for %s negative. Reduce the deduction or split the batch differently.', 'nxt-affiliate' ),
						$group['affiliate_label']
					)
				);
			}
		}

		return NXTAF_Response::success(
			'',
			array(
				'groups'  => array_values( $groups ),
				'summary' => array(
					'commission_count'         => (int) $summary['commission_count'],
					'partial_refund_count'     => (int) $summary['partial_refund_count'],
					'affiliate_count'          => (int) $summary['affiliate_count'],
					'total_original_amount'    => $this->round_amount( $summary['total_original_amount'] ),
					'total_invalidated_amount' => $this->round_amount( $summary['total_invalidated_amount'] ),
					'total_payable_amount'     => $this->round_amount( $summary['total_payable_amount'] ),
				),
			)
		);
	}

	/**
	 * Mark one payment as paid.
	 *
	 * @param  int    $payment_id       Payment ID.
	 * @param  string $payment_method   Payment method.
	 * @param  string $reference_number Settlement reference number.
	 * @param  string $note             Optional payment note.
	 * @param  int    $user_id          Optional user ID.
	 * @return array<string, mixed>
	 * @throws Exception When the settlement transaction cannot be completed.
	 */
	public function mark_payment_paid( $payment_id, $payment_method, $reference_number, $note = '', $user_id = 0 ) {
		$validation = $this->validator->validate_mark_paid_request( $payment_id, $payment_method, $reference_number, $note );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$payment_id = $validation['data']['id'];
		$lock_name  = $this->payment_dao->acquire_payment_lock( 'settle_' . $payment_id, 10 );

		if ( '' === $lock_name ) {
			return NXTAF_Response::error( __( 'This payment is already being updated. Please wait a moment and try again.', 'nxt-affiliate' ) );
		}

		$payment = $this->payment_dao->get_payment( $payment_id );

		if ( empty( $payment ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'Payment not found.', 'nxt-affiliate' ) );
		}

		if ( ! in_array( isset( $payment['status'] ) ? $payment['status'] : '', array( 'draft', 'hold', 'processing' ), true ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'Only draft, hold, or processing payments can be marked as paid.', 'nxt-affiliate' ) );
		}

		$items = $this->payment_item_dao->get_payment_items_by_payment_id( $payment_id );

		if ( empty( $items ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'No commissions are linked to this payment.', 'nxt-affiliate' ) );
		}

		$settlement = $this->validate_payment_items_for_settlement( $payment, $items );

		if ( ! NXTAF_Response::is_success( $settlement ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return $settlement;
		}

		if ( ! $this->payment_dao->begin_transaction() ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'The payment transaction could not be started.', 'nxt-affiliate' ) );
		}

		$timestamp = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$user_id   = absint( $user_id ) > 0 ? absint( $user_id ) : get_current_user_id();

		try {
			$updated_notes = isset( $payment['notes'] ) ? (string) $payment['notes'] : '';

			if ( '' !== $validation['data']['notes'] ) {
				$updated_notes = $this->append_note( $updated_notes, $validation['data']['notes'] );
			}

			$payment_updated = $this->payment_dao->update_payment(
				$payment_id,
				array(
					'status'           => 'paid',
					'payment_method'   => $validation['data']['payment_method'],
					'reference_number' => $validation['data']['reference_number'],
					'notes'            => $updated_notes,
					'paid_at'          => $timestamp,
					'paid_by'          => $user_id,
					'updated_at'       => $timestamp,
				)
			);

			if ( ! $payment_updated ) {
				throw new Exception( __( 'The payment could not be marked as paid.', 'nxt-affiliate' ) );
			}

			foreach ( $settlement['data']['commissions'] as $commission ) {
				$commission_id = isset( $commission['id'] ) ? absint( $commission['id'] ) : 0;

				if ( $commission_id < 1 ) {
					throw new Exception( __( 'A linked commission could not be loaded for settlement.', 'nxt-affiliate' ) );
				}

				$updated = $this->commission_dao->update_commission(
					$commission_id,
					array(
						'status'     => 'paid',
						'paid_at'    => $timestamp,
						'paid_by'    => $user_id,
						'updated_at' => $timestamp,
					)
				);

				if ( ! $updated ) {
						throw new Exception( __( 'One or more linked commissions could not be marked as paid.', 'nxt-affiliate' ) );
				}
			}

			if ( ! $this->payment_dao->commit_transaction() ) {
				throw new Exception( __( 'The payment transaction could not be committed.', 'nxt-affiliate' ) );
			}
		} catch ( Exception $exception ) {
			$this->payment_dao->rollback_transaction();
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( $exception->getMessage() );
		}

		$this->payment_dao->release_payment_lock( $lock_name );

		$payment     = $this->payment_dao->get_payment( $payment_id );
		$commissions = $this->commission_dao->get_commissions_by_ids( wp_list_pluck( $settlement['data']['commissions'], 'id' ) );

		foreach ( $commissions as $commission ) {
			$this->dispatch_payment_event(
				'commission_paid',
				$commission,
				array(
					'payment_id'     => $payment_id,
					'payment_number' => isset( $payment['payment_number'] ) ? $payment['payment_number'] : '',
				)
			);
		}

		$this->dispatch_payment_event(
			'payment_paid',
			is_array( $payment ) ? $payment : array(),
			array(
				'commission_ids' => wp_list_pluck( $commissions, 'id' ),
			)
		);

		return NXTAF_Response::success( __( 'Payment marked as paid.', 'nxt-affiliate' ), array( 'payment' => $payment ) );
	}

	/**
	 * Cancel one draft or processing payment.
	 *
	 * @param  int    $payment_id Payment ID.
	 * @param  string $reason     Optional cancellation reason.
	 * @return array<string, mixed>
	 */
	public function cancel_payment( $payment_id, $reason = '' ) {
		$validation = $this->validator->validate_cancel_request( $payment_id, $reason );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$payment_id = $validation['data']['id'];
		$lock_name  = $this->payment_dao->acquire_payment_lock( 'cancel_' . $payment_id, 10 );

		if ( '' === $lock_name ) {
			return NXTAF_Response::error( __( 'This payment is already being updated. Please wait a moment and try again.', 'nxt-affiliate' ) );
		}

		$payment = $this->payment_dao->get_payment( $payment_id );

		if ( empty( $payment ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'Payment not found.', 'nxt-affiliate' ) );
		}

		if ( ! in_array( isset( $payment['status'] ) ? $payment['status'] : '', array( 'draft', 'hold', 'processing' ), true ) ) {
			$this->payment_dao->release_payment_lock( $lock_name );
			return NXTAF_Response::error( __( 'Only draft, hold, or processing payments can be cancelled.', 'nxt-affiliate' ) );
		}

		$meta = NXTAF_Json_Helper::decode( isset( $payment['meta_json'] ) ? $payment['meta_json'] : '{}', array() );

		if ( '' !== $validation['data']['reason'] ) {
			$meta['cancel_reason'] = $validation['data']['reason'];
		}

		$updated = $this->payment_dao->update_payment(
			$payment_id,
			array(
				'status'       => 'cancelled',
				'cancelled_at' => NXTAF_Datetime_Helper::get_current_utc_mysql(),
				'cancelled_by' => get_current_user_id(),
				'meta_json'    => NXTAF_Json_Helper::encode( $meta ),
				'updated_at'   => NXTAF_Datetime_Helper::get_current_utc_mysql(),
			)
		);

		$this->payment_dao->release_payment_lock( $lock_name );

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The payment could not be cancelled.', 'nxt-affiliate' ) );
		}

		$payment = $this->payment_dao->get_payment( $payment_id );
		$this->dispatch_payment_event(
			'payment_cancelled',
			is_array( $payment ) ? $payment : array(),
			array(
				'cancel_reason' => $validation['data']['reason'],
			)
		);

		return NXTAF_Response::success( __( 'Payment cancelled. Its linked commissions are available for future payouts again.', 'nxt-affiliate' ), array( 'payment' => $payment ) );
	}

	/**
	 * Get one payment context for the detail page.
	 *
	 * @param  int $payment_id Payment ID.
	 * @return array<string, mixed>|null
	 */
	public function get_payment_context( $payment_id ) {
		$payment = $this->payment_dao->get_payment( $payment_id );

		if ( empty( $payment ) ) {
			return null;
		}

		$items     = $this->payment_item_dao->get_payment_items_by_payment_id( $payment_id );
		$meta      = NXTAF_Json_Helper::decode( isset( $payment['meta_json'] ) ? $payment['meta_json'] : '{}', array() );
		$affiliate = $this->get_affiliate_summary( isset( $payment['affiliate_id'] ) ? absint( $payment['affiliate_id'] ) : 0 );

		if ( empty( $affiliate ) ) {
			$affiliate = array(
				'affiliate_number' => isset( $meta['affiliate_number_snapshot'] ) ? $meta['affiliate_number_snapshot'] : '',
				'full_name'        => isset( $meta['affiliate_name_snapshot'] ) ? $meta['affiliate_name_snapshot'] : '',
				'email'            => isset( $meta['affiliate_email_snapshot'] ) ? $meta['affiliate_email_snapshot'] : '',
			);
		}

		$payment['affiliate_name']         = isset( $affiliate['full_name'] ) ? (string) $affiliate['full_name'] : '';
		$payment['affiliate_number_label'] = isset( $affiliate['affiliate_number'] ) ? (string) $affiliate['affiliate_number'] : '';

		$payment = $this->hydrate_payment_for_detail( $payment );
		$items   = $this->hydrate_payment_items_for_detail( $items );

		return array(
			'payment'   => $payment,
			'affiliate' => $affiliate,
			'items'     => $items,
			'meta'      => $meta,
		);
	}

	/**
	 * Insert one grouped payment batch and its items inside an active transaction.
	 *
	 * @param  array  $group             Grouped commission payload.
	 * @param  array  $payment_data      Payment input.
	 * @param  array  $selection_summary Selection summary.
	 * @param  string $timestamp         UTC timestamp.
	 * @return int
	 */
	protected function insert_payment_group( $group, $payment_data, $selection_summary, $timestamp ) {
		$group_affiliate_id = isset( $group['affiliate_id'] ) ? absint( $group['affiliate_id'] ) : 0;

		if ( $group_affiliate_id < 1 ) {
			return 0;
		}

		$affiliate  = $this->get_affiliate_summary( $group_affiliate_id );
		$currency   = isset( $group['currency'] ) ? (string) $group['currency'] : '';
		$gross      = isset( $group['gross_amount'] ) ? $this->round_amount( $group['gross_amount'] ) : 0.0;
		$adjust     = isset( $payment_data['adjustment_amount'] ) ? $this->round_amount( $payment_data['adjustment_amount'] ) : 0.0;
		$net        = $this->round_amount( $gross + $adjust );
		$origin     = $this->normalize_payment_origin( isset( $payment_data['payment_origin'] ) ? $payment_data['payment_origin'] : '' );
		$meta       = array(
			'affiliate_number_snapshot'      => isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '',
			'affiliate_name_snapshot'        => isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : '',
			'affiliate_email_snapshot'       => isset( $affiliate['email'] ) ? $affiliate['email'] : '',
			'selection_summary'              => $selection_summary,
			'group_commission_count'         => isset( $group['commission_count'] ) ? (int) $group['commission_count'] : 0,
			'group_partial_refund_count'     => isset( $group['partial_refund_count'] ) ? (int) $group['partial_refund_count'] : 0,
			'group_original_amount_total'    => isset( $group['original_amount_total'] ) ? $this->round_amount( $group['original_amount_total'] ) : 0,
			'group_invalidated_amount_total' => isset( $group['invalidated_total'] ) ? $this->round_amount( $group['invalidated_total'] ) : 0,
			'group_gross_amount'             => $gross,
			'group_net_amount'               => $net,
			'adjustment_applies_per_batch'   => true,
			'payment_origin'                 => $origin,
			'created_from_workspace_filters' => isset( $payment_data['filters'] ) && is_array( $payment_data['filters'] ) ? $payment_data['filters'] : array(),
			'created_at'                     => $timestamp,
		);
		$payment_id = $this->payment_dao->insert_payment(
			array(
				'payment_number'        => $this->generate_temporary_payment_number(),
				'affiliate_id'          => $group_affiliate_id,
				'currency'              => $currency,
				'gross_amount'          => $gross,
				'adjustment_amount'     => $adjust,
				'adjustment_reason'     => isset( $payment_data['adjustment_reason'] ) ? $payment_data['adjustment_reason'] : '',
				'net_amount'            => $net,
				'status'                => 'draft',
				'payment_method'        => isset( $payment_data['payment_method'] ) ? $payment_data['payment_method'] : '',
				'reference_number'      => '',
				'notes'                 => isset( $payment_data['notes'] ) ? $payment_data['notes'] : '',
				'meta_json'             => NXTAF_Json_Helper::encode( $meta ),
				'processed_at'          => null,
				'cancelled_at'          => null,
				'cancelled_by'          => 0,
				'paid_at'               => null,
				'paid_by'               => 0,
				'created_at'            => $timestamp,
				'updated_at'            => $timestamp,
				'gateway'               => '',
				'gateway_batch_id'      => '',
				'external_payout_id'    => '',
				'fee_amount'            => 0,
				'exchange_rate'         => 0,
				'target_currency'       => '',
				'carryover_amount'      => 0,
				'reconciliation_amount' => 0,
				'balance_direction'     => '',
			)
		);

		if ( $payment_id < 1 ) {
			return 0;
		}

		$this->payment_dao->update_payment(
			$payment_id,
			array(
				'payment_number' => $this->format_payment_number( $payment_id ),
			)
		);

		foreach ( (array) $group['commissions'] as $commission ) {
			$commission_id = isset( $commission['id'] ) ? absint( $commission['id'] ) : 0;

			if ( $commission_id < 1 || null !== $this->payment_item_dao->commission_linked_to_payment( $commission_id, true ) ) {
				return 0;
			}

			$item_meta = array(
				'affiliate_id_snapshot'       => $group_affiliate_id,
				'amount_snapshot'             => isset( $commission['commission_amount'] ) ? $this->round_amount( $commission['commission_amount'] ) : 0,
				'currency_snapshot'           => $currency,
				'commission_number_snapshot'  => isset( $commission['commission_number'] ) ? $commission['commission_number'] : '',
				'order_id_snapshot'           => isset( $commission['order_id'] ) ? absint( $commission['order_id'] ) : 0,
				'commission_status_snapshot'  => isset( $commission['status'] ) ? $commission['status'] : '',
				'original_amount_snapshot'    => isset( $commission['original_amount'] ) ? $this->round_amount( $commission['original_amount'] ) : 0,
				'invalidated_amount_snapshot' => isset( $commission['invalidated_amount'] ) ? $this->round_amount( $commission['invalidated_amount'] ) : 0,
				'commission_amount_snapshot'  => isset( $commission['commission_amount'] ) ? $this->round_amount( $commission['commission_amount'] ) : 0,
				'coupon_code_snapshot'        => isset( $commission['coupon_code_snapshot'] ) ? $commission['coupon_code_snapshot'] : '',
				'customer_email_snapshot'     => isset( $commission['customer_email'] ) ? $commission['customer_email'] : '',
				'source_type_snapshot'        => isset( $commission['source_type'] ) ? $commission['source_type'] : '',
				'payment_origin_snapshot'     => $origin,
			);
			$item_id   = $this->payment_item_dao->insert_payment_item(
				array(
					'payment_id'                  => $payment_id,
					'commission_id'               => $commission_id,
					'affiliate_id'                => $group_affiliate_id,
					'amount'                      => isset( $commission['commission_amount'] ) ? $this->round_amount( $commission['commission_amount'] ) : 0,
					'currency'                    => $currency,
					'adjustment_amount'           => 0,
					'invalidated_amount_snapshot' => isset( $commission['invalidated_amount'] ) ? $this->round_amount( $commission['invalidated_amount'] ) : 0,
					'meta_json'                   => NXTAF_Json_Helper::encode( $item_meta ),
					'created_at'                  => $timestamp,
				)
			);

			if ( $item_id < 1 ) {
					return 0;
			}
		}

		return $payment_id;
	}

	/**
	 * Validate linked commissions before settlement.
	 *
	 * @param  array $payment Payment row.
	 * @param  array $items   Linked payment items.
	 * @return array<string, mixed>
	 */
	protected function validate_payment_items_for_settlement( $payment, $items ) {
		$commission_ids = wp_list_pluck( $items, 'commission_id' );
		$commissions    = $this->commission_dao->get_commissions_by_ids( $commission_ids );
		$indexed        = array();

		foreach ( $commissions as $commission ) {
			$commission_id = isset( $commission['id'] ) ? absint( $commission['id'] ) : 0;

			if ( $commission_id > 0 ) {
				$indexed[ $commission_id ] = $commission;
			}
		}

		foreach ( $items as $item ) {
			$commission_id = isset( $item['commission_id'] ) ? absint( $item['commission_id'] ) : 0;

			if ( $commission_id < 1 || ! isset( $indexed[ $commission_id ] ) ) {
				return NXTAF_Response::error( __( 'One or more linked commissions could not be loaded for settlement.', 'nxt-affiliate' ) );
			}

			$commission = $indexed[ $commission_id ];

			if ( 'approved' !== ( isset( $commission['status'] ) ? $commission['status'] : '' ) ) {
				return NXTAF_Response::error( __( 'This payout includes commissions that are no longer approved. Cancel the draft payment and create a new one from the current eligible balances.', 'nxt-affiliate' ) );
			}

			if ( isset( $payment['affiliate_id'] ) && absint( $payment['affiliate_id'] ) !== absint( isset( $commission['affiliate_id'] ) ? $commission['affiliate_id'] : 0 ) ) {
				return NXTAF_Response::error( __( 'This payout includes a commission that belongs to another affiliate.', 'nxt-affiliate' ) );
			}

			$payment_currency    = isset( $payment['currency'] ) ? (string) $payment['currency'] : '';
			$commission_currency = isset( $commission['currency'] ) ? (string) $commission['currency'] : '';

			if ( '' !== $payment_currency && $payment_currency !== $commission_currency ) {
				return NXTAF_Response::error( __( 'This payout includes a commission with a mismatched currency.', 'nxt-affiliate' ) );
			}

			if ( $this->round_amount( isset( $item['amount'] ) ? $item['amount'] : 0 ) !== $this->round_amount( isset( $commission['commission_amount'] ) ? $commission['commission_amount'] : 0 ) ) {
				return NXTAF_Response::error( __( 'One or more linked commissions changed after the payout was created. Cancel this draft payment and create a new one from the current payable balances.', 'nxt-affiliate' ) );
			}
		}

		return NXTAF_Response::success( '', array( 'commissions' => array_values( $indexed ) ) );
	}

	/**
	 * Hydrate one payment row for the admin list page.
	 *
	 * @param  array $payment Payment row.
	 * @return array<string, mixed>
	 */
	protected function hydrate_payment_for_list( $payment ) {
		$payment                    = is_array( $payment ) ? $payment : array();
		$currency                   = isset( $payment['currency'] ) ? (string) $payment['currency'] : '';
		$payment['status_label']    = NXTAF_Config::get_payment_status_label( isset( $payment['status'] ) ? $payment['status'] : '' );
		$payment['method_label']    = NXTAF_Config::get_payment_method_label( isset( $payment['payment_method'] ) ? $payment['payment_method'] : '' );
		$payment['affiliate_label'] = $this->build_affiliate_label_from_values(
			isset( $payment['affiliate_name'] ) ? (string) $payment['affiliate_name'] : '',
			isset( $payment['affiliate_number_label'] ) ? (string) $payment['affiliate_number_label'] : ''
		);

		if ( '' === $payment['affiliate_label'] ) {
			$meta = NXTAF_Json_Helper::decode( isset( $payment['meta_json'] ) ? $payment['meta_json'] : '{}', array() );

			$payment['affiliate_label'] = $this->build_affiliate_label_from_values(
				isset( $meta['affiliate_name_snapshot'] ) ? (string) $meta['affiliate_name_snapshot'] : '',
				isset( $meta['affiliate_number_snapshot'] ) ? (string) $meta['affiliate_number_snapshot'] : ''
			);
		}

		$payment['gross_display']      = $this->format_money( isset( $payment['gross_amount'] ) ? (float) $payment['gross_amount'] : 0, $currency );
		$payment['net_display']        = $this->format_money( isset( $payment['net_amount'] ) ? (float) $payment['net_amount'] : 0, $currency );
		$payment['adjustment_display'] = $this->format_money( isset( $payment['adjustment_amount'] ) ? (float) $payment['adjustment_amount'] : 0, $currency );
		$payment['paid_by_label']      = $this->get_user_label( isset( $payment['paid_by'] ) ? absint( $payment['paid_by'] ) : 0 );
		$payment['available_actions']  = $this->get_available_actions_for_status( isset( $payment['status'] ) ? $payment['status'] : '' );

		return $payment;
	}

	/**
	 * Hydrate one payment row for the detail page.
	 *
	 * @param  array $payment Payment row.
	 * @return array<string, mixed>
	 */
	protected function hydrate_payment_for_detail( $payment ) {
		$payment                       = $this->hydrate_payment_for_list( $payment );
		$payment['adjustment_reason']  = isset( $payment['adjustment_reason'] ) ? (string) $payment['adjustment_reason'] : '';
		$payment['hold_reason']        = isset( $payment['hold_reason'] ) ? (string) $payment['hold_reason'] : '';
		$payment['notes']              = isset( $payment['notes'] ) ? (string) $payment['notes'] : '';
		$payment['payment_method_raw'] = isset( $payment['payment_method'] ) ? (string) $payment['payment_method'] : '';
		$payment['adjustment_raw']     = number_format( isset( $payment['adjustment_amount'] ) ? (float) $payment['adjustment_amount'] : 0, 2, '.', '' );
		$payment['notes_raw']          = isset( $payment['notes'] ) ? (string) $payment['notes'] : '';
		$payment['is_draft_editable']  = ( isset( $payment['status'] ) ? $payment['status'] : '' ) === 'draft';
		$payment['paid_at_display']    = NXTAF_Datetime_Helper::format_utc_datetime_for_site( isset( $payment['paid_at'] ) ? $payment['paid_at'] : '' );
		$payment['created_at_display'] = NXTAF_Datetime_Helper::format_utc_datetime_for_site( isset( $payment['created_at'] ) ? $payment['created_at'] : '' );

		return $payment;
	}

	/**
	 * Hydrate payment items for the detail page.
	 *
	 * @param  array $items Payment items.
	 * @return array<int, array<string, mixed>>
	 */
	protected function hydrate_payment_items_for_detail( $items ) {
		$hydrated = array();

		foreach ( (array) $items as $item ) {
			$meta                       = NXTAF_Json_Helper::decode( isset( $item['meta_json'] ) ? $item['meta_json'] : '{}', array() );
			$item['commission_number']  = ! empty( $item['commission_number'] ) ? $item['commission_number'] : ( isset( $meta['commission_number_snapshot'] ) ? $meta['commission_number_snapshot'] : '' );
			$item['order_id']           = ! empty( $item['order_id'] ) ? $item['order_id'] : ( isset( $meta['order_id_snapshot'] ) ? $meta['order_id_snapshot'] : 0 );
			$item['commission_status']  = ! empty( $item['commission_status'] ) ? $item['commission_status'] : ( isset( $meta['commission_status_snapshot'] ) ? $meta['commission_status_snapshot'] : '' );
			$item['status_label']       = NXTAF_Config::get_commission_status_label( isset( $item['commission_status'] ) ? $item['commission_status'] : '' );
			$item['amount_display']     = $this->format_money( isset( $item['amount'] ) ? (float) $item['amount'] : 0, isset( $item['currency'] ) ? $item['currency'] : '' );
			$item['order_edit_url']     = $this->get_order_edit_url( isset( $item['order_id'] ) ? absint( $item['order_id'] ) : 0 );
			$item['has_partial_refund'] = (float) ( isset( $item['invalidated_amount_snapshot'] ) ? $item['invalidated_amount_snapshot'] : 0 ) > 0;
			$hydrated[]                 = $item;
		}

		return $hydrated;
	}

	/**
	 * Hydrate one eligible commission row for the workspace.
	 *
	 * @param  array $commission Commission row.
	 * @return array<string, mixed>
	 */
	protected function hydrate_workspace_commission( $commission ) {
		$commission                         = is_array( $commission ) ? $commission : array();
		$currency                           = isset( $commission['currency'] ) ? (string) $commission['currency'] : '';
		$commission['affiliate_label']      = $this->build_affiliate_label_from_values(
			isset( $commission['affiliate_name'] ) ? (string) $commission['affiliate_name'] : '',
			isset( $commission['affiliate_number_label'] ) ? (string) $commission['affiliate_number_label'] : ''
		);
		$commission['original_display']     = $this->format_money( isset( $commission['original_amount'] ) ? (float) $commission['original_amount'] : 0, $currency );
		$commission['invalidated_display']  = $this->format_money( isset( $commission['invalidated_amount'] ) ? (float) $commission['invalidated_amount'] : 0, $currency );
		$commission['payable_display']      = $this->format_money( isset( $commission['commission_amount'] ) ? (float) $commission['commission_amount'] : 0, $currency );
		$commission['status_label']         = NXTAF_Config::get_commission_status_label( isset( $commission['status'] ) ? $commission['status'] : '' );
		$commission['source_label']         = NXTAF_Config::get_tracking_source_type_label( isset( $commission['source_type'] ) ? $commission['source_type'] : '' );
		$commission['has_partial_refund']   = (float) $commission['invalidated_amount'] > 0;
		$commission['created_at_display']   = NXTAF_Datetime_Helper::format_utc_datetime_for_site( isset( $commission['created_at'] ) ? $commission['created_at'] : '' );
		$commission['approved_at_display']  = NXTAF_Datetime_Helper::format_utc_datetime_for_site( isset( $commission['approved_at'] ) ? $commission['approved_at'] : '' );
		$commission['coupon_code_snapshot'] = NXTAF_Config::format_coupon_code_for_display( isset( $commission['coupon_code_snapshot'] ) ? $commission['coupon_code_snapshot'] : '' );

		return $commission;
	}

	/**
	 * Build a readable affiliate label from snapshot values.
	 *
	 * @param  string $affiliate_name   Affiliate name.
	 * @param  string $affiliate_number Affiliate number.
	 * @return string
	 */
	protected function build_affiliate_label_from_values( $affiliate_name, $affiliate_number ) {
		$affiliate_name   = trim( (string) $affiliate_name );
		$affiliate_number = trim( (string) $affiliate_number );

		if ( '' === $affiliate_name && '' === $affiliate_number ) {
			return __( 'Unknown affiliate', 'nxt-affiliate' );
		}

		if ( '' === $affiliate_number ) {
			return $affiliate_name;
		}

		if ( '' === $affiliate_name ) {
			return $affiliate_number;
		}

		return sprintf( '%1$s (%2$s)', $affiliate_name, $affiliate_number );
	}

	/**
	 * Build an admin-friendly affiliate option label.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return string
	 */
	protected function build_affiliate_option_label( $affiliate ) {
		$label = $this->build_affiliate_label_from_values(
			isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : '',
			isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : ''
		);

		if ( ! empty( $affiliate['is_trashed'] ) ) {
			return $label . ' - ' . __( 'Trashed', 'nxt-affiliate' );
		}

		$status = isset( $affiliate['affiliate_status'] ) ? sanitize_key( (string) $affiliate['affiliate_status'] ) : '';

		if ( '' !== $status && 'active' !== $status ) {
			return $label . ' - ' . NXTAF_Config::get_affiliate_status_label( $status );
		}

		return $label;
	}

	/**
	 * Get available row actions for one payment status.
	 *
	 * @param  string $status Payment status.
	 * @return array<string, string>
	 */
	protected function get_available_actions_for_status( $status ) {
		$status  = sanitize_key( (string) $status );
		$actions = array(
			'view' => __( 'View', 'nxt-affiliate' ),
		);

		switch ( $status ) {
			case 'draft':
				$actions['mark_paid']    = __( 'Mark as Paid', 'nxt-affiliate' );
				$actions['move_to_hold'] = __( 'Move to Hold', 'nxt-affiliate' );
				$actions['cancel']       = __( 'Cancel Payment', 'nxt-affiliate' );
				break;

			case 'hold':
				$actions['mark_paid'] = __( 'Mark as Paid', 'nxt-affiliate' );
				$actions['resume']    = __( 'Resume', 'nxt-affiliate' );
				$actions['cancel']    = __( 'Cancel Payment', 'nxt-affiliate' );
				break;

			case 'processing':
				$actions['mark_paid']    = __( 'Mark as Paid', 'nxt-affiliate' );
				$actions['move_to_hold'] = __( 'Move to Hold', 'nxt-affiliate' );
				$actions['cancel']       = __( 'Cancel Payment', 'nxt-affiliate' );
				break;
		}

		return $actions;
	}

	/**
	 * Determine whether one payment status can transition to another.
	 *
	 * @param  string $current_status Current payment status.
	 * @param  string $target_status  Target payment status.
	 * @return bool
	 */
	protected function can_transition_payment_status( $current_status, $target_status ) {
		$current_status = sanitize_key( (string) $current_status );
		$target_status  = sanitize_key( (string) $target_status );
		$transitions    = array(
			'draft'      => array( 'hold', 'processing', 'paid', 'cancelled' ),
			'hold'       => array( 'draft', 'processing', 'paid', 'cancelled' ),
			'processing' => array( 'hold', 'paid', 'cancelled' ),
			'paid'       => array(),
			'cancelled'  => array(),
		);

		if ( ! isset( $transitions[ $current_status ] ) ) {
			return false;
		}

		return in_array( $target_status, $transitions[ $current_status ], true );
	}

	/**
	 * Get a cached affiliate summary.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return array<string, mixed>|null
	 */
	protected function get_affiliate_summary( $affiliate_id ) {
		$affiliate_id = absint( $affiliate_id );

		if ( $affiliate_id < 1 ) {
			return null;
		}

		if ( array_key_exists( $affiliate_id, $this->affiliate_cache ) ) {
			return false === $this->affiliate_cache[ $affiliate_id ] ? null : $this->affiliate_cache[ $affiliate_id ];
		}

		$affiliate = $this->affiliate_dao->get_affiliate(
			$affiliate_id,
			true,
			array(
				'id',
				'affiliate_number',
				'full_name',
				'email',
				'affiliate_status',
				'is_trashed',
			)
		);

		if ( empty( $affiliate ) ) {
			$this->affiliate_cache[ $affiliate_id ] = false;
			return null;
		}

		$this->affiliate_cache[ $affiliate_id ] = $affiliate;

		return $affiliate;
	}

	/**
	 * Get a display label for a WordPress user ID.
	 *
	 * @param  int $user_id User ID.
	 * @return string
	 */
	protected function get_user_label( $user_id ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return __( 'System', 'nxt-affiliate' );
		}

		if ( isset( $this->user_label_cache[ $user_id ] ) ) {
			return $this->user_label_cache[ $user_id ];
		}

		$user  = get_userdata( $user_id );
		$label = $user instanceof WP_User
		? ( '' !== $user->display_name ? $user->display_name : $user->user_login )
		: sprintf(
		/* translators: %d: user ID */
			__( 'User #%d', 'nxt-affiliate' ),
			$user_id
		);

		$this->user_label_cache[ $user_id ] = $label;

		return $label;
	}

	/**
	 * Format a money value for admin display.
	 *
	 * @param  float  $amount   Amount.
	 * @param  string $currency Currency code.
	 * @return string
	 */
	protected function format_money( $amount, $currency ) {
		$amount   = $this->round_amount( $amount );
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
	 * Round a decimal value for database-safe storage.
	 *
	 * @param  float $value Decimal value.
	 * @return float
	 */
	protected function round_amount( $value ) {
		return round( (float) $value, 6 );
	}

	/**
	 * Normalize the stored payment-origin marker.
	 *
	 * @param  string $origin Raw origin value.
	 * @return string
	 */
	protected function normalize_payment_origin( $origin ) {
		$origin = sanitize_key( (string) $origin );

		if ( 'direct_commission_settlement' === $origin ) {
			return $origin;
		}

		return 'payout_batch';
	}

	/**
	 * Get a WooCommerce admin order-edit URL.
	 *
	 * @param  int $order_id Order ID.
	 * @return string
	 */
	protected function get_order_edit_url( $order_id ) {
		$order_id = absint( $order_id );

		if ( $order_id < 1 || ! function_exists( 'wc_get_order' ) || ! wc_get_order( $order_id ) ) {
			return '';
		}

		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return add_query_arg(
				array(
					'page'   => 'wc-orders',
					'action' => 'edit',
					'id'     => $order_id,
				),
				admin_url( 'admin.php' )
			);
		}

		return add_query_arg(
			array(
				'post'   => $order_id,
				'action' => 'edit',
			),
			admin_url( 'post.php' )
		);
	}

	/**
	 * Append a note to an existing note field.
	 *
	 * @param  string $existing Existing note.
	 * @param  string $addition Additional note.
	 * @return string
	 */
	protected function append_note( $existing, $addition ) {
		$existing = trim( (string) $existing );
		$addition = trim( (string) $addition );

		if ( '' === $addition ) {
			return $existing;
		}

		if ( '' === $existing ) {
			return $addition;
		}

		return $existing . "\n\n" . $addition;
	}

	/**
	 * Dispatch a payment-related audit event.
	 *
	 * @param  string $event   Event key.
	 * @param  array  $subject Event subject.
	 * @param  array  $context Event context.
	 * @return void
	 */
	protected function dispatch_payment_event( $event, $subject, $context = array() ) {
		if ( $this->audit_service instanceof NXTAF_Audit_Service && method_exists( $this->audit_service, $event ) ) {
			$this->audit_service->{$event}( $subject, $context );
			return;
		}

		do_action( 'nxtaf_audit_event', $event, $subject, $context );
		do_action( 'nxtaf_' . $event, $subject, $context );
	}

	/**
	 * Format the final payment number.
	 *
	 * @param  int $payment_id Payment ID.
	 * @return string
	 */
	protected function format_payment_number( $payment_id ) {
		$padding = max( 1, NXTAF_Config::get_payment_number_padding() );

		return NXTAF_Config::get_payment_number_prefix() . str_pad( (string) absint( $payment_id ), $padding, '0', STR_PAD_LEFT );
	}

	/**
	 * Generate a temporary payment number.
	 *
	 * @return string
	 */
	protected function generate_temporary_payment_number() {
		return 'TEMP-PAY-' . gmdate( 'YmdHis' ) . '-' . wp_generate_password( 4, false, false );
	}

	/**
	 * Sanitize a list of integer IDs.
	 *
	 * @param  mixed $ids Raw IDs.
	 * @return int[]
	 */
	protected function sanitize_id_list( $ids ) {
		return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
	}
}
