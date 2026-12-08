<?php
/**
 * Reports business logic.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Report_Service
 */
class NXTAF_Report_Service {


	/**
	 * Report DAO.
	 *
	 * @var NXTAF_Report_DAO
	 */
	protected $report_dao;

	/**
	 * Report validator.
	 *
	 * @var NXTAF_Report_Validator
	 */
	protected $validator;

	/**
	 * Affiliate DAO.
	 *
	 * @var NXTAF_Affiliate_DAO
	 */
	protected $affiliate_dao;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Report_DAO       $report_dao    Report DAO.
	 * @param NXTAF_Report_Validator $validator     Report validator.
	 * @param NXTAF_Affiliate_DAO    $affiliate_dao Affiliate DAO.
	 */
	public function __construct( $report_dao, $validator, $affiliate_dao ) {
		$this->report_dao    = $report_dao;
		$this->validator     = $validator;
		$this->affiliate_dao = $affiliate_dao;
	}

	/**
	 * Prepare report filters.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function prepare_filters( $raw_input ) {
		$filters                  = $this->validator->validate_filters( $raw_input );
		$filters['tab']           = $this->normalize_report_tab( $filters['tab'] );
		$date_range               = $this->normalize_date_range( $filters['date_range'], $filters['date_from'], $filters['date_to'] );
		$filters['date_from']     = $date_range['date_from'];
		$filters['date_to']       = $date_range['date_to'];
		$filters['date_from_utc'] = NXTAF_Datetime_Helper::local_date_to_utc_boundary( $filters['date_from'], 'start' );
		$filters['date_to_utc']   = NXTAF_Datetime_Helper::local_date_to_utc_boundary( $filters['date_to'], 'end' );

		if ( $this->tab_supports_currency_filter( $filters['tab'] ) && '' === $filters['currency'] ) {
			$filters['currency'] = $this->get_store_currency();
		}

		$filters['reason_codes'] = $this->normalize_tracking_reason_codes( $filters['reason_code'] );

		return $filters;
	}

	/**
	 * Get filter options for the Reports page.
	 *
	 * @param  string $tab Active tab.
	 * @return array<string, mixed>
	 */
	public function get_filter_options( $tab = 'overview' ) {
		$tab = $this->normalize_report_tab( $tab );

		return array(
			'date_presets'      => NXTAF_Config::get_report_date_presets(),
			'affiliate_options' => $this->get_affiliate_filter_options(),
			'status_options'    => $this->get_status_filter_options( $tab ),
			'reason_codes'      => 'tracking' === $tab ? NXTAF_Config::get_tracking_reason_codes() : array(),
			'source_types'      => 'tracking' === $tab ? NXTAF_Config::get_tracking_source_types() : array(),
			'payment_statuses'  => 'payments' === $tab ? NXTAF_Config::get_payment_statuses() : array(),
			'payment_methods'   => 'payments' === $tab ? NXTAF_Config::get_payment_methods() : array(),
			'currency_options'  => $this->get_currency_filter_options( $tab ),
			'visible_filters'   => $this->get_visible_filters_for_tab( $tab ),
		);
	}

	/**
	 * Get the report for the active tab.
	 *
	 * @param  string $tab     Active tab.
	 * @param  array  $filters Prepared filters.
	 * @return array<string, mixed>
	 */
	public function get_active_tab_report( $tab, $filters ) {
		$tab         = $this->normalize_report_tab( $tab );
		$tab_filters = $this->scope_filters_for_tab( $tab, $filters );

		switch ( $tab ) {
			case 'tracking':
				return $this->get_tracking_report( $tab_filters );

			case 'commissions':
				return $this->get_commissions_report( $tab_filters );

			case 'payments':
				return $this->get_payments_report( $tab_filters );

			case 'overview':
			default:
				return $this->get_overview_report( $tab_filters );
		}
	}

