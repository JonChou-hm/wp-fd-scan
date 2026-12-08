<?php
/**
 * Commission business logic.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Commission_Service
 */
class NXTAF_Commission_Service {


	/**
	 * Commission DAO.
	 *
	 * @var NXTAF_Commission_DAO
	 */
	protected $commission_dao;

	/**
	 * Commission validator.
	 *
	 * @var NXTAF_Commission_Validator
	 */
	protected $validator;

	/**
	 * Tracking DAO.
	 *
	 * @var NXTAF_Tracking_DAO
	 */
	protected $tracking_dao;

	/**
	 * Affiliate DAO.
	 *
	 * @var NXTAF_Affiliate_DAO
	 */
	protected $affiliate_dao;

	/**
	 * Identity resolver.
	 *
	 * @var NXTAF_Affiliate_Identity_Resolver|null
	 */
	protected $identity_resolver;

	/**
	 * Audit service.
	 *
	 * @var NXTAF_Audit_Service|null
	 */
	protected $audit_service;

	/**
	 * Payment service.
	 *
	 * @var NXTAF_Payment_Service|null
	 */
	protected $payment_service;

	/**
	 * Payment-item DAO.
	 *
	 * @var NXTAF_Payment_Item_DAO|null
	 */
	protected $payment_item_dao;

	/**
	 * Affiliate summary cache.
	 *
	 * @var array<int, array<string, mixed>|false>
	 */
	protected $affiliate_cache = array();

	/**
	 * Tracking cache.
	 *
	 * @var array<int, array<string, mixed>|false>
	 */
	protected $tracking_cache = array();

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Commission_DAO              $commission_dao    Commission DAO.
	 * @param NXTAF_Commission_Validator        $validator         Commission validator.
	 * @param NXTAF_Tracking_DAO                $tracking_dao      Tracking DAO.
	 * @param NXTAF_Affiliate_DAO               $affiliate_dao     Affiliate DAO.
	 * @param NXTAF_Affiliate_Identity_Resolver $identity_resolver Identity resolver.
	 * @param NXTAF_Audit_Service               $audit_service     Audit service.
	 * @param NXTAF_Payment_Service|null        $payment_service   Payment service.
	 * @param NXTAF_Payment_Item_DAO|null       $payment_item_dao  Payment-item DAO.
	 */
	public function __construct( $commission_dao, $validator, $tracking_dao, $affiliate_dao, $identity_resolver = null, $audit_service = null, $payment_service = null, $payment_item_dao = null ) {
		$this->commission_dao    = $commission_dao;
		$this->validator         = $validator;
		$this->tracking_dao      = $tracking_dao;
		$this->affiliate_dao     = $affiliate_dao;
		$this->identity_resolver = $identity_resolver;
		$this->audit_service     = $audit_service;
		$this->payment_service   = $payment_service;
		$this->payment_item_dao  = $payment_item_dao;
	}

