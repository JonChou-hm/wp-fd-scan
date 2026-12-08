<?php
/**
 * Reports DAO.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Report_DAO
 */
class NXTAF_Report_DAO {


	/**
	 * Database handle.
	 *
	 * @var wpdb
	 */
	protected $wpdb;

	/**
	 * Tracking table.
	 *
	 * @var string
	 */
	protected $tracking_table;

	/**
	 * Commission table.
	 *
	 * @var string
	 */
	protected $commissions_table;

	/**
	 * Payments table.
	 *
	 * @var string
	 */
	protected $payments_table;

	/**
	 * Payment items table.
	 *
	 * @var string
	 */
	protected $payment_items_table;

	/**
	 * Affiliates table.
	 *
	 * @var string
	 */
	protected $affiliates_table;

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb                = $wpdb;
		$this->tracking_table      = $wpdb->prefix . 'nxtaf_tracking';
		$this->commissions_table   = $wpdb->prefix . 'nxtaf_commissions';
		$this->payments_table      = $wpdb->prefix . 'nxtaf_payments';
		$this->payment_items_table = $wpdb->prefix . 'nxtaf_payment_items';
		$this->affiliates_table    = $wpdb->prefix . 'nxtaf_affiliates';
	}

	/**
	 * Get the overview summary.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<string, mixed>
	 */
	public function get_overview_summary( $filters ) {
		$tracking_filter   = $this->build_tracking_filter_sql( $filters, 't', true );
		$commission_filter = $this->build_commission_filter_sql( $filters, 'c' );
		$payment_filter    = $this->build_payment_filter_sql( $filters, 'p' );
		$group_expression  = $this->get_tracking_group_expression( 't' );

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name and group expression.
		$tracking_sql = "SELECT COUNT(DISTINCT CASE WHEN t.status = 'tracked' THEN {$group_expression} ELSE NULL END) AS total_tracked_winners, SUM(CASE WHEN t.status = 'rejected' THEN 1 ELSE 0 END) AS total_rejected_tracking, SUM(CASE WHEN t.status IN ('tracked', 'rejected') THEN 1 ELSE 0 END) AS total_coupon_participations FROM {$this->tracking_table} t WHERE {$tracking_filter['where_sql']}";
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name only.
		$commission_sql = "SELECT COUNT(*) AS total_commissions_generated, SUM(CASE WHEN c.status = 'approved' THEN 1 ELSE 0 END) AS total_approved_commissions, COALESCE(SUM(CASE WHEN c.status = 'approved' THEN c.commission_amount ELSE 0 END), 0) AS total_approved_commission_amount, COALESCE(SUM(c.commission_amount), 0) AS total_commission_amount, COALESCE(SUM(c.invalidated_amount), 0) AS total_invalidated_amount, COUNT(DISTINCT NULLIF(c.currency, '')) AS commission_currency_count, MIN(NULLIF(c.currency, '')) AS commission_currency_code FROM {$this->commissions_table} c WHERE {$commission_filter['where_sql']}";
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name only.
		$payment_sql = "SELECT COALESCE(SUM(CASE WHEN p.status = 'paid' THEN p.net_amount ELSE 0 END), 0) AS total_paid_amount, COALESCE(SUM(CASE WHEN p.adjustment_amount > 0 THEN p.adjustment_amount ELSE 0 END), 0) AS total_additional_amount, COUNT(DISTINCT NULLIF(p.currency, '')) AS payment_currency_count, MIN(NULLIF(p.currency, '')) AS payment_currency_code FROM {$this->payments_table} p WHERE {$payment_filter['where_sql']}";

		$tracking_row   = $this->get_row( $tracking_sql, $tracking_filter['params'] );
		$commission_row = $this->get_row( $commission_sql, $commission_filter['params'] );
		$payment_row    = $this->get_row( $payment_sql, $payment_filter['params'] );

		return array(
			'total_tracked_winners'            => isset( $tracking_row['total_tracked_winners'] ) ? (int) $tracking_row['total_tracked_winners'] : 0,
			'total_rejected_tracking'          => isset( $tracking_row['total_rejected_tracking'] ) ? (int) $tracking_row['total_rejected_tracking'] : 0,
			'total_coupon_participations'      => isset( $tracking_row['total_coupon_participations'] ) ? (int) $tracking_row['total_coupon_participations'] : 0,
			'total_commissions_generated'      => isset( $commission_row['total_commissions_generated'] ) ? (int) $commission_row['total_commissions_generated'] : 0,
			'total_approved_commissions'       => isset( $commission_row['total_approved_commissions'] ) ? (int) $commission_row['total_approved_commissions'] : 0,
			'total_approved_commission_amount' => isset( $commission_row['total_approved_commission_amount'] ) ? (float) $commission_row['total_approved_commission_amount'] : 0,
			'total_commission_amount'          => isset( $commission_row['total_commission_amount'] ) ? (float) $commission_row['total_commission_amount'] : 0,
			'total_invalidated_amount'         => isset( $commission_row['total_invalidated_amount'] ) ? (float) $commission_row['total_invalidated_amount'] : 0,
			'commission_currency_count'        => isset( $commission_row['commission_currency_count'] ) ? (int) $commission_row['commission_currency_count'] : 0,
			'commission_currency_code'         => isset( $commission_row['commission_currency_code'] ) ? (string) $commission_row['commission_currency_code'] : '',
			'total_paid_amount'                => isset( $payment_row['total_paid_amount'] ) ? (float) $payment_row['total_paid_amount'] : 0,
			'total_additional_amount'          => isset( $payment_row['total_additional_amount'] ) ? (float) $payment_row['total_additional_amount'] : 0,
			'payment_currency_count'           => isset( $payment_row['payment_currency_count'] ) ? (int) $payment_row['payment_currency_count'] : 0,
			'payment_currency_code'            => isset( $payment_row['payment_currency_code'] ) ? (string) $payment_row['payment_currency_code'] : '',
		);
	}

	/**
	 * Get the overview payout status summary.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_payout_status_summary( $filters ) {
		$payment_filter = $this->build_payment_filter_sql( $filters, 'p' );
		$order_sql      = "CASE p.status WHEN 'draft' THEN 1 WHEN 'hold' THEN 2 WHEN 'processing' THEN 3 WHEN 'paid' THEN 4 WHEN 'cancelled' THEN 5 ELSE 99 END";
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name and order fragment.
		$sql = "SELECT p.status, COUNT(*) AS payment_count, COALESCE(SUM(p.net_amount), 0) AS net_total, COUNT(DISTINCT NULLIF(p.currency, '')) AS currency_count, MIN(NULLIF(p.currency, '')) AS currency_code FROM {$this->payments_table} p WHERE {$payment_filter['where_sql']} GROUP BY p.status ORDER BY {$order_sql} ASC";

		return $this->get_results( $sql, $payment_filter['params'] );
	}

	/**
	 * Get the tracking summary.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<string, mixed>
	 */
	public function get_tracking_summary( $filters ) {
		$tracking_filter  = $this->build_tracking_filter_sql( $filters, 't', true );
		$group_expression = $this->get_tracking_group_expression( 't' );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name and group expression.
		$sql = "SELECT COUNT(DISTINCT CASE WHEN t.status = 'tracked' THEN {$group_expression} ELSE NULL END) AS tracked_count, SUM(CASE WHEN t.status = 'rejected' THEN 1 ELSE 0 END) AS rejected_count, SUM(CASE WHEN t.status IN ('tracked', 'rejected') THEN 1 ELSE 0 END) AS coupon_participation_count, COUNT(DISTINCT CASE WHEN t.matched_coupon_count > 1 THEN {$group_expression} ELSE NULL END) AS multi_coupon_count, COUNT(DISTINCT CASE WHEN t.matched_affiliate_count > 1 THEN {$group_expression} ELSE NULL END) AS multi_affiliate_conflict_count FROM {$this->tracking_table} t WHERE {$tracking_filter['where_sql']}";
		$row = $this->get_row( $sql, $tracking_filter['params'] );

		return array(
			'tracked_count'                  => isset( $row['tracked_count'] ) ? (int) $row['tracked_count'] : 0,
			'rejected_count'                 => isset( $row['rejected_count'] ) ? (int) $row['rejected_count'] : 0,
			'coupon_participation_count'     => isset( $row['coupon_participation_count'] ) ? (int) $row['coupon_participation_count'] : 0,
			'multi_coupon_count'             => isset( $row['multi_coupon_count'] ) ? (int) $row['multi_coupon_count'] : 0,
			'multi_affiliate_conflict_count' => isset( $row['multi_affiliate_conflict_count'] ) ? (int) $row['multi_affiliate_conflict_count'] : 0,
		);
	}

	/**
	 * Get the tracking trend.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_tracking_trend( $filters ) {
		$tracking_filter = $this->build_tracking_filter_sql( $filters, 't', true );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name only.
		$sql = "SELECT DATE(t.created_at) AS report_date, SUM(CASE WHEN t.status = 'tracked' THEN 1 ELSE 0 END) AS tracked_count, SUM(CASE WHEN t.status = 'rejected' THEN 1 ELSE 0 END) AS rejected_count FROM {$this->tracking_table} t WHERE {$tracking_filter['where_sql']} GROUP BY DATE(t.created_at) ORDER BY DATE(t.created_at) ASC";

		return $this->get_results( $sql, $tracking_filter['params'] );
	}

	/**
	 * Get tracking rows grouped by affiliate.
	 *
	 * @param  array $filters Prepared filters.
	 * @param  int   $limit   Row limit.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_tracking_by_affiliate( $filters, $limit = 10 ) {
		$tracking_filter = $this->build_tracking_filter_sql( $filters, 't', true );
		$limit           = max( 1, absint( $limit ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names only.
		$sql      = "SELECT t.affiliate_id, a.affiliate_number, a.full_name AS affiliate_name, SUM(CASE WHEN t.status = 'tracked' THEN 1 ELSE 0 END) AS tracked_count, SUM(CASE WHEN t.status = 'rejected' THEN 1 ELSE 0 END) AS rejected_count, MAX(t.created_at) AS last_activity FROM {$this->tracking_table} t LEFT JOIN {$this->affiliates_table} a ON t.affiliate_id = a.id WHERE {$tracking_filter['where_sql']} GROUP BY t.affiliate_id, a.affiliate_number, a.full_name ORDER BY tracked_count DESC, rejected_count DESC, last_activity DESC LIMIT %d";
		$params   = $tracking_filter['params'];
		$params[] = $limit;

		return $this->get_results( $sql, $params );
	}

	/**
	 * Get tracking rejection breakdown.
	 *
	 * @param  array $filters Prepared filters.
	 * @param  int   $limit   Row limit.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_tracking_rejections( $filters, $limit = 10 ) {
		$tracking_filter = $this->build_tracking_filter_sql( $filters, 't', true );
		$limit           = max( 1, absint( $limit ) );
		$reason_sql      = "CASE WHEN t.reason_code IN ( 'multiple_affiliate_coupons', 'another_affiliate_coupon_won' ) THEN 'another_affiliate_coupon_won' ELSE t.reason_code END";
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name and reason expression.
		$sql      = "SELECT {$reason_sql} AS reason_code, COUNT(*) AS total_count FROM {$this->tracking_table} t WHERE {$tracking_filter['where_sql']} AND t.status = 'rejected' GROUP BY {$reason_sql} ORDER BY total_count DESC, reason_code ASC LIMIT %d";
		$params   = $tracking_filter['params'];
		$params[] = $limit;

		return $this->get_results( $sql, $params );
	}

	/**
	 * Get coupon performance.
	 *
	 * @param  array $filters Prepared filters.
	 * @param  int   $limit   Row limit.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_coupon_performance( $filters, $limit = 10 ) {
		$tracking_filter = $this->build_tracking_filter_sql( $filters, 't', true );
		$limit           = max( 1, absint( $limit ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name only.
		$sql      = "SELECT t.coupon_id, t.coupon_code_snapshot, COUNT(*) AS tracked_wins, MAX(t.created_at) AS last_tracked_at FROM {$this->tracking_table} t WHERE {$tracking_filter['where_sql']} AND t.status = 'tracked' GROUP BY t.coupon_id, t.coupon_code_snapshot ORDER BY tracked_wins DESC, last_tracked_at DESC LIMIT %d";
		$params   = $tracking_filter['params'];
		$params[] = $limit;

		return $this->get_results( $sql, $params );
	}

	/**
	 * Get the commission summary.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<string, mixed>
	 */
	public function get_commission_summary( $filters ) {
		$commission_filter = $this->build_commission_filter_sql( $filters, 'c' );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name only.
		$sql = "SELECT COUNT(*) AS generated_count, SUM(CASE WHEN c.status = 'approved' THEN 1 ELSE 0 END) AS approved_count, SUM(CASE WHEN c.status = 'paid' THEN 1 ELSE 0 END) AS paid_count, SUM(CASE WHEN c.status = 'invalidated' THEN 1 ELSE 0 END) AS invalidated_count, COALESCE(SUM(c.original_amount), 0) AS gross_commission, COALESCE(SUM(c.invalidated_amount), 0) AS invalidated_amount, COALESCE(SUM(CASE WHEN c.status = 'approved' THEN c.commission_amount ELSE 0 END), 0) AS net_payable, COUNT(DISTINCT NULLIF(c.currency, '')) AS currency_count, MIN(NULLIF(c.currency, '')) AS currency_code FROM {$this->commissions_table} c WHERE {$commission_filter['where_sql']}";
		$row = $this->get_row( $sql, $commission_filter['params'] );

		return array(
			'generated_count'    => isset( $row['generated_count'] ) ? (int) $row['generated_count'] : 0,
			'approved_count'     => isset( $row['approved_count'] ) ? (int) $row['approved_count'] : 0,
			'paid_count'         => isset( $row['paid_count'] ) ? (int) $row['paid_count'] : 0,
			'invalidated_count'  => isset( $row['invalidated_count'] ) ? (int) $row['invalidated_count'] : 0,
			'gross_commission'   => isset( $row['gross_commission'] ) ? (float) $row['gross_commission'] : 0,
			'invalidated_amount' => isset( $row['invalidated_amount'] ) ? (float) $row['invalidated_amount'] : 0,
			'net_payable'        => isset( $row['net_payable'] ) ? (float) $row['net_payable'] : 0,
			'currency_count'     => isset( $row['currency_count'] ) ? (int) $row['currency_count'] : 0,
			'currency_code'      => isset( $row['currency_code'] ) ? (string) $row['currency_code'] : '',
		);
	}

	/**
	 * Get the commission trend.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_commission_trend( $filters ) {
		$commission_filter = $this->build_commission_filter_sql( $filters, 'c' );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name only.
		$sql = "SELECT DATE(c.created_at) AS report_date, COALESCE(SUM(c.commission_amount), 0) AS earnings_total FROM {$this->commissions_table} c WHERE {$commission_filter['where_sql']} GROUP BY DATE(c.created_at) ORDER BY DATE(c.created_at) ASC";

		return $this->get_results( $sql, $commission_filter['params'] );
	}

	/**
	 * Get affiliate earnings summary.
	 *
	 * @param  array $filters Prepared filters.
	 * @param  int   $limit   Row limit.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_affiliate_earnings( $filters, $limit = 10 ) {
		$commission_filter = $this->build_commission_filter_sql( $filters, 'c' );
		$limit             = max( 1, absint( $limit ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names only.
		$sql      = "SELECT c.affiliate_id, a.affiliate_number, a.full_name AS affiliate_name, COALESCE(SUM(c.original_amount), 0) AS original_amount, COALESCE(SUM(c.commission_amount), 0) AS current_amount, COALESCE(SUM(c.invalidated_amount), 0) AS invalidated_amount, COALESCE(SUM(CASE WHEN c.status = 'approved' THEN c.commission_amount ELSE 0 END), 0) AS approved_amount, COALESCE(SUM(CASE WHEN c.status = 'paid' THEN c.commission_amount ELSE 0 END), 0) AS paid_amount, COUNT(DISTINCT NULLIF(c.currency, '')) AS currency_count, MIN(NULLIF(c.currency, '')) AS currency_code FROM {$this->commissions_table} c LEFT JOIN {$this->affiliates_table} a ON c.affiliate_id = a.id WHERE {$commission_filter['where_sql']} GROUP BY c.affiliate_id, a.affiliate_number, a.full_name ORDER BY current_amount DESC, approved_amount DESC LIMIT %d";
		$params   = $commission_filter['params'];
		$params[] = $limit;

		return $this->get_results( $sql, $params );
	}

	/**
	 * Get commission status breakdown.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_commission_status_breakdown( $filters ) {
		$commission_filter = $this->build_commission_filter_sql( $filters, 'c' );
		$order_sql         = "CASE c.status WHEN 'pending' THEN 1 WHEN 'approved' THEN 2 WHEN 'paid' THEN 3 WHEN 'rejected' THEN 4 WHEN 'invalidated' THEN 5 ELSE 99 END";
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name and order fragment.
		$sql = "SELECT c.status, COUNT(*) AS total_count, COALESCE(SUM(c.commission_amount), 0) AS total_amount, COUNT(DISTINCT NULLIF(c.currency, '')) AS currency_count, MIN(NULLIF(c.currency, '')) AS currency_code FROM {$this->commissions_table} c WHERE {$commission_filter['where_sql']} GROUP BY c.status ORDER BY {$order_sql} ASC";

		return $this->get_results( $sql, $commission_filter['params'] );
	}

	/**
	 * Get the payment summary.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<string, mixed>
	 */
	public function get_payment_summary( $filters ) {
		$payment_filter = $this->build_payment_filter_sql( $filters, 'p' );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name only.
		$sql                  = "SELECT SUM(CASE WHEN p.status = 'draft' THEN 1 ELSE 0 END) AS draft_count, COALESCE(SUM(CASE WHEN p.status = 'draft' THEN p.net_amount ELSE 0 END), 0) AS draft_total, SUM(CASE WHEN p.status = 'hold' THEN 1 ELSE 0 END) AS hold_count, COALESCE(SUM(CASE WHEN p.status = 'hold' THEN p.net_amount ELSE 0 END), 0) AS hold_total, SUM(CASE WHEN p.status = 'processing' THEN 1 ELSE 0 END) AS processing_count, COALESCE(SUM(CASE WHEN p.status = 'processing' THEN p.net_amount ELSE 0 END), 0) AS processing_total, SUM(CASE WHEN p.status = 'paid' THEN 1 ELSE 0 END) AS paid_count, COALESCE(SUM(CASE WHEN p.status = 'paid' THEN p.net_amount ELSE 0 END), 0) AS paid_total, SUM(CASE WHEN p.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count, COALESCE(SUM(CASE WHEN p.status = 'cancelled' THEN p.net_amount ELSE 0 END), 0) AS cancelled_total, COALESCE(SUM(p.adjustment_amount), 0) AS adjustment_total, COUNT(DISTINCT NULLIF(p.currency, '')) AS currency_count, MIN(NULLIF(p.currency, '')) AS currency_code FROM {$this->payments_table} p WHERE {$payment_filter['where_sql']}";
		$row                  = $this->get_row( $sql, $payment_filter['params'] );
		$remaining_filters    = array(
			'affiliate_id'  => isset( $filters['affiliate_id'] ) ? $filters['affiliate_id'] : 0,
			'date_from_utc' => isset( $filters['date_from_utc'] ) ? $filters['date_from_utc'] : '',
			'date_to_utc'   => isset( $filters['date_to_utc'] ) ? $filters['date_to_utc'] : '',
			'currency'      => isset( $filters['currency'] ) ? $filters['currency'] : '',
			'status'        => 'approved',
		);
		$remaining_filter_sql = $this->build_commission_filter_sql( $remaining_filters, 'c' );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names only.
		$remaining_sql = "SELECT COUNT(*) AS remaining_approved_count, COALESCE(SUM(c.commission_amount), 0) AS remaining_approved_amount, COUNT(DISTINCT NULLIF(c.currency, '')) AS currency_count, MIN(NULLIF(c.currency, '')) AS currency_code FROM {$this->commissions_table} c WHERE {$remaining_filter_sql['where_sql']} AND NOT EXISTS ( SELECT 1 FROM {$this->payment_items_table} pi INNER JOIN {$this->payments_table} ap ON pi.payment_id = ap.id WHERE pi.commission_id = c.id AND ap.status IN ('draft', 'hold', 'processing') )";
		$remaining_row = $this->get_row( $remaining_sql, $remaining_filter_sql['params'] );

		return array(
			'draft_count'               => isset( $row['draft_count'] ) ? (int) $row['draft_count'] : 0,
			'draft_total'               => isset( $row['draft_total'] ) ? (float) $row['draft_total'] : 0,
			'hold_count'                => isset( $row['hold_count'] ) ? (int) $row['hold_count'] : 0,
			'hold_total'                => isset( $row['hold_total'] ) ? (float) $row['hold_total'] : 0,
			'processing_count'          => isset( $row['processing_count'] ) ? (int) $row['processing_count'] : 0,
			'processing_total'          => isset( $row['processing_total'] ) ? (float) $row['processing_total'] : 0,
			'paid_count'                => isset( $row['paid_count'] ) ? (int) $row['paid_count'] : 0,
			'paid_total'                => isset( $row['paid_total'] ) ? (float) $row['paid_total'] : 0,
			'cancelled_count'           => isset( $row['cancelled_count'] ) ? (int) $row['cancelled_count'] : 0,
			'cancelled_total'           => isset( $row['cancelled_total'] ) ? (float) $row['cancelled_total'] : 0,
			'remaining_approved_count'  => isset( $remaining_row['remaining_approved_count'] ) ? (int) $remaining_row['remaining_approved_count'] : 0,
			'remaining_approved_amount' => isset( $remaining_row['remaining_approved_amount'] ) ? (float) $remaining_row['remaining_approved_amount'] : 0,
			'remaining_currency_count'  => isset( $remaining_row['currency_count'] ) ? (int) $remaining_row['currency_count'] : 0,
			'remaining_currency_code'   => isset( $remaining_row['currency_code'] ) ? (string) $remaining_row['currency_code'] : '',
			'adjustment_total'          => isset( $row['adjustment_total'] ) ? (float) $row['adjustment_total'] : 0,
			'currency_count'            => isset( $row['currency_count'] ) ? (int) $row['currency_count'] : 0,
			'currency_code'             => isset( $row['currency_code'] ) ? (string) $row['currency_code'] : '',
		);
	}

	/**
	 * Get the payment trend.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_payment_trend( $filters ) {
		$payment_filter = $this->build_payment_filter_sql( $filters, 'p' );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name only.
		$sql = "SELECT DATE(p.created_at) AS report_date, COALESCE(SUM(p.net_amount), 0) AS payout_total FROM {$this->payments_table} p WHERE {$payment_filter['where_sql']} GROUP BY DATE(p.created_at) ORDER BY DATE(p.created_at) ASC";

		return $this->get_results( $sql, $payment_filter['params'] );
	}

	/**
	 * Get affiliate payout summary.
	 *
	 * @param  array $filters Prepared filters.
	 * @param  int   $limit   Row limit.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_affiliate_payout_summary( $filters, $limit = 10 ) {
		$payment_filter = $this->build_payment_filter_sql( $filters, 'p' );
		$limit          = max( 1, absint( $limit ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names only.
		$sql      = "SELECT p.affiliate_id, a.affiliate_number, a.full_name AS affiliate_name, COUNT(*) AS payment_count, COALESCE(SUM(CASE WHEN p.status = 'paid' THEN p.gross_amount ELSE 0 END), 0) AS gross_paid, COALESCE(SUM(CASE WHEN p.status = 'paid' THEN p.net_amount ELSE 0 END), 0) AS net_paid, MAX(CASE WHEN p.status = 'paid' THEN p.paid_at ELSE NULL END) AS last_paid_date, COUNT(DISTINCT NULLIF(CASE WHEN p.status = 'paid' THEN p.currency ELSE '' END, '')) AS currency_count, MIN(NULLIF(CASE WHEN p.status = 'paid' THEN p.currency ELSE '' END, '')) AS currency_code FROM {$this->payments_table} p LEFT JOIN {$this->affiliates_table} a ON p.affiliate_id = a.id WHERE {$payment_filter['where_sql']} GROUP BY p.affiliate_id, a.affiliate_number, a.full_name ORDER BY net_paid DESC, payment_count DESC LIMIT %d";
		$params   = $payment_filter['params'];
		$params[] = $limit;

		return $this->get_results( $sql, $params );
	}

	/**
	 * Get payment method totals.
	 *
	 * @param  array $filters Prepared filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_payment_method_totals( $filters ) {
		$payment_filter = $this->build_payment_filter_sql( $filters, 'p' );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name only.
		$sql = "SELECT p.payment_method, COUNT(*) AS payment_count, COALESCE(SUM(p.net_amount), 0) AS total_amount, COUNT(DISTINCT NULLIF(p.currency, '')) AS currency_count, MIN(NULLIF(p.currency, '')) AS currency_code FROM {$this->payments_table} p WHERE {$payment_filter['where_sql']} GROUP BY p.payment_method ORDER BY total_amount DESC, payment_count DESC";

		return $this->get_results( $sql, $payment_filter['params'] );
	}

	/**
	 * Get recent payments.
	 *
	 * @param  array $filters Prepared filters.
	 * @param  int   $limit   Row limit.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_recent_payments( $filters, $limit = 10 ) {
		$payment_filter = $this->build_payment_filter_sql( $filters, 'p' );
		$limit          = max( 1, absint( $limit ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names only.
		$sql      = "SELECT p.id, p.payment_number, p.status, p.payment_method, p.net_amount, p.currency, p.created_at, p.paid_at, a.affiliate_number, a.full_name AS affiliate_name FROM {$this->payments_table} p LEFT JOIN {$this->affiliates_table} a ON p.affiliate_id = a.id WHERE {$payment_filter['where_sql']} ORDER BY p.created_at DESC LIMIT %d";
		$params   = $payment_filter['params'];
		$params[] = $limit;

		return $this->get_results( $sql, $params );
	}

	/**
	 * Get distinct commission currencies for report filters.
	 *
	 * @return string[]
	 */
	public function get_commission_currencies() {
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name only.
		$sql  = "SELECT DISTINCT c.currency FROM {$this->commissions_table} c WHERE c.currency <> '' ORDER BY c.currency ASC";
		$rows = $this->get_results( $sql );

		return $this->pluck_currencies( $rows );
	}

	/**
	 * Get distinct payment currencies for report filters.
	 *
	 * @return string[]
	 */
	public function get_payment_currencies() {
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name only.
		$sql  = "SELECT DISTINCT p.currency FROM {$this->payments_table} p WHERE p.currency <> '' ORDER BY p.currency ASC";
		$rows = $this->get_results( $sql );

		return $this->pluck_currencies( $rows );
	}

	/**
	 * Build tracking filters.
	 *
	 * @param  array  $filters        Prepared filters.
	 * @param  string $alias          SQL alias.
	 * @param  bool   $include_reason Whether to apply reason filtering.
	 * @return array<string, mixed>
	 */
	protected function build_tracking_filter_sql( $filters, $alias = 't', $include_reason = true ) {
		$where_parts       = array( '1=1' );
		$params            = array();
		$tracking_statuses = array_keys( NXTAF_Config::get_tracking_statuses() );
		$source_types      = array_keys( NXTAF_Config::get_tracking_source_types() );

		if ( ! empty( $filters['affiliate_id'] ) ) {
			$where_parts[] = "{$alias}.affiliate_id = %d";
			$params[]      = absint( $filters['affiliate_id'] );
		}

		if ( ! empty( $filters['date_from_utc'] ) ) {
			$where_parts[] = "{$alias}.created_at >= %s";
			$params[]      = $filters['date_from_utc'];
		}

		if ( ! empty( $filters['date_to_utc'] ) ) {
			$where_parts[] = "{$alias}.created_at <= %s";
			$params[]      = $filters['date_to_utc'];
		}

		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], $tracking_statuses, true ) ) {
			$where_parts[] = "{$alias}.status = %s";
			$params[]      = $filters['status'];
		}

		if ( ! empty( $filters['source_type'] ) && in_array( $filters['source_type'], $source_types, true ) ) {
			$where_parts[] = "{$alias}.source_type = %s";
			$params[]      = $filters['source_type'];
		}

		if ( $include_reason && ! empty( $filters['reason_codes'] ) && is_array( $filters['reason_codes'] ) ) {
			$placeholders  = implode( ', ', array_fill( 0, count( $filters['reason_codes'] ), '%s' ) );
			$where_parts[] = "{$alias}.reason_code IN ( {$placeholders} )";
			$params        = array_merge( $params, array_values( $filters['reason_codes'] ) );
		}

		return array(
			'where_sql' => implode( ' AND ', $where_parts ),
			'params'    => $params,
		);
	}

	/**
	 * Build commission filters.
	 *
	 * @param  array  $filters Prepared filters.
	 * @param  string $alias   SQL alias.
	 * @return array<string, mixed>
	 */
	protected function build_commission_filter_sql( $filters, $alias = 'c' ) {
		$where_parts         = array( '1=1' );
		$params              = array();
		$commission_statuses = array_keys( NXTAF_Config::get_commission_statuses() );

		if ( ! empty( $filters['affiliate_id'] ) ) {
			$where_parts[] = "{$alias}.affiliate_id = %d";
			$params[]      = absint( $filters['affiliate_id'] );
		}

		if ( ! empty( $filters['date_from_utc'] ) ) {
			$where_parts[] = "{$alias}.created_at >= %s";
			$params[]      = $filters['date_from_utc'];
		}

		if ( ! empty( $filters['date_to_utc'] ) ) {
			$where_parts[] = "{$alias}.created_at <= %s";
			$params[]      = $filters['date_to_utc'];
		}

		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], $commission_statuses, true ) ) {
			$where_parts[] = "{$alias}.status = %s";
			$params[]      = $filters['status'];
		}

		if ( ! empty( $filters['currency'] ) ) {
			$where_parts[] = "{$alias}.currency = %s";
			$params[]      = $filters['currency'];
		}

		return array(
			'where_sql' => implode( ' AND ', $where_parts ),
			'params'    => $params,
		);
	}

	/**
	 * Build payment filters.
	 *
	 * @param  array  $filters Prepared filters.
	 * @param  string $alias   SQL alias.
	 * @return array<string, mixed>
	 */
	protected function build_payment_filter_sql( $filters, $alias = 'p' ) {
		$where_parts = array( '1=1' );
		$params      = array();
		$statuses    = array_keys( NXTAF_Config::get_payment_statuses() );
		$methods     = array_keys( NXTAF_Config::get_payment_methods() );

		if ( ! empty( $filters['affiliate_id'] ) ) {
			$where_parts[] = "{$alias}.affiliate_id = %d";
			$params[]      = absint( $filters['affiliate_id'] );
		}

		if ( ! empty( $filters['date_from_utc'] ) ) {
			$where_parts[] = "{$alias}.created_at >= %s";
			$params[]      = $filters['date_from_utc'];
		}

		if ( ! empty( $filters['date_to_utc'] ) ) {
			$where_parts[] = "{$alias}.created_at <= %s";
			$params[]      = $filters['date_to_utc'];
		}

		if ( ! empty( $filters['payment_status'] ) && in_array( $filters['payment_status'], $statuses, true ) ) {
			$where_parts[] = "{$alias}.status = %s";
			$params[]      = $filters['payment_status'];
		}

		if ( ! empty( $filters['payment_method'] ) && in_array( $filters['payment_method'], $methods, true ) ) {
			$where_parts[] = "{$alias}.payment_method = %s";
			$params[]      = $filters['payment_method'];
		}

		if ( ! empty( $filters['currency'] ) ) {
			$where_parts[] = "{$alias}.currency = %s";
			$params[]      = $filters['currency'];
		}

		return array(
			'where_sql' => implode( ' AND ', $where_parts ),
			'params'    => $params,
		);
	}

	/**
	 * Get the tracking group expression.
	 *
	 * @param  string $alias SQL alias.
	 * @return string
	 */
	protected function get_tracking_group_expression( $alias ) {
		return "COALESCE(NULLIF({$alias}.attribution_group_key, ''), CONCAT('order-', {$alias}.order_id))";
	}

	/**
	 * Get one query row.
	 *
	 * @param  string $sql    SQL string.
	 * @param  array  $params Query parameters.
	 * @return array<string, mixed>
	 */
	protected function get_row( $sql, $params = array() ) {
		if ( ! empty( $params ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
			$sql = $this->wpdb->prepare( $sql, $params );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above when needed.
		$row = $this->wpdb->get_row( $sql, ARRAY_A );

		return is_array( $row ) ? $row : array();
	}

	/**
	 * Get query results.
	 *
	 * @param  string $sql    SQL string.
	 * @param  array  $params Query parameters.
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_results( $sql, $params = array() ) {
		if ( ! empty( $params ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
			$sql = $this->wpdb->prepare( $sql, $params );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above when needed.
		$rows = $this->wpdb->get_results( $sql, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Extract distinct currency codes from result rows.
	 *
	 * @param  array<int, array<string, mixed>> $rows Result rows.
	 * @return string[]
	 */
	protected function pluck_currencies( $rows ) {
		$currencies = array();

		foreach ( $rows as $row ) {
			$currency = isset( $row['currency'] ) ? strtoupper( trim( (string) $row['currency'] ) ) : '';

			if ( '' === $currency ) {
				continue;
			}

			$currencies[] = $currency;
		}

		return array_values( array_unique( $currencies ) );
	}
}