	/**
	 * Get the overview report.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<string, mixed>
	 */
	public function get_overview_report( $filters ) {
		$summary          = $this->report_dao->get_overview_summary( $filters );
		$commission_trend = $this->report_dao->get_commission_trend( $filters );
		$payment_trend    = $this->report_dao->get_payment_trend( $filters );
		$top_affiliates   = $this->report_dao->get_affiliate_earnings( $filters, 5 );
		$top_coupons      = $this->report_dao->get_coupon_performance( $filters, 5 );
		$payout_statuses  = $this->report_dao->get_payout_status_summary( $filters );

		return array(
			'title'  => __( 'Overview', 'nxt-affiliate' ),
			'cards'  => array(
				$this->build_card( 'total_coupon_participations', __( 'Coupon Participations', 'nxt-affiliate' ), $this->format_count( $summary['total_coupon_participations'] ), 'blue', __( 'Total tracked and rejected coupon-attribution participations in the filtered date range.', 'nxt-affiliate' ) ),
				$this->build_card( 'total_tracked_winners', __( 'Tracked Winners', 'nxt-affiliate' ), $this->format_count( $summary['total_tracked_winners'] ), 'blue', __( 'Distinct tracked attribution winners in the filtered date range.', 'nxt-affiliate' ) ),
				$this->build_card( 'total_rejected_tracking', __( 'Rejected Tracking', 'nxt-affiliate' ), $this->format_count( $summary['total_rejected_tracking'] ), 'red', __( 'Rejected tracking attempts recorded in the filtered date range.', 'nxt-affiliate' ) ),
				$this->build_card( 'total_commissions_generated', __( 'Commissions Generated', 'nxt-affiliate' ), $this->format_count( $summary['total_commissions_generated'] ), 'blue', __( 'Commission records created from tracked outcomes.', 'nxt-affiliate' ) ),
				$this->build_card( 'total_commission_amount', __( 'Total Commission Amount', 'nxt-affiliate' ), $this->format_money( $summary['total_commission_amount'], $summary['commission_currency_code'], $summary['commission_currency_count'] ), 'green', __( 'Current total commission amount in the filtered dataset.', 'nxt-affiliate' ) ),
				$this->build_card( 'total_invalidated_amount', __( 'Total Invalidated Amount', 'nxt-affiliate' ), $this->format_money( $summary['total_invalidated_amount'], $summary['commission_currency_code'], $summary['commission_currency_count'] ), 'amber', __( 'Commission value invalidated by refunds or manual adjustments.', 'nxt-affiliate' ) ),
				$this->build_card( 'total_additional_amount', __( 'Total Additional Amount', 'nxt-affiliate' ), $this->format_money( $summary['total_additional_amount'], $summary['payment_currency_code'], $summary['payment_currency_count'] ), 'amber', __( 'Positive payout adjustments added across the filtered payment batches.', 'nxt-affiliate' ) ),
				$this->build_card( 'total_paid_amount', __( 'Total Paid Amount', 'nxt-affiliate' ), $this->format_money( $summary['total_paid_amount'], $summary['payment_currency_code'], $summary['payment_currency_count'] ), 'blue', __( 'Net amount settled through paid payout batches.', 'nxt-affiliate' ) ),
				$this->build_card( 'unsettled_total_commission', __( 'Unsettled Total Commission', 'nxt-affiliate' ), $this->format_money_count_pair( $summary['total_approved_commission_amount'], $summary['commission_currency_code'], $summary['commission_currency_count'], $summary['total_approved_commissions'] ), 'green', __( 'Current unsettled approved commission amount and count, including batched and unbatched commissions that are not yet paid.', 'nxt-affiliate' ) ),
			),
			'charts' => array(
				$this->build_line_chart(
					'overview_commission_trend',
					__( 'Commission Trend', 'nxt-affiliate' ),
					__( 'Daily commission amount based on commission creation dates.', 'nxt-affiliate' ),
					$filters,
					$commission_trend,
					array(
						array(
							'key'   => 'earnings_total',
							'label' => __( 'Commission Amount', 'nxt-affiliate' ),
							'color' => '#1d4ed8',
						),
					)
				),
				$this->build_line_chart(
					'overview_payment_trend',
					__( 'Payment Trend', 'nxt-affiliate' ),
					__( 'Daily payout net totals based on payment batch creation dates.', 'nxt-affiliate' ),
					$filters,
					$payment_trend,
					array(
						array(
							'key'   => 'payout_total',
							'label' => __( 'Net Payout', 'nxt-affiliate' ),
							'color' => '#15803d',
						),
					)
				),
			),
			'tables' => array(
				$this->build_table(
					'top_affiliates_by_earnings',
					__( 'Top Affiliates by Earnings', 'nxt-affiliate' ),
					array(
						'affiliate'       => __( 'Affiliate', 'nxt-affiliate' ),
						'current_amount'  => __( 'Current Amount', 'nxt-affiliate' ),
						'approved_amount' => __( 'Approved Amount', 'nxt-affiliate' ),
						'paid_amount'     => __( 'Paid Amount', 'nxt-affiliate' ),
					),
					$this->map_affiliate_earnings_rows( $top_affiliates ),
					__( 'No affiliate earnings matched the selected filters.', 'nxt-affiliate' )
				),
				$this->build_table(
					'top_coupons_by_tracked_wins',
					__( 'Top Coupons by Tracked Wins', 'nxt-affiliate' ),
					array(
						'coupon_code'     => __( 'Coupon', 'nxt-affiliate' ),
						'tracked_wins'    => __( 'Tracked Wins', 'nxt-affiliate' ),
						'last_tracked_at' => __( 'Last Tracked', 'nxt-affiliate' ),
					),
					$this->map_coupon_performance_rows( $top_coupons ),
					__( 'No tracked coupon wins matched the selected filters.', 'nxt-affiliate' )
				),
				$this->build_table(
					'payout_status_summary',
					__( 'Payout Status Summary', 'nxt-affiliate' ),
					array(
						'status'        => __( 'Status', 'nxt-affiliate' ),
						'payment_count' => __( 'Payment Count', 'nxt-affiliate' ),
						'net_total'     => __( 'Net Total', 'nxt-affiliate' ),
					),
					$this->map_payout_status_rows( $payout_statuses ),
					__( 'No payout batches matched the selected filters.', 'nxt-affiliate' )
				),
			),
		);
	}