	/**
	 * Determine whether WooCommerce order APIs are available.
	 *
	 * @return bool
	 */
	public function is_woocommerce_available() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_order' ) && class_exists( 'WC_Order' );
	}

	/**
	 * Get the admin notice shown when WooCommerce is unavailable.
	 *
	 * @return string
	 */
	public function get_woocommerce_notice() {
		if ( $this->is_woocommerce_available() ) {
			return '';
		}

		return __( 'WooCommerce must be active to generate or adjust affiliate commissions. Existing commission records remain visible, but new generation and refund adjustments cannot run until WooCommerce is available again.', 'nxt-affiliate' );
	}

	/**
	 * Prepare commission list query arguments.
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
	 * Get commission rows for the admin list page.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_commissions( $args ) {
		$list          = $this->commission_dao->get_commissions( $args );
		$items         = isset( $list['items'] ) ? $list['items'] : array();
		$meta          = $this->get_list_snapshot_meta( $items );
		$payment_links = $this->get_active_payment_links_for_commissions( wp_list_pluck( $items, 'id' ) );

		foreach ( $list['items'] as $index => $commission ) {
			$commission_id           = isset( $commission['id'] ) ? absint( $commission['id'] ) : 0;
			$list['items'][ $index ] = $this->hydrate_commission_for_list(
				$commission,
				isset( $meta[ $commission_id ] ) ? $meta[ $commission_id ] : array(),
				isset( $payment_links[ $commission_id ] ) ? $payment_links[ $commission_id ] : array()
			);
		}

		return $list;
	}

	/**
	 * Count commission rows by tab.
	 *
	 * @return array<string, int>
	 */
	public function count_commissions_by_status() {
		return $this->commission_dao->count_commissions_by_status();
	}

	/**
	 * Get saved column preferences for the current admin user.
	 *
	 * @param  int $user_id User ID.
	 * @return string[]
	 */
	public function get_column_preferences( $user_id ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return NXTAF_Config::get_default_commission_columns();
		}

		$columns = get_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'commission_visible_columns' ), true );

		if ( ! is_array( $columns ) ) {
			return NXTAF_Config::get_default_commission_columns();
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
		update_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'commission_visible_columns' ), $columns );

		return NXTAF_Response::success(
			__( 'Column preferences saved.', 'nxt-affiliate' ),
			array(
				'columns' => $columns,
			)
		);
	}

	/**
	 * Get affiliate options for commission filters.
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
	 * Get one commission context for the detail page.
	 *
	 * @param  int $commission_id Commission ID.
	 * @return array<string, mixed>|null
	 */
	public function get_commission_context( $commission_id ) {
		$commission = $this->commission_dao->get_commission( $commission_id );

		if ( empty( $commission ) ) {
			return null;
		}

		return $this->hydrate_commission_for_detail( $commission );
	}

	/**
	 * Generate a commission after a tracking record is created.
	 *
	 * @param  array $tracking Tracking data.
	 * @param  array $context  Event context.
	 * @return void
	 */
	public function handle_tracking_recorded( $tracking, $context = array() ) {
		unset( $context );

		if ( ! NXTAF_Config::is_commission_generation_enabled() ) {
			return;
		}

		$tracking_id = isset( $tracking['id'] ) ? absint( $tracking['id'] ) : 0;

		if ( $tracking_id < 1 ) {
			return;
		}

		$this->generate_commission_from_tracking( $tracking_id );
	}

	/**
	 * Invalidate a commission when the linked tracking record is invalidated.
	 *
	 * @param  array $tracking Tracking data.
	 * @param  array $context  Event context.
	 * @return void
	 */
	public function handle_tracking_invalidated( $tracking, $context = array() ) {
		unset( $context );

		$tracking_id = isset( $tracking['id'] ) ? absint( $tracking['id'] ) : 0;

		if ( $tracking_id < 1 ) {
			return;
		}

		$commission = $this->commission_dao->get_commission_by_tracking_id( $tracking_id );

		if ( empty( $commission ) ) {
			return;
		}

		if ( in_array( isset( $commission['status'] ) ? $commission['status'] : '', array( 'rejected', 'invalidated' ), true ) ) {
			return;
		}

		$this->invalidate_commission(
			isset( $commission['id'] ) ? absint( $commission['id'] ) : 0,
			'tracking_not_valid',
			__( 'The linked tracking record was invalidated, so the commission is no longer payable.', 'nxt-affiliate' )
		);
	}

	/**
	 * Handle WooCommerce refund events.
	 *
	 * @param  int $order_id  Order ID.
	 * @param  int $refund_id Refund ID.
	 * @return void
	 */
	public function handle_order_refunded( $order_id, $refund_id = 0 ) {
		$refund = null;

		if ( $this->is_woocommerce_available() && $refund_id > 0 ) {
			$refund = wc_get_order( $refund_id );
		}

		$this->handle_order_refund_adjustment( $order_id, $refund );
	}

	/**
	 * Determine whether a value is a WooCommerce refund order object.
	 *
	 * @param  mixed $refund Possible refund object.
	 * @return bool
	 */
	protected function is_refund_order( $refund ) {
		return is_object( $refund ) && is_a( $refund, 'WC_Order_Refund' );
	}

	/**
	 * Handle WooCommerce refunded status events.
	 *
	 * @param  int $order_id Order ID.
	 * @return void
	 */
	public function handle_order_status_refunded( $order_id ) {
		$this->apply_forced_order_status_adjustment( $order_id, 'full_refund_applied' );
	}

	/**
	 * Handle WooCommerce cancelled status events.
	 *
	 * @param  int $order_id Order ID.
	 * @return void
	 */
	public function handle_order_status_cancelled( $order_id ) {
		$this->apply_forced_order_status_adjustment( $order_id, 'order_cancelled' );
	}

	/**
	 * Handle WooCommerce order status transitions for commission auto-approval.
	 *
	 * @param  int           $order_id   Order ID.
	 * @param  string        $old_status Previous WooCommerce status.
	 * @param  string        $new_status New WooCommerce status.
	 * @param  WC_Order|bool $order      WooCommerce order object when available.
	 * @return void
	 */
	public function handle_order_status_changed( $order_id, $old_status = '', $new_status = '', $order = false ) {
		unset( $old_status, $new_status );

		$this->maybe_auto_approve_commissions_for_order( $order_id, $order );
	}

	/**
	 * Get the configured commission auto-approval mode.
	 *
	 * @return string
	 */
	public function get_commission_auto_approval_mode() {
		return NXTAF_Config::get_commission_auto_approval_mode();
	}

	/**
	 * Determine whether a WooCommerce order now qualifies for commission auto-approval.
	 *
	 * @param  WC_Order $order WooCommerce order.
	 * @return bool
	 */
	public function should_auto_approve_commission_for_order( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}

		$status = is_callable( array( $order, 'get_status' ) ) ? sanitize_key( (string) $order->get_status() ) : '';
		$mode   = $this->get_commission_auto_approval_mode();

		if ( 'processing_or_completed' === $mode ) {
			return in_array( $status, array( 'processing', 'completed' ), true );
		}

		if ( 'completed_only' === $mode ) {
			return 'completed' === $status;
		}

		return false;
	}

	/**
	 * Approve one pending commission automatically when the configured rule matches.
	 *
	 * @param  int      $commission_id Commission ID.
	 * @param  WC_Order $order         Optional WooCommerce order object.
	 * @return array<string, mixed>
	 */
	public function maybe_auto_approve_commission( $commission_id, $order = null ) {
		$commission_id = absint( $commission_id );

		if ( $commission_id < 1 ) {
			return NXTAF_Response::error( __( 'Commission not found.', 'nxt-affiliate' ) );
		}

		$commission = $this->commission_dao->get_commission( $commission_id );

		if ( empty( $commission ) ) {
			return NXTAF_Response::error( __( 'Commission not found.', 'nxt-affiliate' ) );
		}

		if ( 'pending' !== ( isset( $commission['status'] ) ? $commission['status'] : '' ) ) {
			return NXTAF_Response::success( '', array( 'commission' => $commission ) );
		}

		if ( ! $order instanceof WC_Order ) {
			if ( ! $this->is_woocommerce_available() ) {
				return NXTAF_Response::success( '', array( 'commission' => $commission ) );
			}

			$order = wc_get_order( isset( $commission['order_id'] ) ? absint( $commission['order_id'] ) : 0 );
		}

		if ( ! $order instanceof WC_Order ) {
			return NXTAF_Response::error( __( 'The WooCommerce order for this commission could not be loaded.', 'nxt-affiliate' ) );
		}

		if ( ! $this->should_auto_approve_commission_for_order( $order ) ) {
			return NXTAF_Response::success( '', array( 'commission' => $commission ) );
		}

		return $this->approve_commission_record(
			$commission,
			0,
			array(
				'automatic'     => true,
				'approval_mode' => $this->get_commission_auto_approval_mode(),
				'order_status'  => is_callable( array( $order, 'get_status' ) ) ? sanitize_key( (string) $order->get_status() ) : '',
			)
		);
	}

	/**
	 * Auto-approve pending commissions for one WooCommerce order when the configured rule matches.
	 *
	 * @param  int           $order_id Order ID.
	 * @param  WC_Order|bool $order    WooCommerce order object when available.
	 * @return array<int, array<string, mixed>>
	 */
	public function maybe_auto_approve_commissions_for_order( $order_id, $order = false ) {
		$order_id = absint( $order_id );

		if ( $order_id < 1 ) {
			return array();
		}

		if ( ! $order instanceof WC_Order ) {
			if ( ! $this->is_woocommerce_available() ) {
				return array();
			}

			$order = wc_get_order( $order_id );
		}

		if ( ! $order instanceof WC_Order || ! $this->should_auto_approve_commission_for_order( $order ) ) {
			return array();
		}

		$commissions = $this->commission_dao->get_pending_commissions_by_order_id(
			$order_id,
			array(
				'id',
				'order_id',
				'status',
				'meta_json',
			)
		);
		$results     = array();

		foreach ( $commissions as $commission ) {
			$results[] = $this->maybe_auto_approve_commission(
				isset( $commission['id'] ) ? absint( $commission['id'] ) : 0,
				$order
			);
		}

		return $results;
	}

	/**
	 * Generate a commission from one tracking record.
	 *
	 * @param  int $tracking_id Tracking ID.
	 * @return array<string, mixed>
	 */
	public function generate_commission_from_tracking( $tracking_id ) {
		$tracking_id = absint( $tracking_id );

		if ( $tracking_id < 1 ) {
			return NXTAF_Response::error( __( 'Tracking record not found.', 'nxt-affiliate' ), array(), array( 'reason_code' => 'tracking_not_found' ) );
		}

		if ( ! NXTAF_Config::is_commission_generation_enabled() ) {
			return NXTAF_Response::success( __( 'Commission generation is disabled.', 'nxt-affiliate' ) );
		}

		if ( ! $this->is_woocommerce_available() ) {
			return NXTAF_Response::error( $this->get_woocommerce_notice() );
		}

		$tracking = $this->get_tracking_record( $tracking_id );

		if ( empty( $tracking ) ) {
			return NXTAF_Response::error( __( 'Tracking record not found.', 'nxt-affiliate' ), array(), array( 'reason_code' => 'tracking_not_found' ) );
		}

		if ( 'tracked' !== ( isset( $tracking['status'] ) ? $tracking['status'] : '' ) ) {
			return NXTAF_Response::error(
				__( 'Only tracked attributions can generate commissions.', 'nxt-affiliate' ),
				array(),
				array(
					'reason_code' => 'tracking_not_valid',
					'tracking'    => $tracking,
				)
			);
		}

		$existing = $this->commission_dao->get_commission_by_tracking_id( $tracking_id );

		if ( ! empty( $existing ) ) {
			return NXTAF_Response::success(
				__( 'A commission already exists for this tracking record.', 'nxt-affiliate' ),
				array(
					'commission'  => $existing,
					'reason_code' => 'duplicate_commission',
				)
			);
		}

		$order_id = isset( $tracking['order_id'] ) ? absint( $tracking['order_id'] ) : 0;
		$order    = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return NXTAF_Response::error(
				__( 'The WooCommerce order for this tracking record could not be loaded.', 'nxt-affiliate' ),
				array(),
				array(
					'reason_code' => 'tracking_not_valid',
					'tracking'    => $tracking,
				)
			);
		}

		$affiliate_id = isset( $tracking['affiliate_id'] ) ? absint( $tracking['affiliate_id'] ) : 0;
		$affiliate    = $this->get_affiliate_summary( $affiliate_id );

		if ( empty( $affiliate ) ) {
			return NXTAF_Response::error(
				__( 'The affiliate linked to this tracking record could not be loaded.', 'nxt-affiliate' ),
				array(),
				array(
					'reason_code' => 'affiliate_not_eligible',
					'tracking'    => $tracking,
				)
			);
		}

		if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
			$decision = $this->identity_resolver->can_receive_commission( $affiliate );

			if ( empty( $decision['allowed'] ) ) {
				return NXTAF_Response::error(
					__( 'The affiliate linked to this tracking record is not eligible for commissions.', 'nxt-affiliate' ),
					isset( $decision['blocking'] ) ? $decision['blocking'] : array(),
					array(
						'reason_code' => 'affiliate_not_eligible',
						'tracking'    => $tracking,
					)
				);
			}
		}

		$calculation = $this->calculate_commission_amount( $order, $tracking );

		if ( ! NXTAF_Response::is_success( $calculation ) ) {
			return $calculation;
		}

		$payload                      = $this->build_commission_payload( $tracking, $affiliate, $order, $calculation['data'] );
		$timestamp                    = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$payload['commission_number'] = $this->generate_temporary_commission_number();
		$payload['created_at']        = $timestamp;
		$payload['updated_at']        = $timestamp;

		$commission_id = $this->commission_dao->insert_commission( $payload );

		if ( ! $commission_id ) {
			$existing = $this->commission_dao->get_commission_by_tracking_id( $tracking_id );

			if ( ! empty( $existing ) ) {
				return NXTAF_Response::success(
					__( 'A commission already exists for this tracking record.', 'nxt-affiliate' ),
					array(
						'commission'  => $existing,
						'reason_code' => 'duplicate_commission',
					)
				);
			}

			return NXTAF_Response::error( __( 'The commission record could not be created.', 'nxt-affiliate' ) );
		}

		$this->commission_dao->update_commission(
			$commission_id,
			array(
				'commission_number' => $this->format_commission_number( $commission_id ),
				'updated_at'        => $timestamp,
			)
		);

		$commission = $this->commission_dao->get_commission( $commission_id );
		$this->dispatch_commission_event( 'commission_generated', is_array( $commission ) ? $commission : array() );

		if ( $order instanceof WC_Order ) {
			$this->apply_order_adjustment_to_commission( $order, is_array( $commission ) ? $commission : array(), null, false, '' );
			$this->maybe_auto_approve_commission( $commission_id, $order );
			$commission = $this->commission_dao->get_commission( $commission_id );
		}

		return NXTAF_Response::success(
			__( 'Commission generated successfully.', 'nxt-affiliate' ),
			array(
				'commission_id' => $commission_id,
				'commission'    => $commission,
				'reason_code'   => 'commission_generated',
			)
		);
	}

	/**
	 * Calculate commission amounts for one order/tracking pair.
	 *
	 * @param  WC_Order $order    WooCommerce order.
	 * @param  array    $tracking Tracking row.
	 * @return array<string, mixed>
	 */
	public function calculate_commission_amount( $order, $tracking ) {
		unset( $tracking );

		$base_amount = $this->get_commission_base_amount( $order );

		if ( $base_amount <= 0 ) {
			return NXTAF_Response::error( __( 'The commission base amount is invalid.', 'nxt-affiliate' ), array(), array( 'reason_code' => 'invalid_base_amount' ) );
		}

		$commission_type = NXTAF_Config::get_commission_type();
		$commission_rate = (float) NXTAF_Config::get_commission_value();

		if ( $commission_rate <= 0 ) {
			return NXTAF_Response::error( __( 'A valid global commission value is required before commissions can be generated.', 'nxt-affiliate' ), array(), array( 'reason_code' => 'rule_not_matched' ) );
		}

		if ( 'percentage' === $commission_type ) {
			$original_amount = $this->round_amount( ( $base_amount * $commission_rate ) / 100 );
		} else {
			$original_amount = $this->round_amount( $commission_rate );
		}

		if ( $original_amount <= 0 ) {
			return NXTAF_Response::error( __( 'The commission amount is invalid.', 'nxt-affiliate' ), array(), array( 'reason_code' => 'rule_not_matched' ) );
		}

		return NXTAF_Response::success(
			'',
			array(
				'base_amount'        => $base_amount,
				'commission_type'    => $commission_type,
				'commission_rate'    => $this->round_amount( $commission_rate ),
				'original_amount'    => $original_amount,
				'commission_amount'  => $original_amount,
				'invalidated_amount' => $this->round_amount( 0 ),
				'currency'           => is_callable( array( $order, 'get_currency' ) ) ? (string) $order->get_currency() : '',
				'base_rule'          => NXTAF_Config::get_commission_base(),
				'base_breakdown'     => $this->build_order_base_breakdown( $order ),
			)
		);
	}

	/**
	 * Get the discounted product subtotal excluding shipping and tax.
	 *
	 * @param  WC_Order $order WooCommerce order.
	 * @return float
	 */
	public function get_commission_base_amount( $order ) {
		$base_amount = 0.0;

		if ( ! $order instanceof WC_Order ) {
			return $base_amount;
		}

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! is_object( $item ) || ! is_callable( array( $item, 'get_total' ) ) ) {
				continue;
			}

			$base_amount += max( 0, (float) $item->get_total() );
		}

		return $this->round_amount( $base_amount );
	}

	/**
	 * Approve one commission.
	 *
	 * @param  int $commission_id Commission ID.
	 * @return array<string, mixed>
	 */
	public function approve_commission( $commission_id ) {
		$validation = $this->validator->validate_action_request( $commission_id, 'approve' );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$commission = $this->commission_dao->get_commission( $validation['data']['id'] );

		if ( empty( $commission ) ) {
			return NXTAF_Response::error( __( 'Commission not found.', 'nxt-affiliate' ) );
		}

		if ( 'pending' !== ( isset( $commission['status'] ) ? $commission['status'] : '' ) ) {
			return NXTAF_Response::error( __( 'Only pending commissions can be approved.', 'nxt-affiliate' ) );
		}

		return $this->approve_commission_record(
			$commission,
			get_current_user_id(),
			array(
				'automatic' => false,
			)
		);
	}

	/**
	 * Reject one commission.
	 *
	 * @param  int    $commission_id         Commission ID.
	 * @param  string $reason                Optional reason code.
	 * @param  string $notes                 Optional notes.
	 * @param  string $action_reason         Optional internal action reason.
	 * @param  bool   $require_action_reason Whether an internal action reason is required.
	 * @return array<string, mixed>
	 */
	public function reject_commission( $commission_id, $reason = '', $notes = '', $action_reason = '', $require_action_reason = false ) {
		$validation = $this->validator->validate_action_request( $commission_id, 'reject', $reason, $notes, $action_reason, $require_action_reason );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$commission = $this->commission_dao->get_commission( $validation['data']['id'] );

		if ( empty( $commission ) ) {
			return NXTAF_Response::error( __( 'Commission not found.', 'nxt-affiliate' ) );
		}

		if ( 'pending' !== ( isset( $commission['status'] ) ? $commission['status'] : '' ) ) {
			return NXTAF_Response::error( __( 'Only pending commissions can be rejected.', 'nxt-affiliate' ) );
		}

		if ( $this->is_commission_locked_by_payment_batch( $validation['data']['id'] ) ) {
			return NXTAF_Response::error( __( 'This commission is already linked to a payment batch and must be managed from Payments.', 'nxt-affiliate' ) );
		}

		$reason_code = '' !== $validation['data']['reason_code'] ? $validation['data']['reason_code'] : 'manual_rejection';
		$updated     = $this->commission_dao->update_commission(
			$validation['data']['id'],
			array(
				'status'        => 'rejected',
				'reason_code'   => $reason_code,
				'notes'         => $validation['data']['notes'],
				'action_reason' => $validation['data']['action_reason'],
				'updated_at'    => NXTAF_Datetime_Helper::get_current_utc_mysql(),
			)
		);

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The commission could not be rejected.', 'nxt-affiliate' ) );
		}

		$commission = $this->commission_dao->get_commission( $validation['data']['id'] );
		$this->dispatch_commission_event(
			'commission_rejected',
			is_array( $commission ) ? $commission : array(),
			array(
				'action_reason' => $validation['data']['action_reason'],
			)
		);

		return NXTAF_Response::success( __( 'Commission rejected.', 'nxt-affiliate' ), array( 'commission' => $commission ) );
	}

	/**
	 * Invalidate one commission.
	 *
	 * @param  int    $commission_id         Commission ID.
	 * @param  string $reason                Optional reason code.
	 * @param  string $notes                 Optional notes.
	 * @param  string $action_reason         Optional internal action reason.
	 * @param  bool   $require_action_reason Whether an internal action reason is required.
	 * @return array<string, mixed>
	 */
	public function invalidate_commission( $commission_id, $reason = '', $notes = '', $action_reason = '', $require_action_reason = false ) {
		$validation = $this->validator->validate_action_request( $commission_id, 'invalidate', $reason, $notes, $action_reason, $require_action_reason );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$commission = $this->commission_dao->get_commission( $validation['data']['id'] );

		if ( empty( $commission ) ) {
			return NXTAF_Response::error( __( 'Commission not found.', 'nxt-affiliate' ) );
		}

		if ( in_array( isset( $commission['status'] ) ? $commission['status'] : '', array( 'rejected', 'invalidated' ), true ) ) {
			return NXTAF_Response::error( __( 'This commission can no longer be invalidated.', 'nxt-affiliate' ) );
		}

		if ( $this->is_commission_locked_by_payment_batch( $validation['data']['id'] ) ) {
			return NXTAF_Response::error( __( 'This commission is already linked to a payment batch and must be managed from Payments.', 'nxt-affiliate' ) );
		}

		$meta        = NXTAF_Json_Helper::decode( isset( $commission['meta_json'] ) ? $commission['meta_json'] : '{}', array() );
		$reason_code = '' !== $validation['data']['reason_code'] ? $validation['data']['reason_code'] : 'manual_invalidation';
		$now         = NXTAF_Datetime_Helper::get_current_utc_mysql();

		$meta            = $this->record_adjustment_history(
			$meta,
			'manual_invalidation',
			array(
				'recorded_at'               => $now,
				'reason_code'               => $reason_code,
				'notes'                     => $validation['data']['notes'],
				'previous_status'           => isset( $commission['status'] ) ? (string) $commission['status'] : '',
				'refunded_base_amount'      => $this->round_amount( isset( $commission['base_amount'] ) ? (float) $commission['base_amount'] : 0 ),
				'current_commission_amount' => $this->round_amount( 0 ),
				'invalidated_amount'        => $this->round_amount( isset( $commission['original_amount'] ) ? (float) $commission['original_amount'] : 0 ),
			)
		);
		$payment_context = $this->capture_payment_adjustment_context(
			$meta,
			$commission,
			$reason_code,
			$now,
			'manual_invalidation',
			0,
			isset( $commission['original_amount'] ) ? (float) $commission['original_amount'] : 0,
			true
		);
		$meta            = isset( $payment_context['meta'] ) && is_array( $payment_context['meta'] ) ? $payment_context['meta'] : $meta;

		$updated = $this->commission_dao->update_commission(
			$validation['data']['id'],
			array(
				'status'             => 'invalidated',
				'reason_code'        => $reason_code,
				'notes'              => $validation['data']['notes'],
				'action_reason'      => $validation['data']['action_reason'],
				'commission_amount'  => $this->round_amount( 0 ),
				'invalidated_amount' => $this->round_amount( isset( $commission['original_amount'] ) ? (float) $commission['original_amount'] : 0 ),
				'invalidated_at'     => $now,
				'meta_json'          => NXTAF_Json_Helper::encode( $meta ),
				'updated_at'         => $now,
			)
		);

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The commission could not be invalidated.', 'nxt-affiliate' ) );
		}

		$commission = $this->commission_dao->get_commission( $validation['data']['id'] );
		$this->dispatch_commission_event(
			'commission_invalidated',
			is_array( $commission ) ? $commission : array(),
			array_merge(
				array(
					'action_reason' => $validation['data']['action_reason'],
				),
				isset( $payment_context['context'] ) && is_array( $payment_context['context'] ) ? $payment_context['context'] : array()
			)
		);

		return NXTAF_Response::success( __( 'Commission invalidated.', 'nxt-affiliate' ), array( 'commission' => $commission ) );
	}

	/**
	 * Mark one commission as paid.
	 *
	 * @param  int    $commission_id    Commission ID.
	 * @param  string $payment_method   Payment method.
	 * @param  string $reference_number Payment reference number.
	 * @param  string $note             Optional internal note.
	 * @param  int    $user_id          Optional user ID.
	 * @return array<string, mixed>
	 */
	public function mark_commission_paid( $commission_id, $payment_method = '', $reference_number = '', $note = '', $user_id = 0 ) {
		$validation = $this->validator->validate_mark_paid_request( $commission_id, $payment_method, $reference_number, $note );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$commission = $this->commission_dao->get_commission( $validation['data']['id'] );

		if ( empty( $commission ) ) {
			return NXTAF_Response::error( __( 'Commission not found.', 'nxt-affiliate' ) );
		}

		if ( 'approved' !== ( isset( $commission['status'] ) ? $commission['status'] : '' ) ) {
			return NXTAF_Response::error( __( 'Only approved commissions can be marked as paid.', 'nxt-affiliate' ) );
		}

		$payment_link = $this->get_active_payment_link_for_commission( $validation['data']['id'] );

		if ( ! empty( $payment_link ) ) {
			$payment_number = isset( $payment_link['payment_number'] ) ? (string) $payment_link['payment_number'] : '';
			$payment_status = isset( $payment_link['payment_status'] ) ? sanitize_key( (string) $payment_link['payment_status'] ) : '';
			$payment_label  = '' !== $payment_number ? $payment_number : __( 'the linked payment batch', 'nxt-affiliate' );

			if ( 'paid' === $payment_status ) {
				return NXTAF_Response::error(
					sprintf(
					/* translators: %s: payment batch number */
						__( 'This commission has already been settled through payment batch %s.', 'nxt-affiliate' ),
						$payment_label
					)
				);
			}

			return NXTAF_Response::error(
				sprintf(
				/* translators: 1: payment batch number, 2: payment status label */
					__( 'This commission is already reserved in payment batch %1$s (%2$s). Mark the payment batch as paid from Payments instead.', 'nxt-affiliate' ),
					$payment_label,
					$this->get_commission_payment_state_label( $payment_status )
				)
			);
		}

		if ( ! $this->payment_service instanceof NXTAF_Payment_Service ) {
			return NXTAF_Response::error( __( 'The payment service is unavailable, so this commission cannot be settled from the commission screen right now.', 'nxt-affiliate' ) );
		}

		$create_result = $this->payment_service->create_payments_from_commissions(
			array( $validation['data']['id'] ),
			array(
				'payment_method'    => $validation['data']['payment_method'],
				'adjustment_amount' => 0,
				'adjustment_reason' => '',
				'notes'             => '',
				'payment_origin'    => 'direct_commission_settlement',
				'filters'           => array(),
			)
		);

		if ( ! NXTAF_Response::is_success( $create_result ) ) {
			return $create_result;
		}

		$payment_ids = isset( $create_result['data']['payment_ids'] ) ? (array) $create_result['data']['payment_ids'] : array();
		$payment_id  = ! empty( $payment_ids ) ? absint( $payment_ids[0] ) : 0;

		if ( $payment_id < 1 ) {
			return NXTAF_Response::error( __( 'The payment batch could not be created for this commission.', 'nxt-affiliate' ) );
		}

		$settlement = $this->payment_service->mark_payment_paid(
			$payment_id,
			$validation['data']['payment_method'],
			$validation['data']['reference_number'],
			$validation['data']['notes'],
			absint( $user_id ) > 0 ? absint( $user_id ) : get_current_user_id()
		);

		if ( ! NXTAF_Response::is_success( $settlement ) ) {
			$this->payment_service->cancel_payment(
				$payment_id,
				__( 'Automatically released after a failed commission settlement attempt from the commission screen.', 'nxt-affiliate' )
			);
			return $settlement;
		}

		$commission = $this->commission_dao->get_commission( $validation['data']['id'] );

		return NXTAF_Response::success(
			__( 'Commission marked as paid through a payment batch.', 'nxt-affiliate' ),
			array(
				'commission' => $commission,
				'payment_id' => $payment_id,
			)
		);
	}

	/**
	 * Handle refund adjustments for all commissions linked to an order.
	 *
	 * @param  int            $order_id Order ID.
	 * @param  WC_Order|mixed $refund   Optional refund order.
	 * @return array<string, mixed>
	 */
	public function handle_order_refund_adjustment( $order_id, $refund = null ) {
		$order_id = absint( $order_id );

		if ( $order_id < 1 ) {
			return NXTAF_Response::error( __( 'Invalid WooCommerce order.', 'nxt-affiliate' ) );
		}

		if ( ! $this->is_woocommerce_available() ) {
			return NXTAF_Response::error( $this->get_woocommerce_notice() );
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return NXTAF_Response::error( __( 'WooCommerce order not found.', 'nxt-affiliate' ) );
		}

		$commissions = $this->commission_dao->get_commissions_by_order_id( $order_id );

		if ( empty( $commissions ) ) {
			return NXTAF_Response::success( __( 'No commissions were found for this WooCommerce order.', 'nxt-affiliate' ) );
		}

		$updated_count = 0;

		foreach ( $commissions as $commission ) {
			$result = $this->apply_order_adjustment_to_commission( $order, $commission, $refund, false, '' );

			if ( NXTAF_Response::is_success( $result ) && ! empty( $result['data']['updated'] ) ) {
				++$updated_count;
			}
		}

		return NXTAF_Response::success(
			sprintf(
			/* translators: %d: adjusted commission count */
				__( 'Refund adjustment processed for %d commission(s).', 'nxt-affiliate' ),
				$updated_count
			),
			array(
				'updated' => $updated_count,
			)
		);
	}

	/**
	 * Perform one admin status action.
	 *
	 * @param  int    $commission_id    Commission ID.
	 * @param  string $action_type      Action type.
	 * @param  string $reason           Optional reason code.
	 * @param  string $notes            Optional notes.
	 * @param  string $action_reason    Optional internal action reason.
	 * @param  string $payment_method   Optional payment method for mark-paid actions.
	 * @param  string $reference_number Optional payment reference number for mark-paid actions.
	 * @return array<string, mixed>
	 */
	public function perform_status_action( $commission_id, $action_type, $reason = '', $notes = '', $action_reason = '', $payment_method = '', $reference_number = '' ) {
		switch ( sanitize_key( $action_type ) ) {
			case 'approve':
				return $this->approve_commission( $commission_id );

			case 'reject':
				return $this->reject_commission( $commission_id, $reason, $notes, $action_reason, true );

			case 'mark_paid':
				return $this->mark_commission_paid( $commission_id, $payment_method, $reference_number, $notes, get_current_user_id() );

			case 'invalidate':
				return $this->invalidate_commission( $commission_id, $reason, $notes, $action_reason, true );
		}

		return NXTAF_Response::error( __( 'Invalid commission action.', 'nxt-affiliate' ) );
	}

	/**
	 * Build a commission insert payload from tracking and order snapshots.
	 *
	 * @param  array    $tracking    Tracking row.
	 * @param  array    $affiliate   Affiliate summary.
	 * @param  WC_Order $order       WooCommerce order.
	 * @param  array    $calculation Calculated values.
	 * @return array<string, mixed>
	 */
	protected function build_commission_payload( $tracking, $affiliate, $order, $calculation ) {
		$tracking_meta = NXTAF_Json_Helper::decode( isset( $tracking['meta_json'] ) ? $tracking['meta_json'] : '{}', array() );
		$now           = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$meta          = array(
			'tracking_number_snapshot'       => isset( $tracking['tracking_number'] ) ? $tracking['tracking_number'] : '',
			'tracking_status_snapshot'       => isset( $tracking['status'] ) ? $tracking['status'] : '',
			'affiliate_number_snapshot'      => isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '',
			'affiliate_name_snapshot'        => isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : '',
			'affiliate_email_snapshot'       => isset( $affiliate['email'] ) ? $affiliate['email'] : '',
			'referral_code_snapshot'         => isset( $affiliate['referral_code'] ) ? $affiliate['referral_code'] : '',
			'coupon_mapping_status_snapshot' => isset( $tracking_meta['coupon_mapping_status_snapshot'] ) ? $tracking_meta['coupon_mapping_status_snapshot'] : '',
			'coupon_status_snapshot'         => isset( $tracking_meta['coupon_status_snapshot'] ) ? $tracking_meta['coupon_status_snapshot'] : '',
			'commission_base_rule'           => isset( $calculation['base_rule'] ) ? $calculation['base_rule'] : NXTAF_Config::get_commission_base(),
			'base_breakdown'                 => isset( $calculation['base_breakdown'] ) ? $calculation['base_breakdown'] : array(),
			'winning_coupon_strategy'        => isset( $tracking_meta['winning_coupon_strategy'] ) ? $tracking_meta['winning_coupon_strategy'] : '',
			'multiple_valid_coupons'         => isset( $tracking_meta['multiple_valid_coupons'] ) ? $tracking_meta['multiple_valid_coupons'] : array(),
			'order_status_snapshot'          => is_callable( array( $order, 'get_status' ) ) ? (string) $order->get_status() : '',
			'commission_auto_approval_mode'  => $this->get_commission_auto_approval_mode(),
			'adjustment_history'             => array(),
			'generated_at'                   => $now,
		);

		return array(
			'affiliate_id'         => isset( $tracking['affiliate_id'] ) ? absint( $tracking['affiliate_id'] ) : 0,
			'tracking_id'          => isset( $tracking['id'] ) ? absint( $tracking['id'] ) : 0,
			'order_id'             => isset( $tracking['order_id'] ) ? absint( $tracking['order_id'] ) : 0,
			'source_type'          => isset( $tracking['source_type'] ) ? $tracking['source_type'] : 'coupon',
			'source_value'         => isset( $tracking['source_value'] ) ? $tracking['source_value'] : '',
			'coupon_id'            => isset( $tracking['coupon_id'] ) ? absint( $tracking['coupon_id'] ) : 0,
			'coupon_code_snapshot' => isset( $tracking['coupon_code_snapshot'] ) ? $tracking['coupon_code_snapshot'] : '',
			'customer_id'          => isset( $tracking['customer_id'] ) ? absint( $tracking['customer_id'] ) : 0,
			'customer_email'       => isset( $tracking['customer_email'] ) ? strtolower( NXTAF_Sanitizer::clean_email( $tracking['customer_email'] ) ) : '',
			'base_amount'          => $this->round_amount( isset( $calculation['base_amount'] ) ? $calculation['base_amount'] : 0 ),
			'commission_type'      => isset( $calculation['commission_type'] ) ? $calculation['commission_type'] : NXTAF_Config::get_commission_type(),
			'commission_rate'      => $this->round_amount( isset( $calculation['commission_rate'] ) ? $calculation['commission_rate'] : 0 ),
			'original_amount'      => $this->round_amount( isset( $calculation['original_amount'] ) ? $calculation['original_amount'] : 0 ),
			'commission_amount'    => $this->round_amount( isset( $calculation['commission_amount'] ) ? $calculation['commission_amount'] : 0 ),
			'invalidated_amount'   => $this->round_amount( isset( $calculation['invalidated_amount'] ) ? $calculation['invalidated_amount'] : 0 ),
			'currency'             => isset( $calculation['currency'] ) ? NXTAF_Sanitizer::clean_text( $calculation['currency'] ) : '',
			'status'               => 'pending',
			'reason_code'          => 'commission_generated',
			'notes'                => '',
			'meta_json'            => NXTAF_Json_Helper::encode( $meta ),
			'approved_at'          => null,
			'approved_by'          => 0,
			'paid_at'              => null,
			'paid_by'              => 0,
			'invalidated_at'       => null,
			'rule_id'              => 0,
			'override_source'      => '',
			'tier_level'           => 0,
			'parent_commission_id' => 0,
			'recurrence_key'       => '',
		);
	}

	/**
	 * Capture payment-reconciliation context when a commission with paid history changes.
	 *
	 * @param  array  $meta            Existing commission meta.
	 * @param  array  $commission      Commission row.
	 * @param  string $reason_code     Adjustment reason code.
	 * @param  string $timestamp       Recorded UTC timestamp.
	 * @param  string $trigger         Adjustment trigger key.
	 * @param  float  $target_current  Target current commission amount.
	 * @param  float  $target_invalid  Target invalidated amount.
	 * @param  bool   $full_invalidate Whether the commission becomes fully invalidated.
	 * @return array<string, mixed>
	 */
	protected function capture_payment_adjustment_context( $meta, $commission, $reason_code, $timestamp, $trigger, $target_current, $target_invalid, $full_invalidate ) {
		$meta             = is_array( $meta ) ? $meta : array();
		$reason_code      = sanitize_key( (string) $reason_code );
		$trigger          = sanitize_key( (string) $trigger );
		$previous_status  = isset( $commission['status'] ) ? sanitize_key( (string) $commission['status'] ) : '';
		$paid_at          = isset( $commission['paid_at'] ) ? (string) $commission['paid_at'] : '';
		$paid_by          = isset( $commission['paid_by'] ) ? absint( $commission['paid_by'] ) : 0;
		$had_paid_history = 'paid' === $previous_status || '' !== $paid_at || $paid_by > 0;
		$context          = array(
			'previous_status'                 => $previous_status,
			'had_paid_history'                => $had_paid_history,
			'payment_reconciliation_required' => false,
		);

		if ( ! $had_paid_history ) {
			return array(
				'meta'    => $meta,
				'context' => $context,
			);
		}

		$context['payment_reconciliation_required'] = true;
		$meta['payment_reconciliation']             = array(
			'required'                  => true,
			'trigger'                   => $trigger,
			'reason_code'               => $reason_code,
			'recorded_at'               => $timestamp,
			'previous_status'           => $previous_status,
			'paid_at'                   => $paid_at,
			'paid_by'                   => $paid_by,
			'current_commission_amount' => $this->round_amount( $target_current ),
			'invalidated_amount'        => $this->round_amount( $target_invalid ),
			'full_invalidation'         => (bool) $full_invalidate,
		);
		$meta['was_paid_before_adjustment']         = true;

		if ( $full_invalidate ) {
			$meta['invalidated_from_status'] = $previous_status;
		}

		return array(
			'meta'    => $meta,
			'context' => $context,
		);
	}

	/**
	 * Persist a commission approval transition.
	 *
	 * @param  array $commission  Commission row.
	 * @param  int   $approved_by Approving user ID, or 0 for automatic approval.
	 * @param  array $context     Event context.
	 * @return array<string, mixed>
	 */
	protected function approve_commission_record( $commission, $approved_by = 0, $context = array() ) {
		$commission_id = isset( $commission['id'] ) ? absint( $commission['id'] ) : 0;

		if ( $commission_id < 1 ) {
			return NXTAF_Response::error( __( 'Commission not found.', 'nxt-affiliate' ) );
		}

		if ( 'pending' !== ( isset( $commission['status'] ) ? $commission['status'] : '' ) ) {
			return NXTAF_Response::error( __( 'Only pending commissions can be approved.', 'nxt-affiliate' ) );
		}

		$timestamp = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$context   = is_array( $context ) ? $context : array();
		$update    = array(
			'status'      => 'approved',
			'approved_at' => $timestamp,
			'approved_by' => absint( $approved_by ),
			'updated_at'  => $timestamp,
		);

		if ( ! empty( $context['automatic'] ) ) {
			$meta                                  = NXTAF_Json_Helper::decode(
				isset( $commission['meta_json'] ) ? $commission['meta_json'] : '{}',
				array()
			);
			$meta['commission_auto_approval_mode'] = isset( $context['approval_mode'] ) ? sanitize_key( (string) $context['approval_mode'] ) : $this->get_commission_auto_approval_mode();
			$meta['auto_approved_at']              = $timestamp;
			$meta['auto_approved_order_status']    = isset( $context['order_status'] ) ? sanitize_key( (string) $context['order_status'] ) : '';
			$meta['order_status_snapshot']         = isset( $context['order_status'] ) ? sanitize_key( (string) $context['order_status'] ) : '';
			$update['meta_json']                   = NXTAF_Json_Helper::encode( $meta );
		}

		$updated = $this->commission_dao->update_commission( $commission_id, $update );

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The commission could not be approved.', 'nxt-affiliate' ) );
		}

		$commission = $this->commission_dao->get_commission( $commission_id );
		$this->dispatch_commission_event( 'commission_approved', is_array( $commission ) ? $commission : array(), $context );

		return NXTAF_Response::success(
			! empty( $context['automatic'] ) ? __( 'Commission approved automatically.', 'nxt-affiliate' ) : __( 'Commission approved.', 'nxt-affiliate' ),
			array( 'commission' => $commission )
		);
	}

	/**
	 * Build the product-line base breakdown snapshot.
	 *
	 * @param  WC_Order $order WooCommerce order.
	 * @return array<int, array<string, mixed>>
	 */
	protected function build_order_base_breakdown( $order ) {
		$breakdown = array();

		if ( ! $order instanceof WC_Order ) {
			return $breakdown;
		}

		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			if ( ! is_object( $item ) ) {
				continue;
			}

			$breakdown[] = array(
				'item_id'                       => absint( $item_id ),
				'product_id'                    => is_callable( array( $item, 'get_product_id' ) ) ? absint( $item->get_product_id() ) : 0,
				'name'                          => is_callable( array( $item, 'get_name' ) ) ? $item->get_name() : '',
				'quantity'                      => is_callable( array( $item, 'get_quantity' ) ) ? (int) $item->get_quantity() : 0,
				'discounted_line_total'         => $this->round_amount( is_callable( array( $item, 'get_total' ) ) ? (float) $item->get_total() : 0 ),
				'line_subtotal_before_discount' => $this->round_amount( is_callable( array( $item, 'get_subtotal' ) ) ? (float) $item->get_subtotal() : 0 ),
			);
		}

		return $breakdown;
	}

	/**
	 * Apply one order-state adjustment to a commission record.
	 *
	 * @param  WC_Order             $order         WooCommerce order.
	 * @param  array                $commission    Commission row.
	 * @param  WC_Order_Refund|null $refund        Optional refund order.
	 * @param  bool                 $force_full    Whether to force full invalidation.
	 * @param  string               $forced_reason Forced reason code.
	 * @return array<string, mixed>
	 */
	protected function apply_order_adjustment_to_commission( $order, $commission, $refund = null, $force_full = false, $forced_reason = '' ) {
		if ( empty( $commission ) || ! is_array( $commission ) ) {
			return NXTAF_Response::error( __( 'Commission not found.', 'nxt-affiliate' ) );
		}

		$status = isset( $commission['status'] ) ? (string) $commission['status'] : '';

		if ( 'rejected' === $status ) {
			return NXTAF_Response::success( __( 'Rejected commissions do not require refund adjustments.', 'nxt-affiliate' ), array( 'updated' => false ) );
		}

		$commission_id   = isset( $commission['id'] ) ? absint( $commission['id'] ) : 0;
		$original_amount = (float) ( isset( $commission['original_amount'] ) ? $commission['original_amount'] : 0 );
		$base_amount     = (float) ( isset( $commission['base_amount'] ) ? $commission['base_amount'] : 0 );
		$current_amount  = (float) ( isset( $commission['commission_amount'] ) ? $commission['commission_amount'] : 0 );
		$current_invalid = (float) ( isset( $commission['invalidated_amount'] ) ? $commission['invalidated_amount'] : 0 );
		$refunded_base   = $this->calculate_refunded_base_amount( $order, $base_amount );
		$full_invalidate = $force_full || $refunded_base >= $base_amount || in_array( $order->get_status(), array( 'cancelled', 'refunded' ), true );
		$reason_code     = '' !== $forced_reason ? $forced_reason : ( $full_invalidate ? 'full_refund_applied' : 'partial_refund_applied' );
		$target_invalid  = $full_invalidate ? $original_amount : $this->calculate_invalidated_amount_from_base_share( $original_amount, $base_amount, $refunded_base );
		$target_invalid  = min( $original_amount, max( 0, $target_invalid ) );
		$target_current  = max( 0, $this->round_amount( $original_amount - $target_invalid ) );
		$target_status   = $full_invalidate ? 'invalidated' : $status;
		$now             = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$refund_id       = $this->is_refund_order( $refund ) ? absint( $refund->get_id() ) : 0;
		$meta            = NXTAF_Json_Helper::decode( isset( $commission['meta_json'] ) ? $commission['meta_json'] : '{}', array() );
		$event_context   = array(
			'previous_status'                 => $status,
			'had_paid_history'                => false,
			'payment_reconciliation_required' => false,
		);

		if ( ! $full_invalidate && $refunded_base <= 0 ) {
			return NXTAF_Response::success( __( 'No refund adjustment was required.', 'nxt-affiliate' ), array( 'updated' => false ) );
		}

		if ( $this->round_amount( $current_amount ) === $this->round_amount( $target_current )
			&& $this->round_amount( $current_invalid ) === $this->round_amount( $target_invalid )
			&& $target_status === $status
			&& ( isset( $commission['reason_code'] ) ? (string) $commission['reason_code'] : '' ) === $reason_code 
		) {
			return NXTAF_Response::success( __( 'No commission adjustment was required.', 'nxt-affiliate' ), array( 'updated' => false ) );
		}

		$history_key = 0 < $refund_id ? 'refund_' . $refund_id : 'status_' . $reason_code;
		$meta        = $this->record_adjustment_history(
			$meta,
			$history_key,
			array(
				'recorded_at'               => $now,
				'refund_id'                 => $refund_id,
				'order_status'              => $order->get_status(),
				'reason_code'               => $reason_code,
				'refunded_base_amount'      => $this->round_amount( $refunded_base ),
				'current_commission_amount' => $this->round_amount( $target_current ),
				'invalidated_amount'        => $this->round_amount( $target_invalid ),
			)
		);

		$meta['last_adjustment'] = array(
			'reason_code'          => $reason_code,
			'refunded_base_amount' => $this->round_amount( $refunded_base ),
			'recorded_at'          => $now,
			'previous_status'      => $status,
		);

		if ( $target_invalid > $current_invalid ) {
			$payment_context = $this->capture_payment_adjustment_context(
				$meta,
				$commission,
				$reason_code,
				$now,
				$full_invalidate ? 'order_invalidation' : 'refund_adjustment',
				$target_current,
				$target_invalid,
				$full_invalidate
			);
			$meta            = isset( $payment_context['meta'] ) && is_array( $payment_context['meta'] ) ? $payment_context['meta'] : $meta;
			$event_context   = isset( $payment_context['context'] ) && is_array( $payment_context['context'] ) ? $payment_context['context'] : $event_context;
		}

		$update_data = array(
			'commission_amount'  => $this->round_amount( $target_current ),
			'invalidated_amount' => $this->round_amount( $target_invalid ),
			'reason_code'        => $reason_code,
			'meta_json'          => NXTAF_Json_Helper::encode( $meta ),
			'updated_at'         => $now,
		);

		if ( $full_invalidate ) {
			$update_data['status']         = 'invalidated';
			$update_data['invalidated_at'] = $now;
		}

		$updated = $this->commission_dao->update_commission( $commission_id, $update_data );

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The commission adjustment could not be saved.', 'nxt-affiliate' ) );
		}

		$commission = $this->commission_dao->get_commission( $commission_id );
		$this->dispatch_commission_event(
			'commission_refund_adjusted',
			is_array( $commission ) ? $commission : array(),
			array_merge(
				array(
					'order_id'    => $order->get_id(),
					'refund_id'   => $refund_id,
					'full_refund' => $full_invalidate,
					'reason_code' => $reason_code,
				),
				$event_context
			)
		);

		if ( $full_invalidate ) {
			$this->dispatch_commission_event( 'commission_invalidated', is_array( $commission ) ? $commission : array(), $event_context );
		}

		return NXTAF_Response::success(
			__( 'Commission adjustment saved.', 'nxt-affiliate' ),
			array(
				'updated'    => true,
				'commission' => $commission,
			)
		);
	}

	/**
	 * Calculate the cumulative refunded discounted product share.
	 *
	 * @param  WC_Order $order       WooCommerce order.
	 * @param  float    $base_amount Original commission base amount.
	 * @return float
	 */
	protected function calculate_refunded_base_amount( $order, $base_amount ) {
		$refunded_base = 0.0;
		$base_amount   = max( 0, (float) $base_amount );

		if ( ! $order instanceof WC_Order ) {
			return $refunded_base;
		}

		$refunds = is_callable( array( $order, 'get_refunds' ) ) ? $order->get_refunds() : array();

		foreach ( (array) $refunds as $refund ) {
			if ( ! $this->is_refund_order( $refund ) ) {
				continue;
			}

			$refunded_base += $this->get_refund_product_base_amount( $refund );
		}

		return min( $base_amount, $this->round_amount( $refunded_base ) );
	}

	/**
	 * Calculate the commissionable refunded product share for one refund object.
	 *
	 * @param  WC_Order_Refund $refund WooCommerce refund order.
	 * @return float
	 */
	protected function get_refund_product_base_amount( $refund ) {
		$product_total = 0.0;

		if ( ! $this->is_refund_order( $refund ) ) {
			return 0.0;
		}

		foreach ( $refund->get_items( 'line_item' ) as $refund_item ) {
			if ( ! is_object( $refund_item ) || ! is_callable( array( $refund_item, 'get_total' ) ) ) {
				continue;
			}

			$product_total += abs( (float) $refund_item->get_total() );
		}

		/*
		* WooCommerce can store partial refunds in more than one shape:
		* - refunded product quantities / line totals
		* - an amount-only refund
		* - a combination of both
		*
		* To keep the Free commission base aligned with product totals only, use the
		* larger commissionable product share between:
		* - explicit refunded product line totals
		* - the refund's overall amount after backing out non-product components
		*
		* This lets mixed refunds reflect the additional refund amount without blindly
		* trusting shipping/tax/fee portions as commissionable base.
		*/
		$refund_total = 0.0;

		if ( is_callable( array( $refund, 'get_amount' ) ) ) {
			$refund_total = abs( (float) $refund->get_amount() );
		} elseif ( is_callable( array( $refund, 'get_total' ) ) ) {
			$refund_total = abs( (float) $refund->get_total() );
		}

		$net_refund_total = 0.0;

		if ( $refund_total > 0 ) {
			$net_refund_total = max(
				0,
				$refund_total
				- $this->get_refund_non_product_total( $refund )
			);
		}

		return $this->round_amount( max( $product_total, $net_refund_total ) );
	}

	/**
	 * Calculate the non-product portion of one refund.
	 *
	 * @param  WC_Order_Refund $refund WooCommerce refund order.
	 * @return float
	 */
	protected function get_refund_non_product_total( $refund ) {
		$shipping_total = 0.0;
		$fee_total      = 0.0;
		$tax_total      = 0.0;

		if ( ! $this->is_refund_order( $refund ) ) {
			return 0.0;
		}

		foreach ( $refund->get_items( 'shipping' ) as $shipping_item ) {
			if ( ! is_object( $shipping_item ) || ! is_callable( array( $shipping_item, 'get_total' ) ) ) {
				continue;
			}

			$shipping_total += abs( (float) $shipping_item->get_total() );
		}

		foreach ( $refund->get_items( 'fee' ) as $fee_item ) {
			if ( ! is_object( $fee_item ) || ! is_callable( array( $fee_item, 'get_total' ) ) ) {
				continue;
			}

			$fee_total += abs( (float) $fee_item->get_total() );
		}

		if ( is_callable( array( $refund, 'get_total_tax' ) ) ) {
			$tax_total = abs( (float) $refund->get_total_tax() );
		}

		return $this->round_amount( $shipping_total + $fee_total + $tax_total );
	}

	/**
	 * Calculate the invalidated commission share from the refunded base amount.
	 *
	 * @param  float $original_amount Original commission amount.
	 * @param  float $base_amount     Original base amount.
	 * @param  float $refunded_base   Refunded base amount.
	 * @return float
	 */
	protected function calculate_invalidated_amount_from_base_share( $original_amount, $base_amount, $refunded_base ) {
		$original_amount = max( 0, (float) $original_amount );
		$base_amount     = max( 0, (float) $base_amount );
		$refunded_base   = max( 0, (float) $refunded_base );

		if ( $original_amount <= 0 || $base_amount <= 0 || $refunded_base <= 0 ) {
			return 0.0;
		}

		return $this->round_amount( $original_amount * ( $refunded_base / $base_amount ) );
	}

	/**
	 * Apply a forced full-status adjustment to all commissions on an order.
	 *
	 * @param  int    $order_id    Order ID.
	 * @param  string $reason_code Reason code.
	 * @return void
	 */
	protected function apply_forced_order_status_adjustment( $order_id, $reason_code ) {
		$order_id = absint( $order_id );

		if ( $order_id < 1 || ! $this->is_woocommerce_available() ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$commissions = $this->commission_dao->get_commissions_by_order_id( $order_id );

		foreach ( $commissions as $commission ) {
			$this->apply_order_adjustment_to_commission( $order, $commission, null, true, $reason_code );
		}
	}

	/**
	 * Record one adjustment-history entry in meta.
	 *
	 * @param  array  $meta          Existing meta.
	 * @param  string $history_key   Unique history key.
	 * @param  array  $history_value History payload.
	 * @return array<string, mixed>
	 */
	protected function record_adjustment_history( $meta, $history_key, $history_value ) {
		$meta = is_array( $meta ) ? $meta : array();

		if ( ! isset( $meta['adjustment_history'] ) || ! is_array( $meta['adjustment_history'] ) ) {
			$meta['adjustment_history'] = array();
		}

		$meta['adjustment_history'][ $history_key ] = $history_value;

		return $meta;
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
				'referral_code',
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
	 * Get a cached tracking summary.
	 *
	 * @param  int $tracking_id Tracking ID.
	 * @return array<string, mixed>|null
	 */
	protected function get_tracking_record( $tracking_id ) {
		$tracking_id = absint( $tracking_id );

		if ( $tracking_id < 1 ) {
			return null;
		}

		if ( array_key_exists( $tracking_id, $this->tracking_cache ) ) {
			return false === $this->tracking_cache[ $tracking_id ] ? null : $this->tracking_cache[ $tracking_id ];
		}

		$tracking = $this->tracking_dao->get_tracking( $tracking_id );

		if ( empty( $tracking ) ) {
			$this->tracking_cache[ $tracking_id ] = false;
			return null;
		}

		$this->tracking_cache[ $tracking_id ] = $tracking;
		return $tracking;
	}

	/**
	 * Hydrate one commission row for the admin list page.
	 *
	 * @param  array $commission   Commission row.
	 * @param  array $meta         Snapshot meta.
	 * @param  array $payment_link Active payment-batch link.
	 * @return array<string, mixed>
	 */
	protected function hydrate_commission_for_list( $commission, $meta = array(), $payment_link = array() ) {
		$commission                          = is_array( $commission ) ? $commission : array();
		$meta                                = is_array( $meta ) ? $meta : array();
		$payment_link                        = is_array( $payment_link ) ? $payment_link : array();
		$affiliate_name                      = isset( $commission['affiliate_name'] ) ? (string) $commission['affiliate_name'] : '';
		$affiliate_number                    = isset( $commission['affiliate_number_label'] ) ? (string) $commission['affiliate_number_label'] : '';
		$tracking_number                     = isset( $commission['tracking_number_label'] ) ? (string) $commission['tracking_number_label'] : '';
		$currency                            = isset( $commission['currency'] ) ? (string) $commission['currency'] : '';
		$commission['status_label']          = NXTAF_Config::get_commission_status_label( isset( $commission['status'] ) ? $commission['status'] : '' );
		$commission['reason_label']          = NXTAF_Config::get_commission_reason_code_label( isset( $commission['reason_code'] ) ? $commission['reason_code'] : '' );
		$commission['source_label']          = NXTAF_Config::get_tracking_source_type_label( isset( $commission['source_type'] ) ? $commission['source_type'] : '' );
		$commission['commission_type_label'] = NXTAF_Config::get_commission_type_label( isset( $commission['commission_type'] ) ? $commission['commission_type'] : '' );

		if ( '' === $affiliate_name ) {
			$affiliate_name = isset( $meta['affiliate_name_snapshot'] ) ? (string) $meta['affiliate_name_snapshot'] : '';
		}

		if ( '' === $affiliate_number ) {
			$affiliate_number = isset( $meta['affiliate_number_snapshot'] ) ? (string) $meta['affiliate_number_snapshot'] : '';
		}

		if ( '' === $tracking_number ) {
			$tracking_number = isset( $meta['tracking_number_snapshot'] ) ? (string) $meta['tracking_number_snapshot'] : '';
		}

		$commission['affiliate_label']           = $this->build_affiliate_label_from_values( $affiliate_name, $affiliate_number );
		$commission['tracking_number_label']     = $tracking_number;
		$commission['coupon_code_snapshot']      = NXTAF_Config::format_coupon_code_for_display( isset( $commission['coupon_code_snapshot'] ) ? $commission['coupon_code_snapshot'] : '' );
		$commission['customer_label']            = $this->build_customer_label( $commission );
		$commission['base_amount_display']       = $this->format_money( isset( $commission['base_amount'] ) ? (float) $commission['base_amount'] : 0, $currency );
		$commission['commission_amount_display'] = $this->format_money( isset( $commission['commission_amount'] ) ? (float) $commission['commission_amount'] : 0, $currency );
		$commission['commission_rate_display']   = 'percentage' === ( isset( $commission['commission_type'] ) ? $commission['commission_type'] : '' )
		? $this->format_decimal( isset( $commission['commission_rate'] ) ? (float) $commission['commission_rate'] : 0 ) . '%'
		: $this->format_money( isset( $commission['commission_rate'] ) ? (float) $commission['commission_rate'] : 0, $currency );
		$commission                              = $this->attach_payment_batch_context( $commission, $payment_link );
		$commission['available_actions']         = $this->get_available_actions_for_status(
			isset( $commission['status'] ) ? $commission['status'] : '',
			$payment_link
		);

		return $commission;
	}

	/**
	 * Hydrate one commission row for the detail page.
	 *
	 * @param  array $commission Commission row.
	 * @return array<string, mixed>
	 */
	protected function hydrate_commission_for_detail( $commission ) {
		$commission   = is_array( $commission ) ? $commission : array();
		$meta         = NXTAF_Json_Helper::decode( isset( $commission['meta_json'] ) ? $commission['meta_json'] : '{}', array() );
		$affiliate    = $this->get_affiliate_summary( isset( $commission['affiliate_id'] ) ? absint( $commission['affiliate_id'] ) : 0 );
		$tracking     = $this->get_tracking_record( isset( $commission['tracking_id'] ) ? absint( $commission['tracking_id'] ) : 0 );
		$currency     = isset( $commission['currency'] ) ? (string) $commission['currency'] : '';
		$tracking_url = '';

		if ( isset( $tracking['id'] ) ) {
			$tracking_url = add_query_arg(
				array(
					'page'        => NXTAF_Config::get_tracking_page_slug(),
					'action'      => 'view',
					'tracking_id' => absint( $tracking['id'] ),
				),
				admin_url( 'admin.php' )
			);
		}

		if ( empty( $affiliate ) ) {
			$affiliate = array(
				'affiliate_number' => isset( $meta['affiliate_number_snapshot'] ) ? $meta['affiliate_number_snapshot'] : '',
				'full_name'        => isset( $meta['affiliate_name_snapshot'] ) ? $meta['affiliate_name_snapshot'] : '',
				'email'            => isset( $meta['affiliate_email_snapshot'] ) ? $meta['affiliate_email_snapshot'] : '',
			);
		}

		if ( empty( $tracking ) ) {
			$tracking = array(
				'tracking_number'      => isset( $meta['tracking_number_snapshot'] ) ? $meta['tracking_number_snapshot'] : '',
				'source_type'          => isset( $commission['source_type'] ) ? $commission['source_type'] : '',
				'source_value'         => isset( $commission['source_value'] ) ? $commission['source_value'] : '',
				'coupon_id'            => isset( $commission['coupon_id'] ) ? $commission['coupon_id'] : 0,
				'coupon_code_snapshot' => isset( $commission['coupon_code_snapshot'] ) ? $commission['coupon_code_snapshot'] : '',
			);
		}

		$payment_link = $this->get_active_payment_link_for_commission( isset( $commission['id'] ) ? absint( $commission['id'] ) : 0 );

		$commission['status_label']                 = NXTAF_Config::get_commission_status_label( isset( $commission['status'] ) ? $commission['status'] : '' );
		$commission['reason_label']                 = NXTAF_Config::get_commission_reason_code_label( isset( $commission['reason_code'] ) ? $commission['reason_code'] : '' );
		$commission['source_label']                 = NXTAF_Config::get_tracking_source_type_label( isset( $commission['source_type'] ) ? $commission['source_type'] : '' );
		$commission['commission_type_label']        = NXTAF_Config::get_commission_type_label( isset( $commission['commission_type'] ) ? $commission['commission_type'] : '' );
		$commission['base_amount_display']          = $this->format_money( isset( $commission['base_amount'] ) ? (float) $commission['base_amount'] : 0, $currency );
		$commission['original_amount_display']      = $this->format_money( isset( $commission['original_amount'] ) ? (float) $commission['original_amount'] : 0, $currency );
		$commission['commission_amount_display']    = $this->format_money( isset( $commission['commission_amount'] ) ? (float) $commission['commission_amount'] : 0, $currency );
		$commission['invalidated_amount_display']   = $this->format_money( isset( $commission['invalidated_amount'] ) ? (float) $commission['invalidated_amount'] : 0, $currency );
		$commission['commission_rate_display']      = 'percentage' === ( isset( $commission['commission_type'] ) ? $commission['commission_type'] : '' )
		? $this->format_decimal( isset( $commission['commission_rate'] ) ? (float) $commission['commission_rate'] : 0 ) . '%'
		: $this->format_money( isset( $commission['commission_rate'] ) ? (float) $commission['commission_rate'] : 0, $currency );
		$commission['tracking_number_label']        = isset( $tracking['tracking_number'] ) ? $tracking['tracking_number'] : '';
		$commission['coupon_code_snapshot']         = NXTAF_Config::format_coupon_code_for_display( isset( $commission['coupon_code_snapshot'] ) ? $commission['coupon_code_snapshot'] : '' );
		$commission['coupon_mapping_status_label']  = NXTAF_Config::get_coupon_mapping_status_label( isset( $meta['coupon_mapping_status_snapshot'] ) ? $meta['coupon_mapping_status_snapshot'] : '' );
		$commission['coupon_status_snapshot_label'] = NXTAF_Config::get_coupon_status_snapshot_label( isset( $meta['coupon_status_snapshot'] ) ? $meta['coupon_status_snapshot'] : '' );
		$commission                                 = $this->attach_payment_batch_context( $commission, $payment_link );
		$commission['available_actions']            = $this->get_available_actions_for_status(
			isset( $commission['status'] ) ? $commission['status'] : '',
			$payment_link
		);
		$commission['tracking_view_url']            = $tracking_url;
		$commission['order_edit_url']               = $this->get_order_edit_url( isset( $commission['order_id'] ) ? absint( $commission['order_id'] ) : 0 );

		return array(
			'commission' => $commission,
			'affiliate'  => $affiliate,
			'tracking'   => $tracking,
			'payment'    => $payment_link,
			'meta'       => $meta,
		);
	}

	/**
	 * Attach payout-batch context to one commission row.
	 *
	 * @param  array $commission   Commission row.
	 * @param  array $payment_link Payment link row.
	 * @return array<string, mixed>
	 */
	protected function attach_payment_batch_context( $commission, $payment_link ) {
		$commission                                 = is_array( $commission ) ? $commission : array();
		$payment_link                               = is_array( $payment_link ) ? $payment_link : array();
		$payment_status                             = isset( $payment_link['payment_status'] ) ? sanitize_key( (string) $payment_link['payment_status'] ) : '';
		$payment_origin                             = $this->get_payment_origin_from_link( $payment_link );
		$payment_id                                 = isset( $payment_link['payment_id'] ) ? absint( $payment_link['payment_id'] ) : 0;
		$commission['payment_id']                   = $payment_id;
		$commission['payment_status']               = $payment_status;
		$commission['payment_origin']               = $payment_origin;
		$commission['payment_number']               = isset( $payment_link['payment_number'] ) ? (string) $payment_link['payment_number'] : '';
		$commission['payment_status_context_label'] = $this->get_commission_payment_state_label( $payment_status, $payment_origin );
		$commission['payment_view_url']             = $payment_id > 0
		? add_query_arg(
			array(
				'page'       => NXTAF_Config::get_payments_page_slug(),
				'action'     => 'view',
				'payment_id' => $payment_id,
			),
			admin_url( 'admin.php' )
		)
		: '';
		$commission['has_active_payment_batch']     = $payment_id > 0 && '' !== $payment_status;

		return $commission;
	}

	/**
	 * Get active payment links for a commission set.
	 *
	 * @param  array $commission_ids Commission IDs.
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_active_payment_links_for_commissions( $commission_ids ) {
		if ( ! $this->payment_item_dao instanceof NXTAF_Payment_Item_DAO ) {
			return array();
		}

		$rows = $this->payment_item_dao->get_payment_items_for_commissions( $commission_ids, true );
		$map  = array();

		foreach ( $rows as $row ) {
			$commission_id = isset( $row['commission_id'] ) ? absint( $row['commission_id'] ) : 0;

			if ( $commission_id < 1 || isset( $map[ $commission_id ] ) ) {
				continue;
			}

			$map[ $commission_id ] = $row;
		}

		return $map;
	}

	/**
	 * Get the active payment link for one commission.
	 *
	 * @param  int $commission_id Commission ID.
	 * @return array<string, mixed>
	 */
	protected function get_active_payment_link_for_commission( $commission_id ) {
		$commission_id = absint( $commission_id );

		if ( $commission_id < 1 ) {
			return array();
		}

		$links = $this->get_active_payment_links_for_commissions( array( $commission_id ) );

		return isset( $links[ $commission_id ] ) ? $links[ $commission_id ] : array();
	}

	/**
	 * Determine whether one payment status locks commission-side state changes.
	 *
	 * @param  string $payment_status Payment status.
	 * @return bool
	 */
	protected function is_payment_batch_locked_status( $payment_status ) {
		return in_array( sanitize_key( (string) $payment_status ), array( 'draft', 'hold', 'processing', 'paid' ), true );
	}

	/**
	 * Determine whether one payment link locks commission-side state changes.
	 *
	 * @param  array $payment_link Active payment link row.
	 * @return bool
	 */
	protected function is_payment_link_batch_lock( $payment_link ) {
		$payment_link = is_array( $payment_link ) ? $payment_link : array();
		$payment_id   = isset( $payment_link['payment_id'] ) ? absint( $payment_link['payment_id'] ) : 0;
		$status       = isset( $payment_link['payment_status'] ) ? $payment_link['payment_status'] : '';

		return $payment_id > 0 && $this->is_payment_batch_locked_status( $status );
	}

	/**
	 * Determine whether a commission is locked by a non-cancelled payment batch.
	 *
	 * @param  int $commission_id Commission ID.
	 * @return bool
	 */
	protected function is_commission_locked_by_payment_batch( $commission_id ) {
		return $this->is_payment_link_batch_lock( $this->get_active_payment_link_for_commission( $commission_id ) );
	}

	/**
	 * Get the payout-state label shown on commission screens.
	 *
	 * @param  string $payment_status Payment status.
	 * @param  string $payment_origin Payment origin marker.
	 * @return string
	 */
	protected function get_commission_payment_state_label( $payment_status, $payment_origin = '' ) {
		switch ( sanitize_key( (string) $payment_status ) ) {
			case 'draft':
				return __( 'In Draft Payout', 'nxt-affiliate' );

			case 'hold':
				return __( 'On Hold in Payout', 'nxt-affiliate' );

			case 'processing':
				return __( 'In Processing Payout', 'nxt-affiliate' );

			case 'paid':
				if ( 'direct_commission_settlement' === sanitize_key( (string) $payment_origin ) ) {
					return __( 'Paid', 'nxt-affiliate' );
				}

				return __( 'Paid via Payout', 'nxt-affiliate' );
		}

		return '' !== $payment_status ? NXTAF_Config::get_payment_status_label( $payment_status ) : '';
	}

	/**
	 * Read the payment-origin marker from one payment-item link.
	 *
	 * @param  array $payment_link Payment link row.
	 * @return string
	 */
	protected function get_payment_origin_from_link( $payment_link ) {
		$payment_link = is_array( $payment_link ) ? $payment_link : array();
		$meta         = NXTAF_Json_Helper::decode( isset( $payment_link['meta_json'] ) ? $payment_link['meta_json'] : '{}', array() );
		$origin       = isset( $meta['payment_origin_snapshot'] ) ? sanitize_key( (string) $meta['payment_origin_snapshot'] ) : '';

		return 'direct_commission_settlement' === $origin ? $origin : 'payout_batch';
	}

	/**
	 * Get list snapshot meta for rows that lost live relational labels.
	 *
	 * @param  array $items Commission list rows.
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_list_snapshot_meta( $items ) {
		$commission_ids = array();

		foreach ( (array) $items as $item ) {
			$commission_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;

			if ( $commission_id < 1 ) {
				continue;
			}

			$has_live_labels = ! empty( $item['affiliate_name'] ) || ! empty( $item['tracking_number_label'] );

			if ( ! $has_live_labels ) {
				$commission_ids[] = $commission_id;
			}
		}

		return $this->commission_dao->get_commission_meta_by_ids( $commission_ids );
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
	 * Build a readable customer label.
	 *
	 * @param  array $commission Commission row.
	 * @return string
	 */
	protected function build_customer_label( $commission ) {
		$email       = isset( $commission['customer_email'] ) ? (string) $commission['customer_email'] : '';
		$customer_id = isset( $commission['customer_id'] ) ? absint( $commission['customer_id'] ) : 0;

		if ( '' !== $email && $customer_id > 0 ) {
			return sprintf(
			/* translators: 1: customer email, 2: customer user ID */
				__( '%1$s (User #%2$d)', 'nxt-affiliate' ),
				$email,
				$customer_id
			);
		}

		if ( '' !== $email ) {
			return $email;
		}

		if ( $customer_id > 0 ) {
			return sprintf(
			/* translators: %d: customer user ID */
				__( 'User #%d', 'nxt-affiliate' ),
				$customer_id
			);
		}

		return __( 'Guest checkout', 'nxt-affiliate' );
	}

	/**
	 * Get available row actions for one commission status.
	 *
	 * @param  string $status       Commission status.
	 * @param  array  $payment_link Active payment-batch link.
	 * @return array<string, string>
	 */
	protected function get_available_actions_for_status( $status, $payment_link = array() ) {
		$status         = sanitize_key( (string) $status );
		$payment_link   = is_array( $payment_link ) ? $payment_link : array();
		$payment_status = isset( $payment_link['payment_status'] ) ? sanitize_key( (string) $payment_link['payment_status'] ) : '';
		$actions        = array(
			'view' => __( 'View', 'nxt-affiliate' ),
		);

		if ( $this->is_payment_link_batch_lock( $payment_link ) ) {
			return $actions;
		}

		switch ( $status ) {
			case 'pending':
				$actions['approve']    = __( 'Approve', 'nxt-affiliate' );
				$actions['reject']     = __( 'Reject', 'nxt-affiliate' );
				$actions['invalidate'] = __( 'Invalidate', 'nxt-affiliate' );
				break;

			case 'approved':
				if ( ! in_array( $payment_status, array( 'draft', 'hold', 'processing', 'paid' ), true ) ) {
					$actions['mark_paid'] = __( 'Mark as Paid', 'nxt-affiliate' );
				}
				$actions['invalidate'] = __( 'Invalidate', 'nxt-affiliate' );
				break;

			case 'paid':
				$actions['invalidate'] = __( 'Invalidate', 'nxt-affiliate' );
				break;
		}

		return $actions;
	}

	/**
	 * Format a decimal value for database-safe storage.
	 *
	 * @param  float $value Decimal value.
	 * @return float
	 */
	protected function round_amount( $value ) {
		return round( (float) $value, 6 );
	}

	/**
	 * Format a decimal value for display.
	 *
	 * @param  float $value Decimal value.
	 * @return string
	 */
	protected function format_decimal( $value ) {
		return number_format( (float) $value, 2, '.', '' );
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
	 * Build a WooCommerce admin order-edit URL.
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
	 * Dispatch a commission-related audit event.
	 *
	 * @param  string $event   Event key.
	 * @param  array  $subject Event subject.
	 * @param  array  $context Event context.
	 * @return void
	 */
	protected function dispatch_commission_event( $event, $subject, $context = array() ) {
		if ( $this->audit_service instanceof NXTAF_Audit_Service && method_exists( $this->audit_service, $event ) ) {
			$this->audit_service->{$event}( $subject, $context );
			return;
		}

		do_action( 'nxtaf_audit_event', $event, $subject, $context );
		do_action( 'nxtaf_' . $event, $subject, $context );
	}

	/**
	 * Format the final commission number.
	 *
	 * @param  int $commission_id Commission ID.
	 * @return string
	 */
	protected function format_commission_number( $commission_id ) {
		$padding = max( 1, NXTAF_Config::get_commission_number_padding() );

		return NXTAF_Config::get_commission_number_prefix() . str_pad( (string) absint( $commission_id ), $padding, '0', STR_PAD_LEFT );
	}

	/**
	 * Generate a temporary commission number.
	 *
	 * @return string
	 */
	protected function generate_temporary_commission_number() {
		return 'TEMP-COM-' . gmdate( 'YmdHis' ) . '-' . wp_generate_password( 4, false, false );
	}
}
