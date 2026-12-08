<?php
/**
 * Tracking business logic.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Tracking_Service
 */
class NXTAF_Tracking_Service {


	/**
	 * Tracking DAO.
	 *
	 * @var NXTAF_Tracking_DAO
	 */
	protected $tracking_dao;

	/**
	 * Tracking validator.
	 *
	 * @var NXTAF_Tracking_Validator
	 */
	protected $validator;

	/**
	 * Coupon service.
	 *
	 * @var NXTAF_Coupon_Service
	 */
	protected $coupon_service;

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
	 * Affiliate summary cache.
	 *
	 * @var array<int, array<string, mixed>|false>
	 */
	protected $affiliate_cache = array();

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Tracking_DAO                $tracking_dao      Tracking DAO.
	 * @param NXTAF_Tracking_Validator          $validator         Tracking validator.
	 * @param NXTAF_Coupon_Service              $coupon_service    Coupon service.
	 * @param NXTAF_Affiliate_DAO               $affiliate_dao     Affiliate DAO.
	 * @param NXTAF_Affiliate_Identity_Resolver $identity_resolver Identity resolver.
	 * @param NXTAF_Audit_Service               $audit_service     Audit service.
	 */
	public function __construct( $tracking_dao, $validator, $coupon_service, $affiliate_dao, $identity_resolver = null, $audit_service = null ) {
		$this->tracking_dao      = $tracking_dao;
		$this->validator         = $validator;
		$this->coupon_service    = $coupon_service;
		$this->affiliate_dao     = $affiliate_dao;
		$this->identity_resolver = $identity_resolver;
		$this->audit_service     = $audit_service;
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

		return __( 'WooCommerce must be active to process coupon-based attribution tracking. Existing tracking records remain visible, but new coupon tracking cannot run until WooCommerce is available again.', 'nxt-affiliate' );
	}

	/**
	 * Prepare tracking list query arguments.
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
	 * Get tracking rows for the admin list page.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_trackings( $args ) {
		$list = $this->tracking_dao->get_trackings( $args );
		$meta = $this->get_list_snapshot_meta( isset( $list['items'] ) ? $list['items'] : array() );

		foreach ( $list['items'] as $index => $tracking ) {
			$tracking_id             = isset( $tracking['id'] ) ? absint( $tracking['id'] ) : 0;
			$list['items'][ $index ] = $this->hydrate_tracking_for_list(
				$tracking,
				isset( $meta[ $tracking_id ] ) ? $meta[ $tracking_id ] : array()
			);
		}

		return $list;
	}

	/**
	 * Count tracking rows by tab.
	 *
	 * @return array<string, int>
	 */
	public function count_trackings_by_status() {
		return $this->tracking_dao->count_trackings_by_status();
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
			return NXTAF_Config::get_default_tracking_columns();
		}