	/**
	 * Get the tracking report.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<string, mixed>
	 */
	public function get_tracking_report( $filters ) {
		$summary        = $this->report_dao->get_tracking_summary( $filters );
		$trend          = $this->report_dao->get_tracking_trend( $filters );
		$by_affiliate   = $this->report_dao->get_tracking_by_affiliate( $filters, 10 );
		$rejection_rows = $this->report_dao->get_tracking_rejections( $filters, 10 );
		$coupon_rows    = $this->report_dao->get_coupon_performance( $filters, 10 );

		return array(
			'title'  => __( 'Tracking', 'nxt-affiliate' ),
			'cards'  => array(
				$this->build_card( 'coupon_participation_count', __( 'Coupon Participations', 'nxt-affiliate' ), $this->format_count( $summary['coupon_participation_count'] ), 'blue', __( 'Total tracked and rejected coupon-attribution participations in the filtered range.', 'nxt-affiliate' ) ),
				$this->build_card( 'tracked_count', __( 'Tracked Winners', 'nxt-affiliate' ), $this->format_count( $summary['tracked_count'] ), 'blue', __( 'Distinct tracked attribution groups with one winning coupon outcome.', 'nxt-affiliate' ) ),
				$this->build_card( 'rejected_count', __( 'Rejected Attempts', 'nxt-affiliate' ), $this->format_count( $summary['rejected_count'] ), 'red', __( 'Rejected coupon-attribution attempts recorded in the filtered range.', 'nxt-affiliate' ) ),
				$this->build_card( 'multi_coupon_count', __( 'Multi-Coupon Orders', 'nxt-affiliate' ), $this->format_count( $summary['multi_coupon_count'] ), 'amber', __( 'Attribution groups where more than one affiliate-mapped coupon matched.', 'nxt-affiliate' ) ),
				$this->build_card( 'multi_affiliate_conflict_count', __( 'Multi-Affiliate Orders', 'nxt-affiliate' ), $this->format_count( $summary['multi_affiliate_conflict_count'] ), 'red', __( 'Attribution groups where more than one affiliate participated in the order.', 'nxt-affiliate' ) ),
			),
			'charts' => array(
				$this->build_line_chart(
					'tracking_trend',
					__( 'Tracked vs Rejected Trend', 'nxt-affiliate' ),
					__( 'Daily trend of tracked winners and rejected coupon-attribution attempts.', 'nxt-affiliate' ),
					$filters,
					$trend,
					array(
						array(
							'key'   => 'tracked_count',
							'label' => __( 'Tracked Winners', 'nxt-affiliate' ),
							'color' => '#1d4ed8',
						),
						array(
							'key'   => 'rejected_count',
							'label' => __( 'Rejected Attempts', 'nxt-affiliate' ),
							'color' => '#b42318',
						),
					)
				),
			),
			'tables' => array(
				$this->build_table(
					'tracking_by_affiliate',
					__( 'Tracking by Affiliate', 'nxt-affiliate' ),
					array(
						'affiliate'      => __( 'Affiliate', 'nxt-affiliate' ),
						'tracked_count'  => __( 'Tracked Count', 'nxt-affiliate' ),
						'rejected_count' => __( 'Rejected Count', 'nxt-affiliate' ),
						'last_activity'  => __( 'Last Activity', 'nxt-affiliate' ),
					),
					$this->map_tracking_by_affiliate_rows( $by_affiliate ),
					__( 'No tracking activity matched the selected filters.', 'nxt-affiliate' )
				),
				$this->build_table(
					'rejection_reason_breakdown',
					__( 'Rejection Reason Breakdown', 'nxt-affiliate' ),
					array(
						'reason_code' => __( 'Reason Code', 'nxt-affiliate' ),
						'total_count' => __( 'Count', 'nxt-affiliate' ),
					),
					$this->map_tracking_rejection_rows( $rejection_rows ),
					__( 'No rejected tracking rows matched the selected filters.', 'nxt-affiliate' )
				),
				$this->build_table(
					'top_coupons_by_tracked_wins',
					__( 'Top Coupons by Tracked Wins', 'nxt-affiliate' ),
					array(
						'coupon_code'     => __( 'Coupon', 'nxt-affiliate' ),
						'tracked_wins'    => __( 'Tracked Wins', 'nxt-affiliate' ),
						'last_tracked_at' => __( 'Last Tracked', 'nxt-affiliate' ),
					),
					$this->map_coupon_performance_rows( $coupon_rows ),
					__( 'No tracked coupon wins matched the selected filters.', 'nxt-affiliate' )
				),
			),
		);
	}

	/**
	 * Get the commissions report.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<string, mixed>
	 */
	public function get_commissions_report( $filters ) {
		$summary          = $this->report_dao->get_commission_summary( $filters );
		$trend            = $this->report_dao->get_commission_trend( $filters );
		$earnings         = $this->report_dao->get_affiliate_earnings( $filters, 10 );
		$status_breakdown = $this->report_dao->get_commission_status_breakdown( $filters );

		return array(
			'title'  => __( 'Commissions', 'nxt-affiliate' ),
			'cards'  => array(
				$this->build_card( 'generated_count', __( 'Generated Count', 'nxt-affiliate' ), $this->format_count( $summary['generated_count'] ), 'blue', __( 'Commission rows created in the selected period.', 'nxt-affiliate' ) ),
				$this->build_card( 'approved_count', __( 'Approved Count', 'nxt-affiliate' ), $this->format_count( $summary['approved_count'] ), 'green', __( 'Commission rows that are approved and payout-ready.', 'nxt-affiliate' ) ),
				$this->build_card( 'paid_count', __( 'Paid Count', 'nxt-affiliate' ), $this->format_count( $summary['paid_count'] ), 'green', __( 'Commission rows already settled.', 'nxt-affiliate' ) ),
				$this->build_card( 'invalidated_count', __( 'Invalidated Count', 'nxt-affiliate' ), $this->format_count( $summary['invalidated_count'] ), 'red', __( 'Commission rows invalidated by refunds or admin actions.', 'nxt-affiliate' ) ),
				$this->build_card( 'gross_commission', __( 'Gross Commission', 'nxt-affiliate' ), $this->format_money( $summary['gross_commission'], $summary['currency_code'], $summary['currency_count'] ), 'blue', __( 'Original commission value before invalidations.', 'nxt-affiliate' ) ),
				$this->build_card( 'invalidated_amount', __( 'Invalidated Amount', 'nxt-affiliate' ), $this->format_money( $summary['invalidated_amount'], $summary['currency_code'], $summary['currency_count'] ), 'amber', __( 'Total amount removed from commission value.', 'nxt-affiliate' ) ),
				$this->build_card( 'net_payable', __( 'Net Payable', 'nxt-affiliate' ), $this->format_money( $summary['net_payable'], $summary['currency_code'], $summary['currency_count'] ), 'green', __( 'Approved commission amount currently available for payment.', 'nxt-affiliate' ) ),
			),
			'charts' => array(
				$this->build_line_chart(
					'commission_trend',
					__( 'Earnings Trend', 'nxt-affiliate' ),
					__( 'Daily commission amount based on commission creation dates.', 'nxt-affiliate' ),
					$filters,
					$trend,
					array(
						array(
							'key'   => 'earnings_total',
							'label' => __( 'Commission Amount', 'nxt-affiliate' ),
							'color' => '#15803d',
						),
					)
				),
			),
			'tables' => array(
				$this->build_table(
					'affiliate_earnings_summary',
					__( 'Affiliate Earnings Summary', 'nxt-affiliate' ),
					array(
						'affiliate'          => __( 'Affiliate', 'nxt-affiliate' ),
						'original_amount'    => __( 'Original Amount', 'nxt-affiliate' ),
						'current_amount'     => __( 'Current Amount', 'nxt-affiliate' ),
						'invalidated_amount' => __( 'Invalidated Amount', 'nxt-affiliate' ),
						'approved_amount'    => __( 'Approved Amount', 'nxt-affiliate' ),
						'paid_amount'        => __( 'Paid Amount', 'nxt-affiliate' ),
					),
					$this->map_affiliate_earnings_rows( $earnings ),
					__( 'No commission earnings matched the selected filters.', 'nxt-affiliate' )
				),
				$this->build_table(
					'commission_status_breakdown',
					__( 'Status Breakdown', 'nxt-affiliate' ),
					array(
						'status'       => __( 'Status', 'nxt-affiliate' ),
						'total_count'  => __( 'Count', 'nxt-affiliate' ),
						'total_amount' => __( 'Amount', 'nxt-affiliate' ),
					),
					$this->map_commission_status_rows( $status_breakdown ),
					__( 'No commission rows matched the selected filters.', 'nxt-affiliate' )
				),
			),
		);
	}

	/**
	 * Get the payments report.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<string, mixed>
	 */
	public function get_payments_report( $filters ) {
		$summary     = $this->report_dao->get_payment_summary( $filters );
		$trend       = $this->report_dao->get_payment_trend( $filters );
		$payout_rows = $this->report_dao->get_affiliate_payout_summary( $filters, 10 );
		$method_rows = $this->report_dao->get_payment_method_totals( $filters );
		$recent_rows = $this->report_dao->get_recent_payments( $filters, 10 );

		return array(
			'title'  => __( 'Payments', 'nxt-affiliate' ),
			'cards'  => array(
				$this->build_card( 'draft_count', __( 'Draft Payouts', 'nxt-affiliate' ), $this->format_money_count_pair( $summary['draft_total'], $summary['currency_code'], $summary['currency_count'], $summary['draft_count'] ), 'amber', __( 'Draft payout batch net total and batch count.', 'nxt-affiliate' ) ),
				$this->build_card( 'hold_count', __( 'Hold Payouts', 'nxt-affiliate' ), $this->format_money_count_pair( $summary['hold_total'], $summary['currency_code'], $summary['currency_count'], $summary['hold_count'] ), 'amber', __( 'Hold payout batch net total and batch count.', 'nxt-affiliate' ) ),
				$this->build_card( 'processing_count', __( 'Processing Payments', 'nxt-affiliate' ), $this->format_money_count_pair( $summary['processing_total'], $summary['currency_code'], $summary['currency_count'], $summary['processing_count'] ), 'blue', __( 'Processing payout batch net total and batch count.', 'nxt-affiliate' ) ),
				$this->build_card( 'cancelled_count', __( 'Cancelled Payments', 'nxt-affiliate' ), $this->format_money_count_pair( $summary['cancelled_total'], $summary['currency_code'], $summary['currency_count'], $summary['cancelled_count'] ), 'red', __( 'Cancelled payout batch net total and batch count.', 'nxt-affiliate' ) ),
				$this->build_card( 'paid_count', __( 'Paid Payments', 'nxt-affiliate' ), $this->format_money_count_pair( $summary['paid_total'], $summary['currency_code'], $summary['currency_count'], $summary['paid_count'] ), 'green', __( 'Paid payout batch net total and batch count.', 'nxt-affiliate' ) ),
				$this->build_card( 'adjustment_total', __( 'Adjustment Total', 'nxt-affiliate' ), $this->format_money( $summary['adjustment_total'], $summary['currency_code'], $summary['currency_count'] ), 'amber', __( 'Combined payout adjustments across the filtered batches.', 'nxt-affiliate' ) ),
				$this->build_card( 'remaining_approved_commissions', __( 'Unbatched Approved Commissions', 'nxt-affiliate' ), $this->format_money_count_pair( $summary['remaining_approved_amount'], $summary['remaining_currency_code'], $summary['remaining_currency_count'], $summary['remaining_approved_count'] ), 'blue', __( 'Approved commissions not yet included in draft, hold, or processing payout batches.', 'nxt-affiliate' ) ),
			),
			'charts' => array(
				$this->build_line_chart(
					'payment_trend',
					__( 'Payout Trend', 'nxt-affiliate' ),
					__( 'Daily payout net totals based on payment batch creation dates.', 'nxt-affiliate' ),
					$filters,
					$trend,
					array(
						array(
							'key'   => 'payout_total',
							'label' => __( 'Net Payout', 'nxt-affiliate' ),
							'color' => '#0f766e',
						),
					)
				),
			),
			'tables' => array(
				$this->build_table(
					'affiliate_payout_summary',
					__( 'Affiliate Payout Summary', 'nxt-affiliate' ),
					array(
						'affiliate'      => __( 'Affiliate', 'nxt-affiliate' ),
						'payment_count'  => __( 'Payment Count', 'nxt-affiliate' ),
						'gross_paid'     => __( 'Gross Paid', 'nxt-affiliate' ),
						'net_paid'       => __( 'Net Paid', 'nxt-affiliate' ),
						'last_paid_date' => __( 'Last Paid Date', 'nxt-affiliate' ),
					),
					$this->map_affiliate_payout_rows( $payout_rows ),
					__( 'No affiliate payout totals matched the selected filters.', 'nxt-affiliate' )
				),
				$this->build_table(
					'payment_method_totals',
					__( 'Payment Method Totals', 'nxt-affiliate' ),
					array(
						'payment_method' => __( 'Payment Method', 'nxt-affiliate' ),
						'payment_count'  => __( 'Payment Count', 'nxt-affiliate' ),
						'total_amount'   => __( 'Net Total', 'nxt-affiliate' ),
					),
					$this->map_payment_method_rows( $method_rows ),
					__( 'No payment-method totals matched the selected filters.', 'nxt-affiliate' )
				),
				$this->build_table(
					'recent_payments',
					__( 'Recent Payments', 'nxt-affiliate' ),
					array(
						'payment_number' => __( 'Payment', 'nxt-affiliate' ),
						'affiliate'      => __( 'Affiliate', 'nxt-affiliate' ),
						'status'         => __( 'Status', 'nxt-affiliate' ),
						'payment_method' => __( 'Method', 'nxt-affiliate' ),
						'net_amount'     => __( 'Net Amount', 'nxt-affiliate' ),
						'created_at'     => __( 'Created', 'nxt-affiliate' ),
					),
					$this->map_recent_payment_rows( $recent_rows ),
					__( 'No recent payments matched the selected filters.', 'nxt-affiliate' )
				),
			),
		);
	}