		$columns = get_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'tracking_visible_columns' ), true );

		if ( ! is_array( $columns ) ) {
			return NXTAF_Config::get_default_tracking_columns();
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
		update_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'tracking_visible_columns' ), $columns );

		return NXTAF_Response::success(
			__( 'Column preferences saved.', 'nxt-affiliate' ),
			array(
				'columns' => $columns,
			)
		);
	}

	/**
	 * Get affiliate options for tracking filters.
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
	 * Get one tracking context for the detail page.
	 *
	 * @param  int $tracking_id Tracking ID.
	 * @return array<string, mixed>|null
	 */
	public function get_tracking_context( $tracking_id ) {
		$tracking = $this->tracking_dao->get_tracking( $tracking_id );

		if ( empty( $tracking ) ) {
			return null;
		}

		return $this->hydrate_tracking_for_detail( $tracking );
	}

	/**
	 * Handle the standard WooCommerce checkout order-processed hook.
	 *
	 * @param  int $order_id Order ID.
	 * @return void
	 */
	public function handle_checkout_order_processed( $order_id ) {
		$this->track_order_coupon_attribution( $order_id );
	}

	/**
	 * Handle the Store API checkout order-processed hook.
	 *
	 * @param  WC_Order $order WooCommerce order.
	 * @return void
	 */
	public function handle_store_api_checkout_order_processed( $order ) {
		if ( $order instanceof WC_Order ) {
			$this->track_order_coupon_attribution( $order->get_id() );
		}
	}

	/**
	 * Track coupon attribution for one WooCommerce order.
	 *
	 * @param  int $order_id WooCommerce order ID.
	 * @return array<string, mixed>
	 */
	public function track_order_coupon_attribution( $order_id ) {
		$order_id = absint( $order_id );

		if ( ! NXTAF_Config::is_coupon_tracking_enabled() ) {
			return NXTAF_Response::success( __( 'Coupon tracking is disabled.', 'nxt-affiliate' ) );
		}

		if ( ! $this->is_woocommerce_available() ) {
			return NXTAF_Response::error( $this->get_woocommerce_notice() );
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return $this->maybe_log_rejected_tracking(
				array(
					'order_id'    => $order_id,
					'status'      => 'rejected',
					'reason_code' => 'order_not_found',
					'notes'       => __( 'Coupon attribution could not run because the WooCommerce order was not found.', 'nxt-affiliate' ),
					'meta_json'   => NXTAF_Json_Helper::encode(
						array(
							'applied_coupons' => array(),
							'attempts'        => array(),
						)
					),
				)
			);
		}

		$resolution = $this->resolve_order_coupon_affiliate( $order );

		if ( empty( $resolution['attempted'] ) ) {
			return NXTAF_Response::success( __( 'No coupons were applied to this order.', 'nxt-affiliate' ) );
		}

		return $this->store_order_coupon_resolutions( $order, $resolution );
	}

	/**
	 * Resolve the winning affiliate candidate for one WooCommerce order.
	 *
	 * @param  WC_Order $order WooCommerce order.
	 * @return array<string, mixed>
	 */
	public function resolve_order_coupon_affiliate( $order ) {
		$applied_coupons = $this->get_order_coupon_codes( $order );
		$coupon_results  = array();
		$candidates      = array();
		$winner          = array();
		$first_reason    = '';
		$best_rejected   = array();
		$best_score      = -1;
		$strategy        = NXTAF_Config::get_tracking_winning_coupon_strategy();
		$order_id        = $order instanceof WC_Order ? absint( $order->get_id() ) : 0;

		if ( empty( $applied_coupons ) ) {
			return array(
				'attempted'               => false,
				'allowed'                 => false,
				'reason'                  => '',
				'order_applied_coupons'   => array(),
				'applied_coupons'         => array(),
				'winner'                  => array(),
				'winning_coupon'          => '',
				'winning_strategy'        => $strategy,
				'attempts'                => array(),
				'best_rejected_context'   => array(),
				'valid_candidates'        => array(),
				'multiple_valid_coupons'  => array(),
				'matched_coupon_count'    => 0,
				'matched_affiliate_count' => 0,
				'attribution_mode'        => '',
				'is_multi_coupon'         => false,
				'is_multi_affiliate'      => false,
				'winner_count'            => 0,
				'attribution_group_key'   => '',
			);
		}

		$resolved_coupon_set = $this->coupon_service->resolve_applied_coupon_affiliates( $applied_coupons );
		$attempts            = isset( $resolved_coupon_set['attempts'] ) && is_array( $resolved_coupon_set['attempts'] ) ? $resolved_coupon_set['attempts'] : array();
		$resolutions         = isset( $resolved_coupon_set['resolutions'] ) && is_array( $resolved_coupon_set['resolutions'] ) ? $resolved_coupon_set['resolutions'] : array();

		foreach ( $resolutions as $resolved_coupon ) {
			$coupon_code = isset( $resolved_coupon['coupon_code'] ) ? (string) $resolved_coupon['coupon_code'] : '';
			$resolution  = isset( $resolved_coupon['resolution'] ) && is_array( $resolved_coupon['resolution'] ) ? $resolved_coupon['resolution'] : array();
			$coupon      = isset( $resolution['coupon'] ) && is_array( $resolution['coupon'] ) ? $resolution['coupon'] : array();
			$mapping     = isset( $resolution['mapping'] ) && is_array( $resolution['mapping'] ) ? $resolution['mapping'] : array();
			$affiliate   = isset( $resolution['affiliate'] ) && is_array( $resolution['affiliate'] ) ? $resolution['affiliate'] : array();
			$reason      = isset( $resolution['reason'] ) ? (string) $resolution['reason'] : '';
			$context     = $this->build_resolution_candidate_context( $coupon_code, $affiliate, $mapping, $coupon );
			$score       = $this->score_resolution_context( $context );

			if ( '' === $first_reason && '' !== $reason ) {
				$first_reason = $reason;
			}

			if ( $score > $best_score ) {
				$best_rejected = $context;
				$best_score    = $score;
			}

			$coupon_results[] = array(
				'coupon_code' => $coupon_code,
				'resolution'  => $resolution,
				'context'     => $context,
			);

			if ( empty( $resolution['allowed'] ) ) {
				continue;
			}

			$candidates[] = $context;
			if ( empty( $winner ) ) {
				$winner = $context;
			}
		}

		$matched_coupon_count    = count( $candidates );
		$matched_affiliate_ids   = array_values(
			array_unique(
				array_filter(
					array_map(
						static function ( $candidate ) {
							return isset( $candidate['affiliate_id'] ) ? absint( $candidate['affiliate_id'] ) : 0;
						},
						$candidates
					)
				)
			)
		);
		$matched_affiliate_count = count( $matched_affiliate_ids );
		$is_multi_coupon         = $matched_coupon_count > 1;
		$is_multi_affiliate      = $matched_affiliate_count > 1;
		$winner_count            = ! empty( $winner ) ? 1 : 0;
		$attribution_mode        = 'no_affiliate_coupon';

		if ( ! empty( $winner ) ) {
			if ( $is_multi_affiliate ) {
				$attribution_mode = 'multi_affiliate_single_winner';
			} elseif ( $is_multi_coupon ) {
				$attribution_mode = 'same_affiliate_multi_coupon';
			} else {
				$attribution_mode = 'single_winner';
			}
		}
		$reason_code  = ! empty( $winner ) ? '' : ( '' !== $first_reason ? $first_reason : 'coupon_not_mapped' );
		$row_outcomes = $this->build_order_coupon_row_outcomes(
			$coupon_results,
			$winner,
			$matched_coupon_count,
			$matched_affiliate_count,
			$is_multi_coupon,
			$is_multi_affiliate
		);

		return array(
			'attempted'               => true,
			'allowed'                 => ! empty( $winner ),
			'reason'                  => $reason_code,
			'order_applied_coupons'   => $applied_coupons,
			'applied_coupons'         => $this->build_matched_coupon_meta_items( $candidates ),
			'winner'                  => $winner,
			'winning_coupon'          => ! empty( $winner['coupon_code_snapshot'] ) ? $winner['coupon_code_snapshot'] : '',
			'winning_strategy'        => $strategy,
			'attempts'                => $attempts,
			'best_rejected_context'   => $best_rejected,
			'valid_candidates'        => $candidates,
			'multiple_valid_coupons'  => count( $candidates ) > 1 ? array_slice( wp_list_pluck( $candidates, 'coupon_code_snapshot' ), 1 ) : array(),
			'matched_coupon_count'    => $matched_coupon_count,
			'matched_affiliate_count' => $matched_affiliate_count,
			'attribution_mode'        => $attribution_mode,
			'is_multi_coupon'         => $is_multi_coupon,
			'is_multi_affiliate'      => $is_multi_affiliate,
			'winner_count'            => $winner_count,
			'attribution_group_key'   => $this->build_attribution_group_key( $order_id, 'coupon' ),
			'row_outcomes'            => $row_outcomes,
		);
	}

	/**
	 * Create a tracked coupon attribution row.
	 *
	 * @param  array $data Prepared payload.
	 * @return array<string, mixed>
	 */
	public function create_coupon_tracking( $data ) {
		$data      = is_array( $data ) ? $data : array();
		$timestamp = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$payload   = wp_parse_args(
			$data,
			array(
				'affiliate_id'            => 0,
				'source_type'             => 'coupon',
				'source_value'            => '',
				'coupon_id'               => 0,
				'coupon_code_snapshot'    => '',
				'order_id'                => 0,
				'customer_id'             => null,
				'customer_email'          => '',
				'status'                  => 'tracked',
				'reason_code'             => '',
				'matched_coupon_count'    => 0,
				'matched_affiliate_count' => 0,
				'attribution_mode'        => '',
				'is_multi_coupon'         => 0,
				'is_multi_affiliate'      => 0,
				'winner_count'            => 0,
				'attribution_group_key'   => '',
				'notes'                   => '',
				'meta_json'               => NXTAF_Json_Helper::encode( array() ),
				'campaign_id'             => null,
				'referral_code_snapshot'  => '',
				'created_at'              => $timestamp,
				'updated_at'              => $timestamp,
			)
		);

		$payload['affiliate_id']            = absint( $payload['affiliate_id'] );
		$payload['coupon_id']               = absint( $payload['coupon_id'] );
		$payload['order_id']                = absint( $payload['order_id'] );
		$payload['customer_id']             = $this->normalize_nullable_id( $payload['customer_id'] );
		$payload['campaign_id']             = $this->normalize_nullable_id( $payload['campaign_id'] );
		$payload['source_type']             = sanitize_key( $payload['source_type'] );
		$payload['status']                  = 'tracked';
		$payload['reason_code']             = '';
		$payload['matched_coupon_count']    = max( 0, absint( $payload['matched_coupon_count'] ) );
		$payload['matched_affiliate_count'] = max( 0, absint( $payload['matched_affiliate_count'] ) );
		$payload['attribution_mode']        = sanitize_key( $payload['attribution_mode'] );
		$payload['is_multi_coupon']         = ! empty( $payload['is_multi_coupon'] ) ? 1 : 0;
		$payload['is_multi_affiliate']      = ! empty( $payload['is_multi_affiliate'] ) ? 1 : 0;
		$payload['winner_count']            = max( 0, absint( $payload['winner_count'] ) );
		$payload['attribution_group_key']   = NXTAF_Sanitizer::clean_text( $payload['attribution_group_key'] );
		$payload['source_value']            = NXTAF_Sanitizer::clean_text( $payload['source_value'] );
		$payload['notes']                   = NXTAF_Sanitizer::clean_textarea( $payload['notes'] );
		$payload['customer_email']          = strtolower( NXTAF_Sanitizer::clean_email( $payload['customer_email'] ) );
		$payload['tracking_number']         = $this->generate_temporary_tracking_number();

		if ( $payload['affiliate_id'] < 1 || $payload['coupon_id'] < 1 || $payload['order_id'] < 1 || '' === $payload['source_type'] ) {
			return NXTAF_Response::error( __( 'Tracking payload is incomplete.', 'nxt-affiliate' ) );
		}

		$tracking_id = $this->tracking_dao->insert_tracking( $payload );

		if ( ! $tracking_id ) {
			return NXTAF_Response::error( __( 'The tracking record could not be created.', 'nxt-affiliate' ) );
		}

		$this->tracking_dao->update_tracking(
			$tracking_id,
			array(
				'tracking_number' => $this->format_tracking_number( $tracking_id ),
				'updated_at'      => $timestamp,
			)
		);

		$tracking = $this->tracking_dao->get_tracking( $tracking_id );
		$this->dispatch_tracking_event( 'tracking_recorded', is_array( $tracking ) ? $tracking : array() );

		return NXTAF_Response::success(
			__( 'Coupon attribution tracked successfully.', 'nxt-affiliate' ),
			array(
				'tracking_id' => $tracking_id,
				'tracking'    => $tracking,
			)
		);
	}

	/**
	 * Create a generic tracked attribution row.
	 *
	 * @param  array $data Prepared payload.
	 * @return array<string, mixed>
	 */
	public function create_tracking_record( $data ) {
		$data      = is_array( $data ) ? $data : array();
		$timestamp = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$payload   = wp_parse_args(
			$data,
			array(
				'affiliate_id'            => 0,
				'source_type'             => 'coupon',
				'source_value'            => '',
				'coupon_id'               => 0,
				'coupon_code_snapshot'    => '',
				'order_id'                => 0,
				'customer_id'             => null,
				'customer_email'          => '',
				'status'                  => 'tracked',
				'reason_code'             => '',
				'matched_coupon_count'    => 0,
				'matched_affiliate_count' => 0,
				'attribution_mode'        => '',
				'is_multi_coupon'         => 0,
				'is_multi_affiliate'      => 0,
				'winner_count'            => 0,
				'attribution_group_key'   => '',
				'notes'                   => '',
				'meta_json'               => NXTAF_Json_Helper::encode( array() ),
				'campaign_id'             => null,
				'referral_code_snapshot'  => '',
				'created_at'              => $timestamp,
				'updated_at'              => $timestamp,
			)
		);

		$payload['affiliate_id']            = absint( $payload['affiliate_id'] );
		$payload['coupon_id']               = absint( $payload['coupon_id'] );
		$payload['order_id']                = absint( $payload['order_id'] );
		$payload['customer_id']             = $this->normalize_nullable_id( $payload['customer_id'] );
		$payload['campaign_id']             = $this->normalize_nullable_id( $payload['campaign_id'] );
		$payload['source_type']             = sanitize_key( $payload['source_type'] );
		$payload['status']                  = 'tracked';
		$payload['reason_code']             = '';
		$payload['matched_coupon_count']    = max( 0, absint( $payload['matched_coupon_count'] ) );
		$payload['matched_affiliate_count'] = max( 0, absint( $payload['matched_affiliate_count'] ) );
		$payload['attribution_mode']        = sanitize_key( $payload['attribution_mode'] );
		$payload['is_multi_coupon']         = ! empty( $payload['is_multi_coupon'] ) ? 1 : 0;
		$payload['is_multi_affiliate']      = ! empty( $payload['is_multi_affiliate'] ) ? 1 : 0;
		$payload['winner_count']            = max( 0, absint( $payload['winner_count'] ) );
		$payload['attribution_group_key']   = NXTAF_Sanitizer::clean_text( $payload['attribution_group_key'] );
		$payload['source_value']            = NXTAF_Sanitizer::clean_text( $payload['source_value'] );
		$payload['notes']                   = NXTAF_Sanitizer::clean_textarea( $payload['notes'] );
		$payload['customer_email']          = strtolower( NXTAF_Sanitizer::clean_email( $payload['customer_email'] ) );
		$payload['tracking_number']         = $this->generate_temporary_tracking_number();

		if ( $payload['affiliate_id'] < 1 || $payload['order_id'] < 1 || '' === $payload['source_type'] ) {
			return NXTAF_Response::error( __( 'Tracking payload is incomplete.', 'nxt-affiliate' ) );
		}

		$tracking_id = $this->tracking_dao->insert_tracking( $payload );

		if ( ! $tracking_id ) {
			return NXTAF_Response::error( __( 'The tracking record could not be created.', 'nxt-affiliate' ) );
		}

		$this->tracking_dao->update_tracking(
			$tracking_id,
			array(
				'tracking_number' => $this->format_tracking_number( $tracking_id ),
				'updated_at'      => $timestamp,
			)
		);

		$tracking = $this->tracking_dao->get_tracking( $tracking_id );
		$this->dispatch_tracking_event( 'tracking_recorded', is_array( $tracking ) ? $tracking : array() );

		return NXTAF_Response::success(
			__( 'Attribution tracked successfully.', 'nxt-affiliate' ),
			array(
				'tracking_id' => $tracking_id,
				'tracking'    => $tracking,
			)
		);
	}

	/**
	 * Create a rejected tracking row when the setting is enabled.
	 *
	 * @param  array $data Prepared payload.
	 * @return array<string, mixed>
	 */
	public function reject_tracking_attempt( $data ) {
		$data      = is_array( $data ) ? $data : array();
		$timestamp = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$payload   = wp_parse_args(
			$data,
			array(
				'affiliate_id'            => 0,
				'source_type'             => 'coupon',
				'source_value'            => '',
				'coupon_id'               => 0,
				'coupon_code_snapshot'    => '',
				'order_id'                => 0,
				'customer_id'             => null,
				'customer_email'          => '',
				'status'                  => 'rejected',
				'reason_code'             => '',
				'matched_coupon_count'    => 0,
				'matched_affiliate_count' => 0,
				'attribution_mode'        => '',
				'is_multi_coupon'         => 0,
				'is_multi_affiliate'      => 0,
				'winner_count'            => 0,
				'attribution_group_key'   => '',
				'notes'                   => '',
				'meta_json'               => NXTAF_Json_Helper::encode( array() ),
				'campaign_id'             => null,
				'referral_code_snapshot'  => '',
				'created_at'              => $timestamp,
				'updated_at'              => $timestamp,
			)
		);

		$payload['affiliate_id']            = absint( $payload['affiliate_id'] );
		$payload['coupon_id']               = absint( $payload['coupon_id'] );
		$payload['order_id']                = absint( $payload['order_id'] );
		$payload['customer_id']             = $this->normalize_nullable_id( $payload['customer_id'] );
		$payload['campaign_id']             = $this->normalize_nullable_id( $payload['campaign_id'] );
		$payload['source_type']             = sanitize_key( $payload['source_type'] );
		$payload['status']                  = 'rejected';
		$payload['reason_code']             = sanitize_key( $payload['reason_code'] );
		$payload['matched_coupon_count']    = max( 0, absint( $payload['matched_coupon_count'] ) );
		$payload['matched_affiliate_count'] = max( 0, absint( $payload['matched_affiliate_count'] ) );
		$payload['attribution_mode']        = sanitize_key( $payload['attribution_mode'] );
		$payload['is_multi_coupon']         = ! empty( $payload['is_multi_coupon'] ) ? 1 : 0;
		$payload['is_multi_affiliate']      = ! empty( $payload['is_multi_affiliate'] ) ? 1 : 0;
		$payload['winner_count']            = max( 0, absint( $payload['winner_count'] ) );
		$payload['attribution_group_key']   = NXTAF_Sanitizer::clean_text( $payload['attribution_group_key'] );
		$payload['source_value']            = NXTAF_Sanitizer::clean_text( $payload['source_value'] );
		$payload['notes']                   = NXTAF_Sanitizer::clean_textarea( $payload['notes'] );
		$payload['customer_email']          = strtolower( NXTAF_Sanitizer::clean_email( $payload['customer_email'] ) );
		$payload['tracking_number']         = $this->generate_temporary_tracking_number();

		$tracking_id = $this->tracking_dao->insert_tracking( $payload );

		if ( ! $tracking_id ) {
			return NXTAF_Response::error( __( 'The rejected tracking record could not be created.', 'nxt-affiliate' ) );
		}

		$this->tracking_dao->update_tracking(
			$tracking_id,
			array(
				'tracking_number' => $this->format_tracking_number( $tracking_id ),
				'updated_at'      => $timestamp,
			)
		);

		$tracking = $this->tracking_dao->get_tracking( $tracking_id );
		$this->dispatch_tracking_event( 'tracking_rejected', is_array( $tracking ) ? $tracking : array() );

		return NXTAF_Response::success(
			__( 'Rejected tracking record stored.', 'nxt-affiliate' ),
			array(
				'tracking_id' => $tracking_id,
				'tracking'    => $tracking,
			)
		);
	}

	/**
	 * Create a generic rejected attribution row.
	 *
	 * @param  array $data Prepared payload.
	 * @return array<string, mixed>
	 */
	public function create_rejected_tracking_record( $data ) {
		$data      = is_array( $data ) ? $data : array();
		$timestamp = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$payload   = wp_parse_args(
			$data,
			array(
				'affiliate_id'            => 0,
				'source_type'             => 'coupon',
				'source_value'            => '',
				'coupon_id'               => 0,
				'coupon_code_snapshot'    => '',
				'order_id'                => 0,
				'customer_id'             => null,
				'customer_email'          => '',
				'status'                  => 'rejected',
				'reason_code'             => '',
				'matched_coupon_count'    => 0,
				'matched_affiliate_count' => 0,
				'attribution_mode'        => '',
				'is_multi_coupon'         => 0,
				'is_multi_affiliate'      => 0,
				'winner_count'            => 0,
				'attribution_group_key'   => '',
				'notes'                   => '',
				'meta_json'               => NXTAF_Json_Helper::encode( array() ),
				'campaign_id'             => null,
				'referral_code_snapshot'  => '',
				'created_at'              => $timestamp,
				'updated_at'              => $timestamp,
			)
		);

		$payload['affiliate_id']            = absint( $payload['affiliate_id'] );
		$payload['coupon_id']               = absint( $payload['coupon_id'] );
		$payload['order_id']                = absint( $payload['order_id'] );
		$payload['customer_id']             = $this->normalize_nullable_id( $payload['customer_id'] );
		$payload['campaign_id']             = $this->normalize_nullable_id( $payload['campaign_id'] );
		$payload['source_type']             = sanitize_key( $payload['source_type'] );
		$payload['status']                  = 'rejected';
		$payload['reason_code']             = sanitize_key( $payload['reason_code'] );
		$payload['matched_coupon_count']    = max( 0, absint( $payload['matched_coupon_count'] ) );
		$payload['matched_affiliate_count'] = max( 0, absint( $payload['matched_affiliate_count'] ) );
		$payload['attribution_mode']        = sanitize_key( $payload['attribution_mode'] );
		$payload['is_multi_coupon']         = ! empty( $payload['is_multi_coupon'] ) ? 1 : 0;
		$payload['is_multi_affiliate']      = ! empty( $payload['is_multi_affiliate'] ) ? 1 : 0;
		$payload['winner_count']            = max( 0, absint( $payload['winner_count'] ) );
		$payload['attribution_group_key']   = NXTAF_Sanitizer::clean_text( $payload['attribution_group_key'] );
		$payload['source_value']            = NXTAF_Sanitizer::clean_text( $payload['source_value'] );
		$payload['notes']                   = NXTAF_Sanitizer::clean_textarea( $payload['notes'] );
		$payload['customer_email']          = strtolower( NXTAF_Sanitizer::clean_email( $payload['customer_email'] ) );
		$payload['tracking_number']         = $this->generate_temporary_tracking_number();

		if ( $payload['order_id'] < 1 || '' === $payload['source_type'] ) {
			return NXTAF_Response::error( __( 'Rejected tracking payload is incomplete.', 'nxt-affiliate' ) );
		}

		$tracking_id = $this->tracking_dao->insert_tracking( $payload );

		if ( ! $tracking_id ) {
			return NXTAF_Response::error( __( 'The rejected tracking record could not be created.', 'nxt-affiliate' ) );
		}

		$this->tracking_dao->update_tracking(
			$tracking_id,
			array(
				'tracking_number' => $this->format_tracking_number( $tracking_id ),
				'updated_at'      => $timestamp,
			)
		);

		$tracking = $this->tracking_dao->get_tracking( $tracking_id );
		$this->dispatch_tracking_event( 'tracking_rejected', is_array( $tracking ) ? $tracking : array() );

		return NXTAF_Response::success(
			__( 'Rejected tracking record stored.', 'nxt-affiliate' ),
			array(
				'tracking_id' => $tracking_id,
				'tracking'    => $tracking,
			)
		);
	}

	/**
	 * Invalidate a previously tracked record.
	 *
	 * @param  int    $tracking_id Tracking ID.
	 * @param  string $reason      Optional reason code.
	 * @param  string $notes       Optional notes.
	 * @return array<string, mixed>
	 */
	public function invalidate_tracking( $tracking_id, $reason = '', $notes = '' ) {
		$validation = $this->validator->validate_invalidation_request( $tracking_id, $reason, $notes );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$tracking = $this->tracking_dao->get_tracking( $validation['data']['id'] );

		if ( empty( $tracking ) ) {
			return NXTAF_Response::error( __( 'Tracking record not found.', 'nxt-affiliate' ) );
		}

		$meta = NXTAF_Json_Helper::decode( isset( $tracking['meta_json'] ) ? $tracking['meta_json'] : '{}', array() );

		if ( ! empty( $validation['data']['notes'] ) ) {
			$meta['invalidation_notes'] = $validation['data']['notes'];
		}

		if ( ! empty( $validation['data']['reason_code'] ) ) {
			$meta['invalidation_reason_code'] = $validation['data']['reason_code'];
		}

		$updated = $this->tracking_dao->update_tracking(
			$validation['data']['id'],
			array(
				'status'      => 'invalidated',
				'reason_code' => $validation['data']['reason_code'],
				'notes'       => $validation['data']['notes'],
				'meta_json'   => NXTAF_Json_Helper::encode( $meta ),
				'updated_at'  => NXTAF_Datetime_Helper::get_current_utc_mysql(),
			)
		);

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The tracking record could not be invalidated.', 'nxt-affiliate' ) );
		}

		$updated_tracking = $this->tracking_dao->get_tracking( $validation['data']['id'] );
		$this->dispatch_tracking_event( 'tracking_invalidated', is_array( $updated_tracking ) ? $updated_tracking : array() );

		return NXTAF_Response::success(
			__( 'Tracking record invalidated.', 'nxt-affiliate' ),
			array(
				'tracking' => $updated_tracking,
			)
		);
	}

	/**
	 * Hydrate one tracking row for list display.
	 *
	 * @param  array $tracking Raw tracking row.
	 * @param  array $meta     Snapshot meta payload.
	 * @return array<string, mixed>
	 */
	protected function hydrate_tracking_for_list( $tracking, $meta = array() ) {
		$affiliate_id = isset( $tracking['affiliate_id'] ) ? absint( $tracking['affiliate_id'] ) : 0;
		$affiliate    = $this->get_affiliate_summary( $affiliate_id );
		$meta         = is_array( $meta ) ? $meta : array();
		$tracking     = $this->normalize_tracking_attribution_fields( $tracking, $meta );
		$tracking     = $this->apply_tracking_coupon_fallbacks( $tracking, $meta );

		if ( empty( $affiliate ) ) {
			$affiliate = array(
				'full_name'        => isset( $meta['affiliate_name_snapshot'] ) ? $meta['affiliate_name_snapshot'] : '',
				'affiliate_number' => isset( $meta['affiliate_number_snapshot'] ) ? $meta['affiliate_number_snapshot'] : '',
				'email'            => isset( $meta['affiliate_email_snapshot'] ) ? $meta['affiliate_email_snapshot'] : '',
				'referral_code'    => isset( $tracking['referral_code_snapshot'] ) && '' !== (string) $tracking['referral_code_snapshot']
				? $tracking['referral_code_snapshot']
				: ( isset( $meta['referral_code_snapshot'] ) ? $meta['referral_code_snapshot'] : '' ),
			);
		}

		$tracking['affiliate_label']      = $this->build_affiliate_label(
			! empty( $affiliate ) ? $affiliate : array(
				'full_name'        => isset( $tracking['affiliate_name'] ) ? $tracking['affiliate_name'] : '',
				'affiliate_number' => isset( $tracking['affiliate_number_label'] ) ? $tracking['affiliate_number_label'] : '',
			)
		);
		$tracking['coupon_code_snapshot'] = NXTAF_Config::format_coupon_code_for_display( isset( $tracking['coupon_code_snapshot'] ) ? $tracking['coupon_code_snapshot'] : '' );
		$tracking['customer_label']       = $this->build_customer_label( $tracking );
		$tracking['status_label']         = NXTAF_Config::get_tracking_status_label( isset( $tracking['status'] ) ? $tracking['status'] : '' );
		$tracking['source_label']         = NXTAF_Config::get_tracking_source_type_label( isset( $tracking['source_type'] ) ? $tracking['source_type'] : '' );
		$tracking['reason_label']         = NXTAF_Config::get_tracking_reason_code_label( isset( $tracking['reason_code'] ) ? $tracking['reason_code'] : '' );
		$tracking['notes_preview']        = $this->shorten_text( isset( $tracking['notes_preview_raw'] ) ? $tracking['notes_preview_raw'] : '' );

		return $tracking;
	}

	/**
	 * Hydrate one tracking row for detail display.
	 *
	 * @param  array $tracking Raw tracking row.
	 * @return array<string, mixed>
	 */
	protected function hydrate_tracking_for_detail( $tracking ) {
		$meta      = NXTAF_Json_Helper::decode( isset( $tracking['meta_json'] ) ? $tracking['meta_json'] : '{}', array() );
		$affiliate = $this->get_affiliate_summary( isset( $tracking['affiliate_id'] ) ? absint( $tracking['affiliate_id'] ) : 0 );
		$tracking  = $this->normalize_tracking_attribution_fields( $tracking, $meta );
		$tracking  = $this->apply_tracking_coupon_fallbacks( $tracking, $meta );

		if ( empty( $affiliate ) ) {
			$affiliate = array(
				'id'               => isset( $tracking['affiliate_id'] ) ? absint( $tracking['affiliate_id'] ) : 0,
				'affiliate_number' => isset( $meta['affiliate_number_snapshot'] ) ? $meta['affiliate_number_snapshot'] : '',
				'full_name'        => isset( $meta['affiliate_name_snapshot'] ) ? $meta['affiliate_name_snapshot'] : '',
				'email'            => isset( $meta['affiliate_email_snapshot'] ) ? $meta['affiliate_email_snapshot'] : '',
				'referral_code'    => isset( $tracking['referral_code_snapshot'] ) && '' !== (string) $tracking['referral_code_snapshot']
				? $tracking['referral_code_snapshot']
				: ( isset( $meta['referral_code_snapshot'] ) ? $meta['referral_code_snapshot'] : '' ),
			);
		}

		$tracking['status_label']                 = NXTAF_Config::get_tracking_status_label( isset( $tracking['status'] ) ? $tracking['status'] : '' );
		$tracking['source_label']                 = NXTAF_Config::get_tracking_source_type_label( isset( $tracking['source_type'] ) ? $tracking['source_type'] : '' );
		$tracking['reason_label']                 = NXTAF_Config::get_tracking_reason_code_label( isset( $tracking['reason_code'] ) ? $tracking['reason_code'] : '' );
		$tracking['coupon_mapping_status_label']  = NXTAF_Config::get_coupon_mapping_status_label( isset( $meta['coupon_mapping_status_snapshot'] ) ? $meta['coupon_mapping_status_snapshot'] : '' );
		$tracking['coupon_status_snapshot_label'] = NXTAF_Config::get_coupon_status_snapshot_label( isset( $meta['coupon_status_snapshot'] ) ? $meta['coupon_status_snapshot'] : '' );
		$tracking['attribution_mode_label']       = $this->get_tracking_attribution_mode_label( isset( $tracking['attribution_mode'] ) ? $tracking['attribution_mode'] : '' );
		$tracking['coupon_code_snapshot']         = NXTAF_Config::format_coupon_code_for_display( isset( $tracking['coupon_code_snapshot'] ) ? $tracking['coupon_code_snapshot'] : '' );
		$tracking['winning_coupon_code_label']    = $this->get_tracking_winning_coupon_code( $tracking, $meta );
		$tracking['winning_coupon_id_label']      = $this->get_tracking_winning_coupon_id( $tracking, $meta );
		$tracking['order_applied_coupons_label']  = $this->build_tracking_coupon_code_list(
			isset( $meta['order_applied_coupons'] ) && is_array( $meta['order_applied_coupons'] )
			? $meta['order_applied_coupons']
			: array()
		);
		$tracking['matched_coupons_label']        = $this->build_tracking_coupon_code_list_from_items(
			isset( $meta['applied_coupons'] ) && is_array( $meta['applied_coupons'] )
			? $meta['applied_coupons']
			: array()
		);
		$tracking['resolution_attempts']          = $this->build_tracking_resolution_attempts_for_display(
			isset( $meta['resolution_attempts'] ) && is_array( $meta['resolution_attempts'] )
			? $meta['resolution_attempts']
			: array()
		);
		$tracking['order_edit_url']               = $this->get_order_edit_url( isset( $tracking['order_id'] ) ? absint( $tracking['order_id'] ) : 0 );

		return array(
			'tracking'  => $tracking,
			'affiliate' => $affiliate,
			'meta'      => $meta,
		);
	}

	/**
	 * Build a tracked payload for insert.
	 *
	 * @param  WC_Order $order      WooCommerce order.
	 * @param  array    $winner     Winning candidate.
	 * @param  array    $resolution Resolution context.
	 * @return array<string, mixed>
	 */
	protected function build_tracked_tracking_payload( $order, $winner, $resolution ) {
		$affiliate            = isset( $winner['affiliate'] ) && is_array( $winner['affiliate'] ) ? $winner['affiliate'] : array();
		$mapping              = isset( $winner['mapping'] ) && is_array( $winner['mapping'] ) ? $winner['mapping'] : array();
		$coupon               = isset( $winner['coupon'] ) && is_array( $winner['coupon'] ) ? $winner['coupon'] : array();
		$primary_coupon       = $this->get_primary_coupon_meta_item(
			isset( $resolution['applied_coupons'] ) && is_array( $resolution['applied_coupons'] )
			? $resolution['applied_coupons']
			: array()
		);
		$matched_coupon_count = isset( $resolution['matched_coupon_count'] ) ? absint( $resolution['matched_coupon_count'] ) : 0;
		$matched_affiliates   = isset( $resolution['matched_affiliate_count'] ) ? absint( $resolution['matched_affiliate_count'] ) : 0;
		$attribution_mode     = isset( $resolution['attribution_mode'] ) ? sanitize_key( $resolution['attribution_mode'] ) : '';
		$multi_coupon_mode    = 'same_affiliate_multi_coupon' === $attribution_mode ? 'same_affiliate' : $attribution_mode;
		$winner_coupon_id     = isset( $winner['coupon_id'] ) ? absint( $winner['coupon_id'] ) : 0;
		$winner_coupon_code   = isset( $winner['coupon_code_snapshot'] ) ? (string) $winner['coupon_code_snapshot'] : '';

		if ( $winner_coupon_id < 1 && ! empty( $primary_coupon['coupon_id'] ) ) {
			$winner_coupon_id = absint( $primary_coupon['coupon_id'] );
		}

		if ( '' === $winner_coupon_code && ! empty( $primary_coupon['coupon_code'] ) ) {
			$winner_coupon_code = (string) $primary_coupon['coupon_code'];
		}

		$meta = $this->build_tracking_shared_meta( $resolution, $attribution_mode );

		$meta['multi_coupon_mode']              = $multi_coupon_mode;
		$meta['winning_coupon']                 = '' !== $winner_coupon_code
		? $winner_coupon_code
		: ( isset( $meta['winning_coupon'] ) ? $meta['winning_coupon'] : '' );
		$meta['winning_coupon_id']              = $winner_coupon_id;
		$meta['winning_coupon_code']            = $winner_coupon_code;
		$meta['resolution_attempts']            = isset( $resolution['attempts'] ) && is_array( $resolution['attempts'] ) ? array_values( $resolution['attempts'] ) : array();
		$meta['multiple_valid_coupons']         = isset( $resolution['multiple_valid_coupons'] ) && is_array( $resolution['multiple_valid_coupons'] ) ? array_values( $resolution['multiple_valid_coupons'] ) : array();
		$meta['coupon_mapping_status_snapshot'] = isset( $mapping['mapping_status'] ) ? $mapping['mapping_status'] : '';
		$meta['coupon_status_snapshot']         = isset( $coupon['status'] ) ? $coupon['status'] : '';
		$meta                                   = array_merge( $meta, $this->build_tracking_affiliate_snapshot_meta( $affiliate ) );
		$meta                                   = $this->trim_tracked_tracking_meta( $meta );

		return array(
			'affiliate_id'            => isset( $winner['affiliate_id'] ) ? absint( $winner['affiliate_id'] ) : 0,
			'source_type'             => 'coupon',
			'source_value'            => $winner_coupon_code,
			'coupon_id'               => $winner_coupon_id,
			'coupon_code_snapshot'    => $winner_coupon_code,
			'order_id'                => $order->get_id(),
			'customer_id'             => $this->normalize_nullable_id( $order->get_customer_id() ),
			'customer_email'          => $order->get_billing_email(),
			'status'                  => 'tracked',
			'reason_code'             => '',
			'matched_coupon_count'    => $matched_coupon_count,
			'matched_affiliate_count' => $matched_affiliates,
			'attribution_mode'        => $attribution_mode,
			'is_multi_coupon'         => ! empty( $resolution['is_multi_coupon'] ) ? 1 : 0,
			'is_multi_affiliate'      => ! empty( $resolution['is_multi_affiliate'] ) ? 1 : 0,
			'winner_count'            => isset( $resolution['winner_count'] ) ? absint( $resolution['winner_count'] ) : 0,
			'attribution_group_key'   => isset( $resolution['attribution_group_key'] ) ? $resolution['attribution_group_key'] : '',
			'notes'                   => '',
			'meta_json'               => NXTAF_Json_Helper::encode( $meta ),
			'campaign_id'             => null,
			'referral_code_snapshot'  => isset( $affiliate['referral_code'] ) ? $affiliate['referral_code'] : '',
		);
	}

	/**
	 * Store one tracking row per coupon attempt for an order.
	 *
	 * @param  WC_Order $order      WooCommerce order.
	 * @param  array    $resolution Resolution payload.
	 * @return array<string, mixed>
	 */
	protected function store_order_coupon_resolutions( $order, $resolution ) {
		$order_id     = $order instanceof WC_Order ? absint( $order->get_id() ) : 0;
		$row_items    = isset( $resolution['row_outcomes'] ) && is_array( $resolution['row_outcomes'] ) ? $resolution['row_outcomes'] : array();
		$lock_name    = $this->tracking_dao->acquire_order_tracking_lock( $order_id, 'coupon' );
		$processed    = 0;
		$tracked      = 0;
		$rejected     = 0;
		$tracking_ids = array();
		$has_tracked  = false;

		if ( $order_id < 1 || empty( $row_items ) ) {
			return NXTAF_Response::success( __( 'No coupon tracking rows were generated for this order.', 'nxt-affiliate' ) );
		}

		if ( '' === $lock_name ) {
			return NXTAF_Response::success( __( 'Coupon attribution is already being processed for this order.', 'nxt-affiliate' ) );
		}

		try {
			foreach ( $row_items as $row_item ) {
				$coupon_code = $this->get_tracking_row_coupon_code( $row_item );

				if ( '' === $coupon_code ) {
					continue;
				}

				if ( $this->tracking_dao->tracking_exists_for_order_coupon_code( $order_id, $coupon_code, 'coupon' ) ) {
					continue;
				}

				$result = array();

				if ( 'tracked' === ( isset( $row_item['status'] ) ? $row_item['status'] : '' ) ) {
					$result = $this->create_coupon_tracking(
						$this->build_tracked_tracking_payload(
							$order,
							isset( $row_item['context'] ) && is_array( $row_item['context'] ) ? $row_item['context'] : array(),
							$resolution
						)
					);
				} else {
					$result = $this->reject_tracking_attempt(
						$this->build_rejected_tracking_payload(
							$order,
							isset( $row_item['context'] ) && is_array( $row_item['context'] ) ? $row_item['context'] : array(),
							isset( $row_item['reason_code'] ) ? $row_item['reason_code'] : 'coupon_not_mapped',
							isset( $row_item['notes'] ) ? $row_item['notes'] : __( 'Coupon attribution was rejected for this coupon.', 'nxt-affiliate' ),
							$resolution
						)
					);
				}

				if ( ! NXTAF_Response::is_success( $result ) ) {
					return $result;
				}

				++$processed;

				if ( 'tracked' === ( isset( $row_item['status'] ) ? $row_item['status'] : '' ) ) {
					++$tracked;
					$has_tracked = true;
				} else {
					++$rejected;
				}

				if ( ! empty( $result['data']['tracking_id'] ) ) {
					$tracking_ids[] = absint( $result['data']['tracking_id'] );
				}
			}

			if ( ! $has_tracked && ! empty( $resolution['winner'] ) ) {
				$winner_coupon_code = $this->get_tracking_row_coupon_code(
					array(
						'coupon_code' => isset( $resolution['winning_coupon'] ) ? $resolution['winning_coupon'] : '',
						'context'     => isset( $resolution['winner'] ) && is_array( $resolution['winner'] ) ? $resolution['winner'] : array(),
					)
				);

				if ( '' !== $winner_coupon_code && ! $this->tracking_dao->tracking_exists_for_order_coupon_code( $order_id, $winner_coupon_code, 'coupon' ) ) {
					$result = $this->create_coupon_tracking(
						$this->build_tracked_tracking_payload(
							$order,
							isset( $resolution['winner'] ) && is_array( $resolution['winner'] ) ? $resolution['winner'] : array(),
							$resolution
						)
					);

					if ( ! NXTAF_Response::is_success( $result ) ) {
								return $result;
					}

						++$processed;
						++$tracked;

					if ( ! empty( $result['data']['tracking_id'] ) ) {
						$tracking_ids[] = absint( $result['data']['tracking_id'] );
					}
				}
			}
		} finally {
			$this->tracking_dao->release_tracking_lock( $lock_name );
		}

		return NXTAF_Response::success(
			__( 'Coupon tracking rows processed successfully.', 'nxt-affiliate' ),
			array(
				'processed'    => $processed,
				'tracked'      => $tracked,
				'rejected'     => $rejected,
				'tracking_ids' => $tracking_ids,
			)
		);
	}

	/**
	 * Get the coupon code for one row-level tracking outcome.
	 *
	 * @param  array $row_item Tracking row outcome.
	 * @return string
	 */
	protected function get_tracking_row_coupon_code( $row_item ) {
		$row_item    = is_array( $row_item ) ? $row_item : array();
		$coupon_code = isset( $row_item['coupon_code'] ) ? (string) $row_item['coupon_code'] : '';
		$context     = isset( $row_item['context'] ) && is_array( $row_item['context'] ) ? $row_item['context'] : array();

		if ( '' === $coupon_code && ! empty( $context['coupon_code_snapshot'] ) ) {
			$coupon_code = (string) $context['coupon_code_snapshot'];
		}

		if ( '' === $coupon_code && ! empty( $context['coupon_code'] ) ) {
			$coupon_code = (string) $context['coupon_code'];
		}

		return $this->normalize_coupon_code( $coupon_code );
	}

	/**
	 * Build a rejected payload for insert.
	 *
	 * @param  WC_Order|false $order       WooCommerce order or false.
	 * @param  array          $winner      Related winner/candidate context.
	 * @param  string         $reason_code Reason code.
	 * @param  string         $notes       Notes text.
	 * @param  array          $resolution  Resolution context.
	 * @return array<string, mixed>
	 */
	protected function build_rejected_tracking_payload( $order, $winner, $reason_code, $notes, $resolution ) {
		$context              = ! empty( $winner ) && is_array( $winner )
		? $winner
		: ( isset( $resolution['best_rejected_context'] ) && is_array( $resolution['best_rejected_context'] ) ? $resolution['best_rejected_context'] : array() );
		$affiliate            = isset( $context['affiliate'] ) && is_array( $context['affiliate'] ) ? $context['affiliate'] : array();
		$mapping              = isset( $context['mapping'] ) && is_array( $context['mapping'] ) ? $context['mapping'] : array();
		$coupon               = isset( $context['coupon'] ) && is_array( $context['coupon'] ) ? $context['coupon'] : array();
		$attempts             = isset( $resolution['attempts'] ) && is_array( $resolution['attempts'] ) ? $resolution['attempts'] : array();
		$matched_coupons      = isset( $resolution['applied_coupons'] ) && is_array( $resolution['applied_coupons'] ) ? $resolution['applied_coupons'] : array();
		$primary_coupon       = $this->get_primary_coupon_meta_item( $matched_coupons );
		$coupon_id            = isset( $context['coupon_id'] ) ? absint( $context['coupon_id'] ) : 0;
		$affiliate_id         = isset( $context['affiliate_id'] ) ? absint( $context['affiliate_id'] ) : 0;
		$coupon_code_snapshot = isset( $context['coupon_code_snapshot'] ) ? (string) $context['coupon_code_snapshot'] : '';
		$attribution_mode     = isset( $context['attribution_mode'] ) ? sanitize_key( (string) $context['attribution_mode'] ) : '';

		if ( '' === $attribution_mode ) {
			$attribution_mode = isset( $resolution['attribution_mode'] ) ? sanitize_key( $resolution['attribution_mode'] ) : '';
		}

		if ( $coupon_id < 1 && ! empty( $primary_coupon['coupon_id'] ) ) {
			$coupon_id = absint( $primary_coupon['coupon_id'] );
		}

		if ( '' === $coupon_code_snapshot && ! empty( $primary_coupon['coupon_code'] ) ) {
			$coupon_code_snapshot = (string) $primary_coupon['coupon_code'];
		}

		$meta = $this->build_tracking_shared_meta( $resolution, $attribution_mode );

		$meta['multi_coupon_mode']              = 'ambiguous_multi_coupon' === $attribution_mode ? 'same_affiliate' : $attribution_mode;
		$meta['coupon_mapping_status_snapshot'] = isset( $mapping['mapping_status'] ) ? $mapping['mapping_status'] : '';
		$meta['coupon_status_snapshot']         = isset( $coupon['status'] ) ? $coupon['status'] : '';
		$meta['resolution_attempts']            = array(
			$this->build_tracking_row_attempt_meta( $context, $reason_code ),
		);
		$meta                                   = array_merge( $meta, $this->build_tracking_affiliate_snapshot_meta( $affiliate ) );

		$first_applied_coupon_code = $this->get_first_applied_coupon_code( $resolution );

		return array(
			'affiliate_id'            => $affiliate_id,
			'source_type'             => 'coupon',
			'source_value'            => '' !== $coupon_code_snapshot
			? $coupon_code_snapshot
			: $first_applied_coupon_code,
			'coupon_id'               => $coupon_id,
			'coupon_code_snapshot'    => $coupon_code_snapshot,
			'order_id'                => $order instanceof WC_Order ? $order->get_id() : 0,
			'customer_id'             => $order instanceof WC_Order ? $this->normalize_nullable_id( $order->get_customer_id() ) : null,
			'customer_email'          => $order instanceof WC_Order ? $order->get_billing_email() : '',
			'status'                  => 'rejected',
			'reason_code'             => sanitize_key( $reason_code ),
			'matched_coupon_count'    => isset( $resolution['matched_coupon_count'] ) ? absint( $resolution['matched_coupon_count'] ) : 0,
			'matched_affiliate_count' => isset( $resolution['matched_affiliate_count'] ) ? absint( $resolution['matched_affiliate_count'] ) : 0,
			'attribution_mode'        => $attribution_mode,
			'is_multi_coupon'         => ! empty( $resolution['is_multi_coupon'] ) ? 1 : 0,
			'is_multi_affiliate'      => ! empty( $resolution['is_multi_affiliate'] ) ? 1 : 0,
			'winner_count'            => isset( $resolution['winner_count'] ) ? absint( $resolution['winner_count'] ) : 0,
			'attribution_group_key'   => isset( $resolution['attribution_group_key'] ) ? $resolution['attribution_group_key'] : '',
			'notes'                   => $notes,
			'meta_json'               => NXTAF_Json_Helper::encode( $meta ),
			'campaign_id'             => null,
			'referral_code_snapshot'  => isset( $affiliate['referral_code'] ) ? $affiliate['referral_code'] : '',
		);
	}

	/**
	 * Build the compact shared tracking meta stored across coupon-attribution rows.
	 *
	 * @param  array  $resolution       Resolution payload.
	 * @param  string $attribution_mode Optional attribution mode override.
	 * @return array<string, mixed>
	 */
	protected function build_tracking_shared_meta( $resolution, $attribution_mode = '' ) {
		$matched_coupons      = isset( $resolution['applied_coupons'] ) && is_array( $resolution['applied_coupons'] ) ? array_values( $resolution['applied_coupons'] ) : array();
		$winner_context       = isset( $resolution['winner'] ) && is_array( $resolution['winner'] ) ? $resolution['winner'] : array();
		$primary_coupon       = $this->get_primary_coupon_meta_item( $matched_coupons );
		$attribution_mode     = '' !== $attribution_mode ? sanitize_key( $attribution_mode ) : sanitize_key( isset( $resolution['attribution_mode'] ) ? (string) $resolution['attribution_mode'] : '' );
		$multi_coupon_mode    = 'same_affiliate_multi_coupon' === $attribution_mode ? 'same_affiliate' : $attribution_mode;
		$winning_coupon_id    = isset( $winner_context['coupon_id'] ) ? absint( $winner_context['coupon_id'] ) : 0;
		$winning_coupon_code  = isset( $winner_context['coupon_code_snapshot'] ) ? (string) $winner_context['coupon_code_snapshot'] : '';
		$winning_coupon_label = isset( $resolution['winning_coupon'] ) ? (string) $resolution['winning_coupon'] : '';

		if ( $winning_coupon_id < 1 && ! empty( $primary_coupon['coupon_id'] ) ) {
			$winning_coupon_id = absint( $primary_coupon['coupon_id'] );
		}

		if ( '' === $winning_coupon_code && ! empty( $primary_coupon['coupon_code'] ) ) {
			$winning_coupon_code = (string) $primary_coupon['coupon_code'];
		}

		if ( '' === $winning_coupon_label ) {
			$winning_coupon_label = $winning_coupon_code;
		}

		return array(
			'order_applied_coupons'   => isset( $resolution['order_applied_coupons'] ) ? array_values( (array) $resolution['order_applied_coupons'] ) : array(),
			'applied_coupons'         => $matched_coupons,
			'matched_coupon_count'    => isset( $resolution['matched_coupon_count'] ) ? absint( $resolution['matched_coupon_count'] ) : 0,
			'matched_affiliate_count' => isset( $resolution['matched_affiliate_count'] ) ? absint( $resolution['matched_affiliate_count'] ) : 0,
			'attribution_mode'        => $attribution_mode,
			'multi_coupon_mode'       => $multi_coupon_mode,
			'winning_coupon'          => $winning_coupon_label,
			'winning_coupon_id'       => $winning_coupon_id,
			'winning_coupon_code'     => $winning_coupon_code,
			'winning_coupon_strategy' => isset( $resolution['winning_strategy'] ) ? $resolution['winning_strategy'] : NXTAF_Config::get_tracking_winning_coupon_strategy(),
			'attribution_group_key'   => isset( $resolution['attribution_group_key'] ) ? $resolution['attribution_group_key'] : '',
			'winner_count'            => isset( $resolution['winner_count'] ) ? absint( $resolution['winner_count'] ) : 0,
		);
	}

	/**
	 * Build a compact affiliate snapshot array for tracking metadata.
	 *
	 * @param  array $affiliate Affiliate context.
	 * @return array<string, string>
	 */
	protected function build_tracking_affiliate_snapshot_meta( $affiliate ) {
		$affiliate = is_array( $affiliate ) ? $affiliate : array();
		$meta      = array();

		if ( ! empty( $affiliate['affiliate_number'] ) ) {
			$meta['affiliate_number_snapshot'] = (string) $affiliate['affiliate_number'];
		}

		if ( ! empty( $affiliate['full_name'] ) ) {
			$meta['affiliate_name_snapshot'] = (string) $affiliate['full_name'];
		}

		if ( ! empty( $affiliate['email'] ) ) {
			$meta['affiliate_email_snapshot'] = (string) $affiliate['email'];
		}

		return $meta;
	}

	/**
	 * Remove tracked-row meta values that already exist as first-class tracking fields.
	 *
	 * @param  array $meta Tracking meta.
	 * @return array<string, mixed>
	 */
	protected function trim_tracked_tracking_meta( $meta ) {
		$meta = is_array( $meta ) ? $meta : array();

		unset(
			$meta['matched_coupon_count'],
			$meta['matched_affiliate_count'],
			$meta['attribution_mode'],
			$meta['multi_coupon_mode'],
			$meta['winning_coupon'],
			$meta['winning_coupon_id'],
			$meta['winning_coupon_code'],
			$meta['attribution_group_key'],
			$meta['winner_count'],
			$meta['referral_code_snapshot']
		);

		return $meta;
	}

	/**
	 * Build a compact coupon-attempt meta row for rejected tracking details.
	 *
	 * @param  array  $context     Coupon context.
	 * @param  string $reason_code Final row reason code.
	 * @return array<string, mixed>
	 */
	protected function build_tracking_row_attempt_meta( $context, $reason_code ) {
		$context     = is_array( $context ) ? $context : array();
		$coupon_code = isset( $context['coupon_code_snapshot'] ) ? (string) $context['coupon_code_snapshot'] : '';

		if ( '' === $coupon_code && ! empty( $context['coupon_code'] ) ) {
			$coupon_code = (string) $context['coupon_code'];
		}

		return array(
			'coupon_code'             => $coupon_code,
			'coupon_id'               => isset( $context['coupon_id'] ) ? absint( $context['coupon_id'] ) : 0,
			'affiliate_id'            => isset( $context['affiliate_id'] ) ? absint( $context['affiliate_id'] ) : 0,
			'allowed'                 => false,
			'found'                   => ! empty( $context['coupon_id'] ) || '' !== $coupon_code,
			'reason'                  => sanitize_key( $reason_code ),
			'mapping_status_snapshot' => isset( $context['mapping_status_snapshot'] ) ? (string) $context['mapping_status_snapshot'] : '',
			'coupon_status_snapshot'  => isset( $context['coupon_status_snapshot'] ) ? (string) $context['coupon_status_snapshot'] : '',
		);
	}

	/**
	 * Store a rejected record when that setting is enabled, otherwise return a clean success response.
	 *
	 * @param  array $payload Rejected payload.
	 * @return array<string, mixed>
	 */
	protected function maybe_log_rejected_tracking( $payload ) {
		if ( ! NXTAF_Config::should_store_rejected_tracking_records() ) {
			return NXTAF_Response::success(
				__( 'Rejected tracking record was skipped because rejected tracking storage is disabled.', 'nxt-affiliate' ),
				array(
					'payload' => $payload,
				)
			);
		}

		return $this->reject_tracking_attempt( $payload );
	}

	/**
	 * Get coupon codes from an order in a deterministic order.
	 *
	 * @param  WC_Order $order WooCommerce order.
	 * @return string[]
	 */
	protected function get_order_coupon_codes( $order ) {
		$coupon_codes = is_callable( array( $order, 'get_coupon_codes' ) ) ? (array) $order->get_coupon_codes() : array();
		$normalized   = array();

		foreach ( $coupon_codes as $coupon_code ) {
			$coupon_code = $this->normalize_coupon_code( $coupon_code );

			if ( '' !== $coupon_code ) {
				$normalized[] = $coupon_code;
			}
		}

		return array_values( array_unique( $normalized ) );
	}

	/**
	 * Normalize a coupon code string.
	 *
	 * @param  mixed $coupon_code Raw coupon code.
	 * @return string
	 */
	protected function normalize_coupon_code( $coupon_code ) {
		$coupon_code = NXTAF_Sanitizer::clean_text( $coupon_code );

		if ( '' === $coupon_code ) {
			return '';
		}

		if ( function_exists( 'wc_format_coupon_code' ) ) {
			return (string) wc_format_coupon_code( $coupon_code );
		}

		return NXTAF_Config::format_coupon_code_for_display( $coupon_code );
	}

	/**
	 * Normalize an optional numeric ID to a nullable database value.
	 *
	 * @param  mixed $value Raw ID value.
	 * @return int|null
	 */
	protected function normalize_nullable_id( $value ) {
		$value = absint( $value );

		return $value > 0 ? $value : null;
	}

	/**
	 * Build one candidate-style context from a coupon resolution attempt.
	 *
	 * @param  string $coupon_code Applied order coupon code.
	 * @param  array  $affiliate   Affiliate context.
	 * @param  array  $mapping     Mapping context.
	 * @param  array  $coupon      Coupon context.
	 * @return array<string, mixed>
	 */
	protected function build_resolution_candidate_context( $coupon_code, $affiliate, $mapping, $coupon ) {
		$mapping_affiliate_id = isset( $mapping['affiliate_id'] ) ? absint( $mapping['affiliate_id'] ) : 0;
		$affiliate            = is_array( $affiliate ) ? $affiliate : array();

		if ( empty( $affiliate ) && $mapping_affiliate_id > 0 ) {
			$affiliate = $this->get_affiliate_summary( $mapping_affiliate_id );
			$affiliate = is_array( $affiliate ) ? $affiliate : array();
		}

		$affiliate_id = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : $mapping_affiliate_id;

		return array(
			'coupon_code'             => $coupon_code,
			'coupon_id'               => isset( $coupon['coupon_id'] ) ? absint( $coupon['coupon_id'] ) : 0,
			'coupon_code_snapshot'    => isset( $coupon['coupon_code'] ) && '' !== $coupon['coupon_code'] ? $coupon['coupon_code'] : $coupon_code,
			'affiliate_id'            => $affiliate_id,
			'affiliate'               => $affiliate,
			'mapping'                 => is_array( $mapping ) ? $mapping : array(),
			'coupon'                  => is_array( $coupon ) ? $coupon : array(),
			'mapping_status_snapshot' => isset( $mapping['mapping_status'] ) ? $mapping['mapping_status'] : '',
			'coupon_status_snapshot'  => isset( $coupon['status'] ) ? $coupon['status'] : '',
		);
	}

	/**
	 * Score how much useful context a failed coupon resolution contains.
	 *
	 * @param  array $context Resolution context.
	 * @return int
	 */
	protected function score_resolution_context( $context ) {
		$score = 0;

		if ( ! empty( $context['coupon_id'] ) ) {
			++$score;
		}

		if ( ! empty( $context['mapping'] ) ) {
			$score += 2;
		}

		if ( ! empty( $context['affiliate'] ) ) {
			$score += 4;
		}

		if ( ! empty( $context['coupon_code_snapshot'] ) ) {
			++$score;
		}

		return $score;
	}

	/**
	 * Build compact matched-coupon metadata items from candidate contexts.
	 *
	 * @param  array $candidates Candidate contexts.
	 * @return array<int, array<string, mixed>>
	 */
	protected function build_matched_coupon_meta_items( $candidates ) {
		$items = array();

		foreach ( (array) $candidates as $candidate ) {
			$coupon_code = isset( $candidate['coupon_code_snapshot'] ) ? (string) $candidate['coupon_code_snapshot'] : '';

			if ( '' === $coupon_code ) {
				$coupon_code = isset( $candidate['coupon_code'] ) ? (string) $candidate['coupon_code'] : '';
			}

			$items[] = array(
				'coupon_id'    => isset( $candidate['coupon_id'] ) ? absint( $candidate['coupon_id'] ) : 0,
				'coupon_code'  => $coupon_code,
				'affiliate_id' => isset( $candidate['affiliate_id'] ) ? absint( $candidate['affiliate_id'] ) : 0,
			);
		}

		return $items;
	}

	/**
	 * Build one tracking outcome row per coupon attempt.
	 *
	 * @param  array $coupon_results          Coupon resolution rows.
	 * @param  array $winner                  Winning candidate.
	 * @param  int   $matched_coupon_count    Matched coupon count.
	 * @param  int   $matched_affiliate_count Matched affiliate count.
	 * @param  bool  $is_multi_coupon         Whether multiple matched coupons exist.
	 * @param  bool  $is_multi_affiliate      Whether multiple matched affiliates exist.
	 * @return array<int, array<string, mixed>>
	 */
	protected function build_order_coupon_row_outcomes( $coupon_results, $winner, $matched_coupon_count, $matched_affiliate_count, $is_multi_coupon, $is_multi_affiliate ) {
		$outcomes           = array();
		$winner_coupon_id   = isset( $winner['coupon_id'] ) ? absint( $winner['coupon_id'] ) : 0;
		$winner_coupon_code = isset( $winner['coupon_code_snapshot'] ) ? (string) $winner['coupon_code_snapshot'] : '';
		$winner_affiliate   = isset( $winner['affiliate_id'] ) ? absint( $winner['affiliate_id'] ) : 0;
		$winner_index       = $this->resolve_tracking_winner_index( $coupon_results, $winner_coupon_id, $winner_coupon_code, $winner_affiliate );

		foreach ( array_values( (array) $coupon_results ) as $index => $coupon_result ) {
			$coupon_code = isset( $coupon_result['coupon_code'] ) ? (string) $coupon_result['coupon_code'] : '';
			$resolution  = isset( $coupon_result['resolution'] ) && is_array( $coupon_result['resolution'] ) ? $coupon_result['resolution'] : array();
			$context     = isset( $coupon_result['context'] ) && is_array( $coupon_result['context'] ) ? $coupon_result['context'] : array();
			$allowed     = ! empty( $resolution['allowed'] );
			$is_winner   = $allowed && $index === $winner_index;

			if ( $is_winner ) {
				if ( $matched_affiliate_count > 1 ) {
					$context['attribution_mode'] = 'multi_affiliate_single_winner';
				} elseif ( $matched_coupon_count > 1 ) {
					$context['attribution_mode'] = 'same_affiliate_multi_coupon';
				} else {
					$context['attribution_mode'] = 'single_winner';
				}
				$outcomes[] = array(
					'status'      => 'tracked',
					'coupon_code' => $coupon_code,
					'context'     => $context,
				);
				continue;
			}

			if ( $allowed ) {
				$is_same_affiliate           = $winner_affiliate > 0 && isset( $context['affiliate_id'] ) && absint( $context['affiliate_id'] ) === $winner_affiliate;
				$context['attribution_mode'] = $is_same_affiliate ? 'same_affiliate_multi_coupon' : 'multi_affiliate_single_winner';
				$outcomes[]                  = array(
					'status'      => 'rejected',
					'coupon_code' => $coupon_code,
					'context'     => $context,
					'reason_code' => $is_same_affiliate ? 'ambiguous_multi_coupon' : 'another_affiliate_coupon_won',
					'notes'       => $is_same_affiliate
					? __( 'This coupon was not selected as the winning attribution because another matched coupon already won for this order.', 'nxt-affiliate' )
					: __( 'This coupon was not selected as the winning attribution because a different affiliate-mapped coupon already won for this order.', 'nxt-affiliate' ),
				);
				continue;
			}

			$context['attribution_mode'] = $matched_coupon_count > 0
			? ( $is_multi_affiliate ? 'multi_affiliate_single_winner' : ( $is_multi_coupon ? 'same_affiliate_multi_coupon' : 'no_affiliate_coupon' ) )
			: 'no_affiliate_coupon';

			$outcomes[] = array(
				'status'      => 'rejected',
				'coupon_code' => $coupon_code,
				'context'     => $context,
				'reason_code' => isset( $resolution['reason'] ) && '' !== $resolution['reason'] ? $resolution['reason'] : 'coupon_not_mapped',
				'notes'       => __( 'Coupon attribution was rejected for this coupon.', 'nxt-affiliate' ),
			);
		}

		return $outcomes;
	}

	/**
	 * Resolve the winning coupon result index for per-coupon row creation.
	 *
	 * @param  array  $coupon_results     Coupon resolution rows.
	 * @param  int    $winner_coupon_id   Winning coupon ID.
	 * @param  string $winner_coupon_code Winning coupon code.
	 * @param  int    $winner_affiliate   Winning affiliate ID.
	 * @return int
	 */
	protected function resolve_tracking_winner_index( $coupon_results, $winner_coupon_id, $winner_coupon_code, $winner_affiliate ) {
		$allowed_indexes = array();

		foreach ( array_values( (array) $coupon_results ) as $index => $coupon_result ) {
			$resolution = isset( $coupon_result['resolution'] ) && is_array( $coupon_result['resolution'] ) ? $coupon_result['resolution'] : array();
			$context    = isset( $coupon_result['context'] ) && is_array( $coupon_result['context'] ) ? $coupon_result['context'] : array();

			if ( empty( $resolution['allowed'] ) ) {
				continue;
			}

			$allowed_indexes[] = $index;

			if ( $winner_coupon_id > 0 && isset( $context['coupon_id'] ) && absint( $context['coupon_id'] ) === $winner_coupon_id ) {
				return $index;
			}

			if ( '' !== $winner_coupon_code && isset( $context['coupon_code_snapshot'] ) && (string) $context['coupon_code_snapshot'] === $winner_coupon_code ) {
				return $index;
			}
		}

		if ( empty( $allowed_indexes ) ) {
			return -1;
		}

		if ( $winner_affiliate > 0 ) {
			foreach ( $allowed_indexes as $index ) {
				$coupon_result = isset( $coupon_results[ $index ] ) && is_array( $coupon_results[ $index ] ) ? $coupon_results[ $index ] : array();
				$context       = isset( $coupon_result['context'] ) && is_array( $coupon_result['context'] ) ? $coupon_result['context'] : array();

				if ( isset( $context['affiliate_id'] ) && absint( $context['affiliate_id'] ) === $winner_affiliate ) {
					return $index;
				}
			}
		}

		return (int) $allowed_indexes[0];
	}

	/**
	 * Build a deterministic future-proof attribution group key.
	 *
	 * @param  int    $order_id    Order ID.
	 * @param  string $source_type Source type.
	 * @return string
	 */
	protected function build_attribution_group_key( $order_id, $source_type ) {
		$order_id    = absint( $order_id );
		$source_type = sanitize_key( $source_type );

		if ( $order_id < 1 || '' === $source_type ) {
			return '';
		}

		return sprintf( '%1$s-order-%2$d', $source_type, $order_id );
	}

	/**
	 * Get the first structured matched-coupon meta item.
	 *
	 * @param  array $matched_coupons Matched coupon meta items.
	 * @return array<string, mixed>
	 */
	protected function get_primary_coupon_meta_item( $matched_coupons ) {
		foreach ( (array) $matched_coupons as $coupon_item ) {
			if ( ! is_array( $coupon_item ) ) {
				continue;
			}

			$coupon_code = isset( $coupon_item['coupon_code'] ) ? (string) $coupon_item['coupon_code'] : '';
			$coupon_id   = isset( $coupon_item['coupon_id'] ) ? absint( $coupon_item['coupon_id'] ) : 0;

			if ( '' !== $coupon_code || $coupon_id > 0 ) {
				return $coupon_item;
			}
		}

		return array();
	}

	/**
	 * Get the first applied coupon code from a resolution payload.
	 *
	 * @param  array $resolution Resolution payload.
	 * @return string
	 */
	protected function get_first_applied_coupon_code( $resolution ) {
		$order_applied_coupons = isset( $resolution['order_applied_coupons'] ) && is_array( $resolution['order_applied_coupons'] )
		? $resolution['order_applied_coupons']
		: array();

		foreach ( $order_applied_coupons as $coupon_code ) {
			$coupon_code = (string) $coupon_code;

			if ( '' !== $coupon_code ) {
				return $coupon_code;
			}
		}

		$matched_coupon = $this->get_primary_coupon_meta_item(
			isset( $resolution['applied_coupons'] ) && is_array( $resolution['applied_coupons'] )
			? $resolution['applied_coupons']
			: array()
		);

		return isset( $matched_coupon['coupon_code'] ) ? (string) $matched_coupon['coupon_code'] : '';
	}

	/**
	 * Normalize attribution summary fields for legacy rows that predate the new columns.
	 *
	 * @param  array $tracking Tracking row.
	 * @param  array $meta     Tracking metadata.
	 * @return array<string, mixed>
	 */
	protected function normalize_tracking_attribution_fields( $tracking, $meta = array() ) {
		$meta                    = is_array( $meta ) ? $meta : array();
		$matched_coupon_count    = isset( $tracking['matched_coupon_count'] ) ? absint( $tracking['matched_coupon_count'] ) : 0;
		$matched_affiliate_count = isset( $tracking['matched_affiliate_count'] ) ? absint( $tracking['matched_affiliate_count'] ) : 0;
		$winner_count            = isset( $tracking['winner_count'] ) ? absint( $tracking['winner_count'] ) : 0;
		$attribution_mode        = isset( $tracking['attribution_mode'] ) ? sanitize_key( (string) $tracking['attribution_mode'] ) : '';
		$is_tracked_coupon       = 'tracked' === ( isset( $tracking['status'] ) ? (string) $tracking['status'] : '' )
		&& 'coupon' === ( isset( $tracking['source_type'] ) ? (string) $tracking['source_type'] : '' )
		&& ! empty( $tracking['coupon_id'] )
		&& ! empty( $tracking['affiliate_id'] );
		$meta_matched_count      = $this->get_tracking_meta_matched_coupon_count( $meta );
		$meta_affiliate_count    = $this->get_tracking_meta_matched_affiliate_count( $meta );
		$meta_winner_count       = isset( $meta['winner_count'] ) ? absint( $meta['winner_count'] ) : 0;
		$meta_attribution_mode   = isset( $meta['attribution_mode'] ) ? sanitize_key( (string) $meta['attribution_mode'] ) : '';

		if ( $matched_coupon_count < 1 && $meta_matched_count > 0 ) {
			$matched_coupon_count = $meta_matched_count;
		}

		if ( $matched_affiliate_count < 1 && $meta_affiliate_count > 0 ) {
			$matched_affiliate_count = $meta_affiliate_count;
		}

		if ( $winner_count < 1 && $meta_winner_count > 0 ) {
			$winner_count = $meta_winner_count;
		}

		if ( '' === $attribution_mode && '' !== $meta_attribution_mode ) {
			$attribution_mode = $meta_attribution_mode;
		}

		if ( $is_tracked_coupon && $matched_coupon_count < 1 && '' === $attribution_mode ) {
			$matched_coupon_count    = 1;
			$matched_affiliate_count = 1;
			$winner_count            = 1;
			$attribution_mode        = 'single_winner';
		}

		$tracking['matched_coupon_count']    = $matched_coupon_count;
		$tracking['matched_affiliate_count'] = $matched_affiliate_count;
		$tracking['winner_count']            = $winner_count;
		$tracking['attribution_mode']        = $attribution_mode;
		$tracking['is_multi_coupon']         = $matched_coupon_count > 1 ? 1 : ( isset( $tracking['is_multi_coupon'] ) ? absint( $tracking['is_multi_coupon'] ) : 0 );
		$tracking['is_multi_affiliate']      = $matched_affiliate_count > 1 ? 1 : ( isset( $tracking['is_multi_affiliate'] ) ? absint( $tracking['is_multi_affiliate'] ) : 0 );

		return $tracking;
	}

	/**
	 * Apply winning-coupon fallbacks from stored tracking metadata.
	 *
	 * @param  array $tracking Tracking row.
	 * @param  array $meta     Tracking metadata.
	 * @return array<string, mixed>
	 */
	protected function apply_tracking_coupon_fallbacks( $tracking, $meta = array() ) {
		$meta              = is_array( $meta ) ? $meta : array();
		$winning_coupon    = isset( $meta['winning_coupon_code'] ) ? (string) $meta['winning_coupon_code'] : '';
		$winning_coupon_id = isset( $meta['winning_coupon_id'] ) ? absint( $meta['winning_coupon_id'] ) : 0;

		if ( '' === $winning_coupon ) {
			$winning_coupon = isset( $meta['winning_coupon'] ) ? (string) $meta['winning_coupon'] : '';
		}

		if ( '' === $winning_coupon ) {
			$primary_coupon = $this->get_primary_coupon_meta_item(
				isset( $meta['applied_coupons'] ) && is_array( $meta['applied_coupons'] )
				? $meta['applied_coupons']
				: array()
			);

			if ( '' === $winning_coupon && ! empty( $primary_coupon['coupon_code'] ) ) {
				$winning_coupon = (string) $primary_coupon['coupon_code'];
			}

			if ( $winning_coupon_id < 1 && ! empty( $primary_coupon['coupon_id'] ) ) {
				$winning_coupon_id = absint( $primary_coupon['coupon_id'] );
			}
		}

		if ( empty( $tracking['coupon_code_snapshot'] ) && '' !== $winning_coupon ) {
			$tracking['coupon_code_snapshot'] = $winning_coupon;
		}

		if ( empty( $tracking['source_value'] ) && '' !== $winning_coupon ) {
			$tracking['source_value'] = $winning_coupon;
		}

		if ( empty( $tracking['coupon_id'] ) && $winning_coupon_id > 0 ) {
			$tracking['coupon_id'] = $winning_coupon_id;
		}

		return $tracking;
	}

	/**
	 * Get the winning coupon code for display.
	 *
	 * @param  array $tracking Tracking row.
	 * @param  array $meta     Tracking metadata.
	 * @return string
	 */
	protected function get_tracking_winning_coupon_code( $tracking, $meta ) {
		$meta        = is_array( $meta ) ? $meta : array();
		$coupon_code = isset( $meta['winning_coupon_code'] ) ? (string) $meta['winning_coupon_code'] : '';

		if ( '' === $coupon_code ) {
			$coupon_code = isset( $meta['winning_coupon'] ) ? (string) $meta['winning_coupon'] : '';
		}

		if ( '' === $coupon_code ) {
			$coupon_code = isset( $tracking['coupon_code_snapshot'] ) ? (string) $tracking['coupon_code_snapshot'] : '';
		}

		return $coupon_code;
	}

	/**
	 * Get the winning coupon ID for display.
	 *
	 * @param  array $tracking Tracking row.
	 * @param  array $meta     Tracking metadata.
	 * @return string
	 */
	protected function get_tracking_winning_coupon_id( $tracking, $meta ) {
		$meta      = is_array( $meta ) ? $meta : array();
		$coupon_id = isset( $meta['winning_coupon_id'] ) ? absint( $meta['winning_coupon_id'] ) : 0;

		if ( $coupon_id < 1 ) {
			$coupon_id = isset( $tracking['coupon_id'] ) ? absint( $tracking['coupon_id'] ) : 0;
		}

		return $coupon_id > 0 ? (string) $coupon_id : '';
	}

	/**
	 * Build a readable comma-separated coupon-code list.
	 *
	 * @param  array $coupon_codes Coupon codes.
	 * @return string
	 */
	protected function build_tracking_coupon_code_list( $coupon_codes ) {
		$coupon_codes = array_filter(
			array_map(
				static function ( $coupon_code ) {
					return NXTAF_Config::format_coupon_code_for_display( NXTAF_Sanitizer::clean_text( $coupon_code ) );
				},
				(array) $coupon_codes
			)
		);

		return implode( ', ', array_unique( $coupon_codes ) );
	}

	/**
	 * Build a readable comma-separated coupon-code list from structured items.
	 *
	 * @param  array $coupon_items Coupon items.
	 * @return string
	 */
	protected function build_tracking_coupon_code_list_from_items( $coupon_items ) {
		$coupon_codes = array();

		foreach ( (array) $coupon_items as $coupon_item ) {
			if ( ! is_array( $coupon_item ) ) {
				continue;
			}

			$coupon_code = isset( $coupon_item['coupon_code'] ) ? NXTAF_Sanitizer::clean_text( $coupon_item['coupon_code'] ) : '';

			if ( '' !== $coupon_code ) {
				$coupon_codes[] = NXTAF_Config::format_coupon_code_for_display( $coupon_code );
			}
		}

		return implode( ', ', array_unique( $coupon_codes ) );
	}

	/**
	 * Build resolution-attempt labels for detail-page display.
	 *
	 * @param  array $attempts Raw resolution attempts.
	 * @return string[]
	 */
	protected function build_tracking_resolution_attempts_for_display( $attempts ) {
		$rows = array();

		foreach ( (array) $attempts as $attempt ) {
			if ( ! is_array( $attempt ) ) {
				continue;
			}

			$coupon_code = isset( $attempt['coupon_code'] ) ? NXTAF_Config::format_coupon_code_for_display( NXTAF_Sanitizer::clean_text( $attempt['coupon_code'] ) ) : '';
			$reason_code = isset( $attempt['reason'] ) ? sanitize_key( (string) $attempt['reason'] ) : '';
			$is_allowed  = ! empty( $attempt['allowed'] );
			$status      = $is_allowed ? __( 'Matched', 'nxt-affiliate' ) : NXTAF_Config::get_tracking_reason_code_label( $reason_code );

			if ( '' === $coupon_code ) {
				continue;
			}

			$rows[] = sprintf(
			/* translators: 1: coupon code, 2: attempt outcome */
				__( '%1$s (%2$s)', 'nxt-affiliate' ),
				$coupon_code,
				$status
			);
		}

		return $rows;
	}

	/**
	 * Get the matched coupon count from stored tracking metadata.
	 *
	 * @param  array $meta Tracking metadata.
	 * @return int
	 */
	protected function get_tracking_meta_matched_coupon_count( $meta ) {
		if ( isset( $meta['matched_coupon_count'] ) ) {
			return max( 0, absint( $meta['matched_coupon_count'] ) );
		}

		$matched_coupons = isset( $meta['applied_coupons'] ) && is_array( $meta['applied_coupons'] ) ? $meta['applied_coupons'] : array();
		$total           = 0;

		foreach ( $matched_coupons as $coupon_item ) {
			if ( ! is_array( $coupon_item ) ) {
				continue;
			}

			$coupon_id   = isset( $coupon_item['coupon_id'] ) ? absint( $coupon_item['coupon_id'] ) : 0;
			$coupon_code = isset( $coupon_item['coupon_code'] ) ? (string) $coupon_item['coupon_code'] : '';

			if ( $coupon_id > 0 || '' !== $coupon_code ) {
				++$total;
			}
		}

		return $total;
	}

	/**
	 * Get the matched affiliate count from stored tracking metadata.
	 *
	 * @param  array $meta Tracking metadata.
	 * @return int
	 */
	protected function get_tracking_meta_matched_affiliate_count( $meta ) {
		if ( isset( $meta['matched_affiliate_count'] ) ) {
			return max( 0, absint( $meta['matched_affiliate_count'] ) );
		}

		$matched_coupons = isset( $meta['applied_coupons'] ) && is_array( $meta['applied_coupons'] ) ? $meta['applied_coupons'] : array();
		$affiliate_ids   = array();

		foreach ( $matched_coupons as $coupon_item ) {
			if ( ! is_array( $coupon_item ) ) {
				continue;
			}

			$affiliate_id = isset( $coupon_item['affiliate_id'] ) ? absint( $coupon_item['affiliate_id'] ) : 0;

			if ( $affiliate_id > 0 ) {
				$affiliate_ids[] = $affiliate_id;
			}
		}

		return count( array_unique( $affiliate_ids ) );
	}

	/**
	 * Get a readable attribution mode label.
	 *
	 * @param  string $attribution_mode Attribution mode key.
	 * @return string
	 */
	protected function get_tracking_attribution_mode_label( $attribution_mode ) {
		$labels = array(
			''                              => __( 'Unavailable', 'nxt-affiliate' ),
			'single_winner'                 => __( 'Single winner', 'nxt-affiliate' ),
			'same_affiliate_multi_coupon'   => __( 'Same-affiliate multi-coupon', 'nxt-affiliate' ),
			'multi_affiliate_single_winner' => __( 'Multi-affiliate single winner', 'nxt-affiliate' ),
			'ambiguous_multi_coupon'        => __( 'Ambiguous multi-coupon', 'nxt-affiliate' ),
			'ambiguous_multi_affiliate'     => __( 'Multi-affiliate single winner', 'nxt-affiliate' ),
			'no_affiliate_coupon'           => __( 'No affiliate coupon', 'nxt-affiliate' ),
		);
		$key    = sanitize_key( $attribution_mode );

		return isset( $labels[ $key ] ) ? $labels[ $key ] : ucwords( str_replace( '_', ' ', $key ) );
	}

	/**
	 * Build an admin-friendly affiliate option label.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return string
	 */
	protected function build_affiliate_option_label( $affiliate ) {
		$label = $this->build_affiliate_label( $affiliate );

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
	 * Build a readable affiliate label.
	 *
	 * @param  array $affiliate Affiliate data.
	 * @return string
	 */
	protected function build_affiliate_label( $affiliate ) {
		if ( empty( $affiliate ) || ! is_array( $affiliate ) ) {
			return __( 'Unknown affiliate', 'nxt-affiliate' );
		}

		return trim(
			sprintf(
				'%1$s (%2$s)',
				isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : __( 'Affiliate', 'nxt-affiliate' ),
				isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : ''
			)
		);
	}

	/**
	 * Build a readable customer label.
	 *
	 * @param  array $tracking Tracking row.
	 * @return string
	 */
	protected function build_customer_label( $tracking ) {
		$email       = isset( $tracking['customer_email'] ) ? (string) $tracking['customer_email'] : '';
		$customer_id = isset( $tracking['customer_id'] ) ? absint( $tracking['customer_id'] ) : 0;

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
	 * Load snapshot meta for the current list page so historical labels remain usable.
	 *
	 * @param  array $items Tracking list rows.
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_list_snapshot_meta( $items ) {
		$tracking_ids = array();

		foreach ( (array) $items as $item ) {
			$tracking_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;

			if ( $tracking_id < 1 ) {
				continue;
			}

			$has_live_affiliate = ! empty( $item['affiliate_name'] ) || ! empty( $item['affiliate_number_label'] );

			if ( ! $has_live_affiliate ) {
				$tracking_ids[] = $tracking_id;
			}
		}

		return $this->tracking_dao->get_tracking_meta_by_ids( $tracking_ids );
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
	 * Shorten long text for list previews.
	 *
	 * @param  string $text   Text to shorten.
	 * @param  int    $length Maximum length.
	 * @return string
	 */
	protected function shorten_text( $text, $length = 60 ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );

		if ( strlen( $text ) <= $length ) {
			return $text;
		}

		return substr( $text, 0, max( 1, $length - 3 ) ) . '...';
	}

	/**
	 * Dispatch a tracking-related audit event.
	 *
	 * @param  string $event   Event key.
	 * @param  array  $subject Event subject.
	 * @param  array  $context Event context.
	 * @return void
	 */
	protected function dispatch_tracking_event( $event, $subject, $context = array() ) {
		if ( $this->audit_service instanceof NXTAF_Audit_Service && method_exists( $this->audit_service, $event ) ) {
			$this->audit_service->{$event}( $subject, $context );
			return;
		}

		do_action( 'nxtaf_audit_event', $event, $subject, $context );
		do_action( 'nxtaf_' . $event, $subject, $context );
	}

	/**
	 * Format the final tracking number.
	 *
	 * @param  int $tracking_id Tracking ID.
	 * @return string
	 */
	protected function format_tracking_number( $tracking_id ) {
		$padding = max( 1, NXTAF_Config::get_tracking_number_padding() );

		return NXTAF_Config::get_tracking_number_prefix() . str_pad( (string) absint( $tracking_id ), $padding, '0', STR_PAD_LEFT );
	}

	/**
	 * Generate a temporary tracking number.
	 *
	 * @return string
	 */
	protected function generate_temporary_tracking_number() {
		return 'TEMP-TRN-' . gmdate( 'YmdHis' ) . '-' . wp_generate_password( 4, false, false );
	}
}