	/**
	 * Get affiliate options for report filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_affiliate_filter_options() {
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
				'label' => $this->build_affiliate_label_from_values(
					isset( $affiliate['full_name'] ) ? (string) $affiliate['full_name'] : '',
					isset( $affiliate['affiliate_number'] ) ? (string) $affiliate['affiliate_number'] : ''
				),
			);
		}

		return $options;
	}

	/**
	 * Get status options for the active report tab.
	 *
	 * @param  string $tab Active tab.
	 * @return array<string, string>
	 */
	protected function get_status_filter_options( $tab ) {
		if ( 'tracking' === $tab ) {
			return NXTAF_Config::get_tracking_statuses();
		}

		if ( 'commissions' === $tab ) {
			return NXTAF_Config::get_commission_statuses();
		}

		return array();
	}

	/**
	 * Get the visible filters for a report tab.
	 *
	 * @param  string $tab Active tab.
	 * @return array<string, bool>
	 */
	protected function get_visible_filters_for_tab( $tab ) {
		$visible_filters = array(
			'affiliate_id'   => true,
			'status'         => false,
			'reason_code'    => false,
			'source_type'    => false,
			'payment_status' => false,
			'payment_method' => false,
			'currency'       => false,
		);

		switch ( $tab ) {
			case 'tracking':
				$visible_filters['status']      = true;
				$visible_filters['reason_code'] = true;
				$visible_filters['source_type'] = true;
				break;

			case 'overview':
				$visible_filters['currency'] = true;
				break;

			case 'commissions':
				$visible_filters['status']   = true;
				$visible_filters['currency'] = true;
				break;

			case 'payments':
				$visible_filters['payment_status'] = true;
				$visible_filters['payment_method'] = true;
				$visible_filters['currency']       = true;
				break;
		}

		return $visible_filters;
	}

	/**
	 * Get currency filter options for a report tab.
	 *
	 * @param  string $tab Active tab.
	 * @return array<string, string>
	 */
	protected function get_currency_filter_options( $tab ) {
		$currency_codes = array();
		$store_currency = $this->get_store_currency();

		if ( $this->tab_supports_currency_filter( $tab ) ) {
			$currency_codes = $this->get_shared_report_currencies();
		}

		if ( '' !== $store_currency ) {
			array_unshift( $currency_codes, $store_currency );
		}

		$options = array();

		foreach ( array_values( array_unique( $currency_codes ) ) as $currency_code ) {
			$options[ $currency_code ] = $currency_code;
		}

		return $options;
	}

	/**
	 * Get the shared currency options used across all currency-aware report tabs.
	 *
	 * @return string[]
	 */
	protected function get_shared_report_currencies() {
		return array_merge(
			$this->report_dao->get_commission_currencies(),
			$this->report_dao->get_payment_currencies()
		);
	}

	/**
	 * Scope filters to the active tab so irrelevant filters never affect data.
	 *
	 * @param  string $tab     Active tab.
	 * @param  array  $filters Prepared filters.
	 * @return array<string, mixed>
	 */
	protected function scope_filters_for_tab( $tab, $filters ) {
		$tab              = $this->normalize_report_tab( $tab );
		$scoped_filters   = is_array( $filters ) ? $filters : array();
		$visible_filters  = $this->get_visible_filters_for_tab( $tab );
		$allowed_statuses = array_keys( $this->get_status_filter_options( $tab ) );

		if ( empty( $visible_filters['status'] ) || ! in_array( $scoped_filters['status'], $allowed_statuses, true ) ) {
			$scoped_filters['status'] = '';
		}

		if ( empty( $visible_filters['reason_code'] ) ) {
			$scoped_filters['reason_code']  = '';
			$scoped_filters['reason_codes'] = array();
		}

		if ( empty( $visible_filters['source_type'] ) ) {
			$scoped_filters['source_type'] = '';
		}

		if ( empty( $visible_filters['payment_status'] ) ) {
			$scoped_filters['payment_status'] = '';
		}

		if ( empty( $visible_filters['payment_method'] ) ) {
			$scoped_filters['payment_method'] = '';
		}

		if ( empty( $visible_filters['currency'] ) ) {
			$scoped_filters['currency'] = '';
		}

		if ( ! empty( $scoped_filters['reason_code'] ) ) {
			$scoped_filters['reason_codes'] = $this->normalize_tracking_reason_codes( $scoped_filters['reason_code'] );
		}

		return $scoped_filters;
	}

	/**
	 * Normalize a report tab key.
	 *
	 * @param  string $tab Raw tab key.
	 * @return string
	 */
	protected function normalize_report_tab( $tab ) {
		$tab          = sanitize_key( (string) $tab );
		$allowed_tabs = array_keys( NXTAF_Config::get_report_tabs() );

		if ( ! in_array( $tab, $allowed_tabs, true ) ) {
			$tab = 'overview';
		}

		return $tab;
	}

	/**
	 * Determine whether the report tab supports currency filtering.
	 *
	 * @param  string $tab Active tab.
	 * @return bool
	 */
	protected function tab_supports_currency_filter( $tab ) {
		return in_array( $tab, array( 'overview', 'commissions', 'payments' ), true );
	}

	/**
	 * Get the WooCommerce store currency for Overview reporting.
	 *
	 * @return string
	 */
	protected function get_store_currency() {
		$currency = '';

		if ( function_exists( 'get_woocommerce_currency' ) ) {
			$currency = (string) get_woocommerce_currency();
		}

		if ( '' === $currency ) {
			$currency = (string) get_option( 'woocommerce_currency', '' );
		}

		return strtoupper( trim( $currency ) );
	}

	/**
	 * Normalize a report date range.
	 *
	 * @param  string $preset    Preset key.
	 * @param  string $date_from Raw start date.
	 * @param  string $date_to   Raw end date.
	 * @return array<string, string>
	 */
	protected function normalize_date_range( $preset, $date_from, $date_to ) {
		$today = new DateTimeImmutable( 'now', wp_timezone() );

		switch ( $preset ) {
			case 'today':
				$date_from = $today->format( 'Y-m-d' );
				$date_to   = $date_from;
				break;

			case 'yesterday':
				$date_from = $today->modify( '-1 day' )->format( 'Y-m-d' );
				$date_to   = $date_from;
				break;

			case 'last_7_days':
				$date_to   = $today->format( 'Y-m-d' );
				$date_from = $today->modify( '-6 days' )->format( 'Y-m-d' );
				break;

			case 'last_30_days':
				$date_to   = $today->format( 'Y-m-d' );
				$date_from = $today->modify( '-29 days' )->format( 'Y-m-d' );
				break;

			case 'this_month':
				$date_from = $today->modify( 'first day of this month' )->format( 'Y-m-d' );
				$date_to   = $today->format( 'Y-m-d' );
				break;

			case 'last_month':
				$last_month = $today->modify( 'first day of last month' );
				$date_from  = $last_month->format( 'Y-m-d' );
				$date_to    = $last_month->modify( 'last day of this month' )->format( 'Y-m-d' );
				break;

			case 'custom':
				if ( '' === $date_from && '' === $date_to ) {
					$date_to   = $today->format( 'Y-m-d' );
					$date_from = $today->modify( '-29 days' )->format( 'Y-m-d' );
				} elseif ( '' === $date_from ) {
					$date_from = $date_to;
				} elseif ( '' === $date_to ) {
					$date_to = $date_from;
				}
				break;

			default:
				$date_to   = $today->format( 'Y-m-d' );
				$date_from = $today->modify( '-29 days' )->format( 'Y-m-d' );
				break;
		}

		if ( strtotime( $date_from ) > strtotime( $date_to ) ) {
			$temp      = $date_from;
			$date_from = $date_to;
			$date_to   = $temp;
		}

		return array(
			'date_from' => $date_from,
			'date_to'   => $date_to,
		);
	}

	/**
	 * Normalize historical tracking reason-code families.
	 *
	 * @param  string $reason_code Selected reason code.
	 * @return string[]
	 */
	protected function normalize_tracking_reason_codes( $reason_code ) {
		$reason_code = sanitize_key( (string) $reason_code );

		if ( '' === $reason_code ) {
			return array();
		}

		if ( in_array( $reason_code, array( 'multiple_affiliate_coupons', 'another_affiliate_coupon_won' ), true ) ) {
			return array(
				'another_affiliate_coupon_won',
				'multiple_affiliate_coupons',
			);
		}

		return array( $reason_code );
	}

	/**
	 * Build a report card payload.
	 *
	 * @param  string $key         Card key.
	 * @param  string $label       Card label.
	 * @param  string $value       Display value.
	 * @param  string $tone        Tone key.
	 * @param  string $description Optional description.
	 * @return array<string, string>
	 */
	protected function build_card( $key, $label, $value, $tone = 'blue', $description = '' ) {
		return array(
			'key'         => $key,
			'label'       => $label,
			'value'       => $value,
			'tone'        => $tone,
			'description' => $description,
		);
	}

	/**
	 * Build a report table payload.
	 *
	 * @param  string $key           Table key.
	 * @param  string $title         Table title.
	 * @param  array  $columns       Table columns.
	 * @param  array  $rows          Table rows.
	 * @param  string $empty_message Empty-state message.
	 * @return array<string, mixed>
	 */
	protected function build_table( $key, $title, $columns, $rows, $empty_message ) {
		return array(
			'key'           => $key,
			'title'         => $title,
			'columns'       => $columns,
			'rows'          => $rows,
			'empty_message' => $empty_message,
		);
	}

	/**
	 * Build a line chart payload.
	 *
	 * @param  string $key                Chart key.
	 * @param  string $title              Chart title.
	 * @param  string $description        Chart description.
	 * @param  array  $filters            Prepared filters.
	 * @param  array  $rows               Source rows.
	 * @param  array  $series_definitions Series definitions.
	 * @return array<string, mixed>
	 */
	protected function build_line_chart( $key, $title, $description, $filters, $rows, $series_definitions ) {
		return array(
			'key'         => $key,
			'title'       => $title,
			'description' => $description,
			'dataset'     => $this->build_time_series_dataset( $filters, $rows, $series_definitions ),
		);
	}

	/**
	 * Build a time-series dataset.
	 *
	 * @param  array $filters            Prepared filters.
	 * @param  array $rows               Source rows.
	 * @param  array $series_definitions Series definitions.
	 * @return array<string, mixed>
	 */
	protected function build_time_series_dataset( $filters, $rows, $series_definitions ) {
		$labels = $this->build_date_labels( $filters );
		$lookup = array();

		foreach ( $rows as $row ) {
			$date_key = isset( $row['report_date'] ) ? (string) $row['report_date'] : '';

			if ( '' === $date_key ) {
				continue;
			}

			$lookup[ $date_key ] = $row;
		}

		$series = array();

		foreach ( $series_definitions as $definition ) {
			$key    = isset( $definition['key'] ) ? (string) $definition['key'] : '';
			$values = array();

			foreach ( $labels as $label ) {
				$values[] = isset( $lookup[ $label ][ $key ] ) ? (float) $lookup[ $label ][ $key ] : 0;
			}

			$series[] = array(
				'label'  => isset( $definition['label'] ) ? (string) $definition['label'] : '',
				'color'  => isset( $definition['color'] ) ? (string) $definition['color'] : '#1d4ed8',
				'values' => $values,
			);
		}

		return array(
			'labels' => $labels,
			'series' => $series,
		);
	}

	/**
	 * Build date labels for the selected date range.
	 *
	 * @param  array $filters Prepared filters.
	 * @return string[]
	 */
	protected function build_date_labels( $filters ) {
		$labels    = array();
		$date_from = new DateTimeImmutable( $filters['date_from'], wp_timezone() );
		$date_to   = new DateTimeImmutable( $filters['date_to'], wp_timezone() );

		while ( $date_from <= $date_to ) {
			$labels[]  = $date_from->format( 'Y-m-d' );
			$date_from = $date_from->modify( '+1 day' );
		}

		return $labels;
	}

	/**
	 * Map affiliate earnings rows for display.
	 *
	 * @param  array $rows Raw rows.
	 * @return array<int, array<string, string>>
	 */
	protected function map_affiliate_earnings_rows( $rows ) {
		$mapped_rows = array();

		foreach ( $rows as $row ) {
			$currency_code  = isset( $row['currency_code'] ) ? (string) $row['currency_code'] : '';
			$currency_count = isset( $row['currency_count'] ) ? (int) $row['currency_count'] : 0;
			$mapped_rows[]  = array(
				'affiliate'          => $this->build_affiliate_label_from_values(
					isset( $row['affiliate_name'] ) ? (string) $row['affiliate_name'] : '',
					isset( $row['affiliate_number'] ) ? (string) $row['affiliate_number'] : ''
				),
				'original_amount'    => $this->format_money( isset( $row['original_amount'] ) ? (float) $row['original_amount'] : 0, $currency_code, $currency_count ),
				'current_amount'     => $this->format_money( isset( $row['current_amount'] ) ? (float) $row['current_amount'] : 0, $currency_code, $currency_count ),
				'invalidated_amount' => $this->format_money( isset( $row['invalidated_amount'] ) ? (float) $row['invalidated_amount'] : 0, $currency_code, $currency_count ),
				'approved_amount'    => $this->format_money( isset( $row['approved_amount'] ) ? (float) $row['approved_amount'] : 0, $currency_code, $currency_count ),
				'paid_amount'        => $this->format_money( isset( $row['paid_amount'] ) ? (float) $row['paid_amount'] : 0, $currency_code, $currency_count ),
			);
		}

		return $mapped_rows;
	}

	/**
	 * Map coupon-performance rows for display.
	 *
	 * @param  array $rows Raw rows.
	 * @return array<int, array<string, string>>
	 */
	protected function map_coupon_performance_rows( $rows ) {
		$mapped_rows = array();

		foreach ( $rows as $row ) {
			$coupon_code   = NXTAF_Config::format_coupon_code_for_display( isset( $row['coupon_code_snapshot'] ) ? (string) $row['coupon_code_snapshot'] : '' );
			$coupon_id     = isset( $row['coupon_id'] ) ? absint( $row['coupon_id'] ) : 0;
			$mapped_rows[] = array(
				'coupon_code'     => '' !== $coupon_code ? $coupon_code : sprintf(
				/* translators: %d: coupon ID */
					__( 'Coupon #%d', 'nxt-affiliate' ),
					$coupon_id
				),
				'tracked_wins'    => $this->format_count( isset( $row['tracked_wins'] ) ? (int) $row['tracked_wins'] : 0 ),
				'last_tracked_at' => NXTAF_Datetime_Helper::format_utc_datetime_for_site( isset( $row['last_tracked_at'] ) ? (string) $row['last_tracked_at'] : '' ),
			);
		}

		return $mapped_rows;
	}

	/**
	 * Map payout-status rows for display.
	 *
	 * @param  array $rows Raw rows.
	 * @return array<int, array<string, string>>
	 */
	protected function map_payout_status_rows( $rows ) {
		$mapped_rows = array();

		foreach ( $rows as $row ) {
			$mapped_rows[] = array(
				'status'        => NXTAF_Config::get_payment_status_label( isset( $row['status'] ) ? (string) $row['status'] : '' ),
				'payment_count' => $this->format_count( isset( $row['payment_count'] ) ? (int) $row['payment_count'] : 0 ),
				'net_total'     => $this->format_money(
					isset( $row['net_total'] ) ? (float) $row['net_total'] : 0,
					isset( $row['currency_code'] ) ? (string) $row['currency_code'] : '',
					isset( $row['currency_count'] ) ? (int) $row['currency_count'] : 0
				),
			);
		}

		return $mapped_rows;
	}

	/**
	 * Map tracking rows grouped by affiliate.
	 *
	 * @param  array $rows Raw rows.
	 * @return array<int, array<string, string>>
	 */
	protected function map_tracking_by_affiliate_rows( $rows ) {
		$mapped_rows = array();

		foreach ( $rows as $row ) {
			$mapped_rows[] = array(
				'affiliate'      => $this->build_affiliate_label_from_values(
					isset( $row['affiliate_name'] ) ? (string) $row['affiliate_name'] : '',
					isset( $row['affiliate_number'] ) ? (string) $row['affiliate_number'] : ''
				),
				'tracked_count'  => $this->format_count( isset( $row['tracked_count'] ) ? (int) $row['tracked_count'] : 0 ),
				'rejected_count' => $this->format_count( isset( $row['rejected_count'] ) ? (int) $row['rejected_count'] : 0 ),
				'last_activity'  => NXTAF_Datetime_Helper::format_utc_datetime_for_site( isset( $row['last_activity'] ) ? (string) $row['last_activity'] : '' ),
			);
		}

		return $mapped_rows;
	}

	/**
	 * Map tracking rejection rows.
	 *
	 * @param  array $rows Raw rows.
	 * @return array<int, array<string, string>>
	 */
	protected function map_tracking_rejection_rows( $rows ) {
		$mapped_rows = array();

		foreach ( $rows as $row ) {
			$reason_code   = isset( $row['reason_code'] ) ? (string) $row['reason_code'] : '';
			$mapped_rows[] = array(
				'reason_code' => NXTAF_Config::get_tracking_reason_code_label( $reason_code ),
				'total_count' => $this->format_count( isset( $row['total_count'] ) ? (int) $row['total_count'] : 0 ),
			);
		}

		return $mapped_rows;
	}

	/**
	 * Map commission-status rows.
	 *
	 * @param  array $rows Raw rows.
	 * @return array<int, array<string, string>>
	 */
	protected function map_commission_status_rows( $rows ) {
		$mapped_rows = array();

		foreach ( $rows as $row ) {
			$mapped_rows[] = array(
				'status'       => NXTAF_Config::get_commission_status_label( isset( $row['status'] ) ? (string) $row['status'] : '' ),
				'total_count'  => $this->format_count( isset( $row['total_count'] ) ? (int) $row['total_count'] : 0 ),
				'total_amount' => $this->format_money(
					isset( $row['total_amount'] ) ? (float) $row['total_amount'] : 0,
					isset( $row['currency_code'] ) ? (string) $row['currency_code'] : '',
					isset( $row['currency_count'] ) ? (int) $row['currency_count'] : 0
				),
			);
		}

		return $mapped_rows;
	}

	/**
	 * Map affiliate payout rows.
	 *
	 * @param  array $rows Raw rows.
	 * @return array<int, array<string, string>>
	 */
	protected function map_affiliate_payout_rows( $rows ) {
		$mapped_rows = array();

		foreach ( $rows as $row ) {
			$currency_code  = isset( $row['currency_code'] ) ? (string) $row['currency_code'] : '';
			$currency_count = isset( $row['currency_count'] ) ? (int) $row['currency_count'] : 0;
			$mapped_rows[]  = array(
				'affiliate'      => $this->build_affiliate_label_from_values(
					isset( $row['affiliate_name'] ) ? (string) $row['affiliate_name'] : '',
					isset( $row['affiliate_number'] ) ? (string) $row['affiliate_number'] : ''
				),
				'payment_count'  => $this->format_count( isset( $row['payment_count'] ) ? (int) $row['payment_count'] : 0 ),
				'gross_paid'     => $this->format_money( isset( $row['gross_paid'] ) ? (float) $row['gross_paid'] : 0, $currency_code, $currency_count ),
				'net_paid'       => $this->format_money( isset( $row['net_paid'] ) ? (float) $row['net_paid'] : 0, $currency_code, $currency_count ),
				'last_paid_date' => NXTAF_Datetime_Helper::format_utc_datetime_for_site( isset( $row['last_paid_date'] ) ? (string) $row['last_paid_date'] : '' ),
			);
		}

		return $mapped_rows;
	}

	/**
	 * Map payment-method rows.
	 *
	 * @param  array $rows Raw rows.
	 * @return array<int, array<string, string>>
	 */
	protected function map_payment_method_rows( $rows ) {
		$mapped_rows = array();

		foreach ( $rows as $row ) {
			$payment_method = isset( $row['payment_method'] ) ? (string) $row['payment_method'] : '';
			$mapped_rows[]  = array(
				'payment_method' => '' !== $payment_method ? NXTAF_Config::get_payment_method_label( $payment_method ) : __( 'Not set', 'nxt-affiliate' ),
				'payment_count'  => $this->format_count( isset( $row['payment_count'] ) ? (int) $row['payment_count'] : 0 ),
				'total_amount'   => $this->format_money(
					isset( $row['total_amount'] ) ? (float) $row['total_amount'] : 0,
					isset( $row['currency_code'] ) ? (string) $row['currency_code'] : '',
					isset( $row['currency_count'] ) ? (int) $row['currency_count'] : 0
				),
			);
		}

		return $mapped_rows;
	}

	/**
	 * Map recent-payment rows.
	 *
	 * @param  array $rows Raw rows.
	 * @return array<int, array<string, string>>
	 */
	protected function map_recent_payment_rows( $rows ) {
		$mapped_rows = array();

		foreach ( $rows as $row ) {
			$mapped_rows[] = array(
				'payment_number' => isset( $row['payment_number'] ) ? (string) $row['payment_number'] : '',
				'affiliate'      => $this->build_affiliate_label_from_values(
					isset( $row['affiliate_name'] ) ? (string) $row['affiliate_name'] : '',
					isset( $row['affiliate_number'] ) ? (string) $row['affiliate_number'] : ''
				),
				'status'         => NXTAF_Config::get_payment_status_label( isset( $row['status'] ) ? (string) $row['status'] : '' ),
				'payment_method' => '' !== ( isset( $row['payment_method'] ) ? (string) $row['payment_method'] : '' ) ? NXTAF_Config::get_payment_method_label( (string) $row['payment_method'] ) : __( 'Not set', 'nxt-affiliate' ),
				'net_amount'     => $this->format_money(
					isset( $row['net_amount'] ) ? (float) $row['net_amount'] : 0,
					isset( $row['currency'] ) ? (string) $row['currency'] : '',
					'' !== ( isset( $row['currency'] ) ? (string) $row['currency'] : '' ) ? 1 : 0
				),
				'created_at'     => NXTAF_Datetime_Helper::format_utc_datetime_for_site( isset( $row['created_at'] ) ? (string) $row['created_at'] : '' ),
			);
		}

		return $mapped_rows;
	}

	/**
	 * Build an affiliate display label.
	 *
	 * @param  string $name   Affiliate name.
	 * @param  string $number Affiliate number.
	 * @return string
	 */
	protected function build_affiliate_label_from_values( $name, $number ) {
		$name   = trim( (string) $name );
		$number = trim( (string) $number );

		if ( '' !== $name && '' !== $number ) {
			return sprintf(
			/* translators: 1: affiliate name, 2: affiliate number */
				__( '%1$s (%2$s)', 'nxt-affiliate' ),
				$name,
				$number
			);
		}

		if ( '' !== $name ) {
			return $name;
		}

		if ( '' !== $number ) {
			return $number;
		}

		return __( 'Unknown affiliate', 'nxt-affiliate' );
	}

	/**
	 * Format a count value.
	 *
	 * @param  int $value Count value.
	 * @return string
	 */
	protected function format_count( $value ) {
		return number_format_i18n( (int) $value );
	}

	/**
	 * Format a report value as money and count.
	 *
	 * @param  float  $amount         Amount.
	 * @param  string $currency       Currency code.
	 * @param  int    $currency_count Distinct currency count.
	 * @param  int    $count          Count value.
	 * @return string
	 */
	protected function format_money_count_pair( $amount, $currency, $currency_count, $count ) {
		return sprintf(
		/* translators: 1: formatted money amount, 2: formatted count */
			__( '%1$s / %2$s', 'nxt-affiliate' ),
			$this->format_money( $amount, $currency, $currency_count ),
			$this->format_count( $count )
		);
	}

	/**
	 * Format a money value for reports.
	 *
	 * @param  float  $amount         Amount.
	 * @param  string $currency       Currency code.
	 * @param  int    $currency_count Distinct currency count.
	 * @return string
	 */
	protected function format_money( $amount, $currency, $currency_count ) {
		$amount         = (float) $amount;
		$currency       = trim( (string) $currency );
		$currency_count = absint( $currency_count );

		if ( $currency_count > 1 ) {
			return sprintf(
			/* translators: 1: formatted amount */
				__( '%1$s (mixed currencies)', 'nxt-affiliate' ),
				number_format_i18n( $amount, 2 )
			);
		}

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
}
