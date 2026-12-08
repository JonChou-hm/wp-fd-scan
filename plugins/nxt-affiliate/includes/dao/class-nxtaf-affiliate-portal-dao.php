<?php
/**
 * Affiliate portal data access.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliate_Portal_DAO
 */
class NXTAF_Affiliate_Portal_DAO {


	/**
	 * Database handle.
	 *
	 * @var wpdb
	 */
	protected $wpdb;

	/**
	 * Commissions table name.
	 *
	 * @var string
	 */
	protected $commissions_table;

	/**
	 * Payments table name.
	 *
	 * @var string
	 */
	protected $payments_table;

	/**
	 * Coupon mappings table name.
	 *
	 * @var string
	 */
	protected $coupon_mappings_table;

	/**
	 * Tracking table name.
	 *
	 * @var string
	 */
	protected $tracking_table;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb                  = $wpdb;
		$this->commissions_table     = $wpdb->prefix . 'nxtaf_commissions';
		$this->payments_table        = $wpdb->prefix . 'nxtaf_payments';
		$this->coupon_mappings_table = $wpdb->prefix . 'nxtaf_coupon_mappings';
		$this->tracking_table        = $wpdb->prefix . 'nxtaf_tracking';
	}

	/**
	 * Get all real currencies used by one affiliate.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return string[]
	 */
	public function get_affiliate_currencies( $affiliate_id ) {
		$affiliate_id = absint( $affiliate_id );

		if ( $affiliate_id < 1 ) {
			return array();
		}

     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are internal and scalar values are prepared below.
		$sql = $this->wpdb->prepare(
			"SELECT currency
			FROM (
				SELECT currency
				FROM {$this->commissions_table}
				WHERE affiliate_id = %d AND currency <> ''
				UNION
				SELECT currency
				FROM {$this->payments_table}
				WHERE affiliate_id = %d AND currency <> ''
			) AS nxtaf_affiliate_currencies
			ORDER BY currency ASC",
			$affiliate_id,
			$affiliate_id
		);
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$currencies = $this->wpdb->get_col( $sql );
		$currencies = array_filter(
			array_map(
				static function ( $currency ) {
					return is_string( $currency ) ? trim( $currency ) : '';
				},
				is_array( $currencies ) ? $currencies : array()
			)
		);

		return array_values( array_unique( $currencies ) );
	}

	/**
	 * Get aggregate commission totals for one affiliate.
	 *
	 * @param  int    $affiliate_id Affiliate ID.
	 * @param  string $currency     Optional currency filter.
	 * @return array<string, float|int>
	 */
	public function get_commission_summary( $affiliate_id, $currency = '' ) {
		$affiliate_id = absint( $affiliate_id );
		$currency     = is_string( $currency ) ? trim( $currency ) : '';

		if ( $affiliate_id < 1 ) {
			return $this->get_empty_commission_summary();
		}

		$where_parts = array( 'affiliate_id = %d' );
		$params      = array( $affiliate_id );

		if ( '' !== $currency ) {
			$where_parts[] = 'currency = %s';
			$params[]      = $currency;
		}

		$where_sql = implode( ' AND ', $where_parts );
     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and WHERE parts are internal and scalar values are prepared below.
		$sql = "SELECT
			COUNT( id ) AS total_count,
			COALESCE( SUM( original_amount ), 0 ) AS original_amount_total,
			COALESCE( SUM( commission_amount ), 0 ) AS current_amount_total,
			COALESCE( SUM( invalidated_amount ), 0 ) AS invalidated_amount_total,
			COALESCE( SUM( CASE WHEN status = 'pending' THEN commission_amount ELSE 0 END ), 0 ) AS pending_amount_total,
			SUM( CASE WHEN status = 'pending' THEN 1 ELSE 0 END ) AS pending_count,
			COALESCE( SUM( CASE WHEN status = 'approved' THEN commission_amount ELSE 0 END ), 0 ) AS approved_amount_total,
			SUM( CASE WHEN status = 'approved' THEN 1 ELSE 0 END ) AS approved_count,
			COALESCE( SUM( CASE WHEN status = 'paid' THEN commission_amount ELSE 0 END ), 0 ) AS paid_amount_total,
			SUM( CASE WHEN status = 'paid' THEN 1 ELSE 0 END ) AS paid_count,
			SUM( CASE WHEN invalidated_amount > 0 THEN 1 ELSE 0 END ) AS invalidated_count
		FROM {$this->commissions_table}
		WHERE {$where_sql}";
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$sql = $this->wpdb->prepare( $sql, $params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $sql, ARRAY_A );

		return $this->normalize_commission_summary_row( is_array( $row ) ? $row : array() );
	}

	/**
	 * Get recent commission rows for one affiliate.
	 *
	 * @param  int    $affiliate_id Affiliate ID.
	 * @param  int    $limit        Result limit.
	 * @param  string $currency     Optional currency filter.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_recent_commissions_by_affiliate( $affiliate_id, $limit = 5, $currency = '' ) {
		$affiliate_id = absint( $affiliate_id );
		$limit        = max( 1, absint( $limit ) );
		$currency     = is_string( $currency ) ? trim( $currency ) : '';

		if ( $affiliate_id < 1 ) {
			return array();
		}

		$where_parts = array( 'affiliate_id = %d' );
		$params      = array( $affiliate_id );

		if ( '' !== $currency ) {
			$where_parts[] = 'currency = %s';
			$params[]      = $currency;
		}

		$params[]  = $limit;
		$where_sql = implode( ' AND ', $where_parts );
     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and WHERE parts are internal and scalar values are prepared below.
		$sql = "SELECT id, commission_number, order_id, coupon_code_snapshot, original_amount, commission_amount, invalidated_amount, currency, status, created_at, approved_at, paid_at, updated_at
		FROM {$this->commissions_table}
		WHERE {$where_sql}
		ORDER BY created_at DESC, id DESC
		LIMIT %d";
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$sql = $this->wpdb->prepare( $sql, $params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $sql, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get paginated commission rows for one affiliate.
	 *
	 * @param  int   $affiliate_id Affiliate ID.
	 * @param  array $args         Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_commissions_by_affiliate( $affiliate_id, $args ) {
		$affiliate_id = absint( $affiliate_id );
		$args         = wp_parse_args(
			$args,
			array(
				'status'   => 'all',
				'currency' => '',
				'paged'    => 1,
				'per_page' => 10,
			)
		);

		if ( $affiliate_id < 1 ) {
			return array(
				'items'    => array(),
				'total'    => 0,
				'paged'    => 1,
				'per_page' => max( 1, absint( $args['per_page'] ) ),
				'pages'    => 0,
			);
		}

		$where_parts = array( 'affiliate_id = %d' );
		$params      = array( $affiliate_id );

		if ( 'all' !== $args['status'] && isset( NXTAF_Config::get_commission_tabs()[ $args['status'] ] ) ) {
			$where_parts[] = 'status = %s';
			$params[]      = $args['status'];
		}

		if ( ! empty( $args['currency'] ) ) {
			$where_parts[] = 'currency = %s';
			$params[]      = $args['currency'];
		}

		$where_sql = implode( ' AND ', $where_parts );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and WHERE parts are internal only.
		$total_sql = "SELECT COUNT( id ) FROM {$this->commissions_table} WHERE {$where_sql}";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$total_sql = $this->wpdb->prepare( $total_sql, $params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$total = (int) $this->wpdb->get_var( $total_sql );

		$paged         = max( 1, absint( $args['paged'] ) );
		$per_page      = max( 1, absint( $args['per_page'] ) );
		$offset        = ( $paged - 1 ) * $per_page;
		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and WHERE parts are internal only.
		$list_sql = "SELECT id, commission_number, order_id, coupon_code_snapshot, original_amount, commission_amount, invalidated_amount, currency, status, created_at, approved_at, paid_at, updated_at FROM {$this->commissions_table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$list_sql = $this->wpdb->prepare( $list_sql, $list_params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$items = $this->wpdb->get_results( $list_sql, ARRAY_A );

		return array(
			'items'    => is_array( $items ) ? $items : array(),
			'total'    => $total,
			'paged'    => $paged,
			'per_page' => $per_page,
			'pages'    => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Get aggregate payment totals for one affiliate.
	 *
	 * @param  int    $affiliate_id Affiliate ID.
	 * @param  string $currency     Optional currency filter.
	 * @return array<string, float|int|string>
	 */
	public function get_payment_summary( $affiliate_id, $currency = '' ) {
		$affiliate_id = absint( $affiliate_id );
		$currency     = is_string( $currency ) ? trim( $currency ) : '';

		if ( $affiliate_id < 1 ) {
			return $this->get_empty_payment_summary();
		}

		$where_parts = array( 'affiliate_id = %d' );
		$params      = array( $affiliate_id );

		if ( '' !== $currency ) {
			$where_parts[] = 'currency = %s';
			$params[]      = $currency;
		}

		$where_sql = implode( ' AND ', $where_parts );
     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and WHERE parts are internal and scalar values are prepared below.
		$sql = "SELECT
			COALESCE( SUM( CASE WHEN status = 'draft' THEN net_amount ELSE 0 END ), 0 ) AS draft_amount_total,
			SUM( CASE WHEN status = 'draft' THEN 1 ELSE 0 END ) AS draft_count,
			COALESCE( SUM( CASE WHEN status = 'hold' THEN net_amount ELSE 0 END ), 0 ) AS hold_amount_total,
			SUM( CASE WHEN status = 'hold' THEN 1 ELSE 0 END ) AS hold_count,
			COALESCE( SUM( CASE WHEN status = 'processing' THEN net_amount ELSE 0 END ), 0 ) AS processing_amount_total,
			SUM( CASE WHEN status = 'processing' THEN 1 ELSE 0 END ) AS processing_count,
			COALESCE( SUM( CASE WHEN status = 'paid' THEN net_amount ELSE 0 END ), 0 ) AS paid_amount_total,
			SUM( CASE WHEN status = 'paid' THEN 1 ELSE 0 END ) AS paid_count,
			COALESCE( SUM( CASE WHEN status = 'cancelled' THEN net_amount ELSE 0 END ), 0 ) AS cancelled_amount_total,
			SUM( CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END ) AS cancelled_count,
			MAX( CASE WHEN status = 'paid' THEN paid_at ELSE NULL END ) AS last_paid_at
		FROM {$this->payments_table}
		WHERE {$where_sql}";
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$sql = $this->wpdb->prepare( $sql, $params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $sql, ARRAY_A );

		return $this->normalize_payment_summary_row( is_array( $row ) ? $row : array() );
	}

	/**
	 * Get recent payment rows for one affiliate.
	 *
	 * @param  int    $affiliate_id Affiliate ID.
	 * @param  int    $limit        Result limit.
	 * @param  string $currency     Optional currency filter.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_recent_payments_by_affiliate( $affiliate_id, $limit = 5, $currency = '' ) {
		$affiliate_id = absint( $affiliate_id );
		$limit        = max( 1, absint( $limit ) );
		$currency     = is_string( $currency ) ? trim( $currency ) : '';

		if ( $affiliate_id < 1 ) {
			return array();
		}

		$where_parts = array( 'affiliate_id = %d' );
		$params      = array( $affiliate_id );

		if ( '' !== $currency ) {
			$where_parts[] = 'currency = %s';
			$params[]      = $currency;
		}

		$params[]  = $limit;
		$where_sql = implode( ' AND ', $where_parts );
     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and WHERE parts are internal and scalar values are prepared below.
		$sql = "SELECT id, payment_number, currency, gross_amount, adjustment_amount, net_amount, status, payment_method, reference_number, paid_at, created_at, updated_at
		FROM {$this->payments_table}
		WHERE {$where_sql}
		ORDER BY created_at DESC, id DESC
		LIMIT %d";
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$sql = $this->wpdb->prepare( $sql, $params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $sql, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get paginated payment rows for one affiliate.
	 *
	 * @param  int   $affiliate_id Affiliate ID.
	 * @param  array $args         Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_payments_by_affiliate( $affiliate_id, $args ) {
		$affiliate_id = absint( $affiliate_id );
		$args         = wp_parse_args(
			$args,
			array(
				'status'        => 'all',
				'currency'      => '',
				'exclude_draft' => false,
				'paged'         => 1,
				'per_page'      => 10,
			)
		);

		if ( $affiliate_id < 1 ) {
			return array(
				'items'    => array(),
				'total'    => 0,
				'paged'    => 1,
				'per_page' => max( 1, absint( $args['per_page'] ) ),
				'pages'    => 0,
			);
		}

		$where_parts = array( 'affiliate_id = %d' );
		$params      = array( $affiliate_id );

		if ( 'all' !== $args['status'] && isset( NXTAF_Config::get_payment_tabs()[ $args['status'] ] ) ) {
			$where_parts[] = 'status = %s';
			$params[]      = $args['status'];
		}

		if ( ! empty( $args['exclude_draft'] ) ) {
			$where_parts[] = 'status <> %s';
			$params[]      = 'draft';
		}

		if ( ! empty( $args['currency'] ) ) {
			$where_parts[] = 'currency = %s';
			$params[]      = $args['currency'];
		}

		$where_sql = implode( ' AND ', $where_parts );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and WHERE parts are internal only.
		$total_sql = "SELECT COUNT( id ) FROM {$this->payments_table} WHERE {$where_sql}";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$total_sql = $this->wpdb->prepare( $total_sql, $params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$total = (int) $this->wpdb->get_var( $total_sql );

		$paged         = max( 1, absint( $args['paged'] ) );
		$per_page      = max( 1, absint( $args['per_page'] ) );
		$offset        = ( $paged - 1 ) * $per_page;
		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and WHERE parts are internal only.
		$list_sql = "SELECT id, payment_number, currency, gross_amount, adjustment_amount, net_amount, status, payment_method, reference_number, paid_at, created_at, updated_at FROM {$this->payments_table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$list_sql = $this->wpdb->prepare( $list_sql, $list_params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$items = $this->wpdb->get_results( $list_sql, ARRAY_A );

		return array(
			'items'    => is_array( $items ) ? $items : array(),
			'total'    => $total,
			'paged'    => $paged,
			'per_page' => $per_page,
			'pages'    => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Count active coupon mappings for one affiliate.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return int
	 */
	public function get_active_coupon_count( $affiliate_id ) {
		$affiliate_id = absint( $affiliate_id );

		if ( $affiliate_id < 1 ) {
			return 0;
		}

     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal and scalar values are prepared below.
		$sql = $this->wpdb->prepare(
			"SELECT COUNT( id ) FROM {$this->coupon_mappings_table} WHERE affiliate_id = %d AND mapping_status = %s",
			$affiliate_id,
			'active'
		);
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		return (int) $this->wpdb->get_var( $sql );
	}

	/**
	 * Get coupon performance aggregates for a page of mapped coupons.
	 *
	 * @param  int    $affiliate_id Affiliate ID.
	 * @param  int[]  $coupon_ids   Coupon IDs.
	 * @param  string $currency     Optional currency filter for commission-based metrics.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_coupon_performance_by_coupon_ids( $affiliate_id, $coupon_ids, $currency = '' ) {
		$affiliate_id = absint( $affiliate_id );
		$coupon_ids   = array_values( array_filter( array_map( 'absint', (array) $coupon_ids ) ) );
		$currency     = is_string( $currency ) ? trim( $currency ) : '';

		if ( $affiliate_id < 1 || empty( $coupon_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $coupon_ids ), '%d' ) );
		$params       = array_merge( array( $affiliate_id ), $coupon_ids );
		$tracked_map  = $this->run_coupon_metric_query(
			"SELECT coupon_id, COUNT( id ) AS tracked_count, MAX( created_at ) AS last_activity_at
			FROM {$this->tracking_table}
			WHERE affiliate_id = %d AND status = 'tracked' AND coupon_id IN ( {$placeholders} )
			GROUP BY coupon_id",
			$params
		);
		$current_sql  = "SELECT coupon_id, COALESCE( SUM( commission_amount ), 0 ) AS current_amount_total, MAX( updated_at ) AS last_activity_at
		FROM {$this->commissions_table}
		WHERE affiliate_id = %d AND status IN ( 'pending', 'approved' ) AND coupon_id IN ( {$placeholders} )";
		$paid_sql     = "SELECT coupon_id, COALESCE( SUM( commission_amount ), 0 ) AS paid_amount_total, MAX( paid_at ) AS last_activity_at
		FROM {$this->commissions_table}
		WHERE affiliate_id = %d AND status = 'paid' AND coupon_id IN ( {$placeholders} )";

		if ( '' !== $currency ) {
			$current_sql .= ' AND currency = %s';
			$paid_sql    .= ' AND currency = %s';
		}

		$current_sql .= ' GROUP BY coupon_id';
		$paid_sql    .= ' GROUP BY coupon_id';
		$current_map  = $this->run_coupon_metric_query(
			$current_sql,
			'' !== $currency ? array_merge( $params, array( $currency ) ) : $params
		);
		$paid_map     = $this->run_coupon_metric_query(
			$paid_sql,
			'' !== $currency ? array_merge( $params, array( $currency ) ) : $params
		);
		$metrics      = array();

		foreach ( $coupon_ids as $coupon_id ) {
			$tracked_last = isset( $tracked_map[ $coupon_id ]['last_activity_at'] ) ? (string) $tracked_map[ $coupon_id ]['last_activity_at'] : '';
			$current_last = isset( $current_map[ $coupon_id ]['last_activity_at'] ) ? (string) $current_map[ $coupon_id ]['last_activity_at'] : '';
			$paid_last    = isset( $paid_map[ $coupon_id ]['last_activity_at'] ) ? (string) $paid_map[ $coupon_id ]['last_activity_at'] : '';

			$metrics[ $coupon_id ] = array(
				'tracked_count'        => isset( $tracked_map[ $coupon_id ]['tracked_count'] ) ? (int) $tracked_map[ $coupon_id ]['tracked_count'] : 0,
				'current_amount_total' => isset( $current_map[ $coupon_id ]['current_amount_total'] ) ? (float) $current_map[ $coupon_id ]['current_amount_total'] : 0,
				'paid_amount_total'    => isset( $paid_map[ $coupon_id ]['paid_amount_total'] ) ? (float) $paid_map[ $coupon_id ]['paid_amount_total'] : 0,
				'last_activity_at'     => $this->get_latest_datetime( array( $tracked_last, $current_last, $paid_last ) ),
			);
		}

		return $metrics;
	}

	/**
	 * Run a coupon metric query and key rows by coupon ID.
	 *
	 * @param  string $sql    SQL statement with placeholders.
	 * @param  array  $params Prepared statement parameters.
	 * @return array<int, array<string, mixed>>
	 */
	protected function run_coupon_metric_query( $sql, $params ) {
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$prepared = $this->wpdb->prepare( $sql, $params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows    = $this->wpdb->get_results( $prepared, ARRAY_A );
		$indexed = array();

		foreach ( (array) $rows as $row ) {
			$coupon_id = isset( $row['coupon_id'] ) ? absint( $row['coupon_id'] ) : 0;

			if ( $coupon_id > 0 ) {
				$indexed[ $coupon_id ] = $row;
			}
		}

		return $indexed;
	}

	/**
	 * Get the latest non-empty datetime value from a list.
	 *
	 * @param  string[] $datetimes Datetime values.
	 * @return string
	 */
	protected function get_latest_datetime( $datetimes ) {
		$latest = '';

		foreach ( (array) $datetimes as $datetime ) {
			$datetime = is_string( $datetime ) ? trim( $datetime ) : '';

			if ( '' === $datetime ) {
				continue;
			}

			if ( '' === $latest || $datetime > $latest ) {
				$latest = $datetime;
			}
		}

		return $latest;
	}

	/**
	 * Normalize a commission summary row.
	 *
	 * @param  array $row Raw row.
	 * @return array<string, float|int>
	 */
	protected function normalize_commission_summary_row( $row ) {
		$defaults = $this->get_empty_commission_summary();

		foreach ( $defaults as $key => $value ) {
			$defaults[ $key ] = is_int( $value )
			? isset( $row[ $key ] ) ? (int) $row[ $key ] : 0
			: ( isset( $row[ $key ] ) ? (float) $row[ $key ] : 0 );
		}

		return $defaults;
	}

	/**
	 * Normalize a payment summary row.
	 *
	 * @param  array $row Raw row.
	 * @return array<string, float|int|string>
	 */
	protected function normalize_payment_summary_row( $row ) {
		$defaults = $this->get_empty_payment_summary();

		foreach ( $defaults as $key => $value ) {
			if ( 'last_paid_at' === $key ) {
				$defaults[ $key ] = isset( $row[ $key ] ) ? (string) $row[ $key ] : '';
				continue;
			}

			$defaults[ $key ] = is_int( $value )
			? isset( $row[ $key ] ) ? (int) $row[ $key ] : 0
			: ( isset( $row[ $key ] ) ? (float) $row[ $key ] : 0 );
		}

		return $defaults;
	}

	/**
	 * Get an empty commission summary structure.
	 *
	 * @return array<string, float|int>
	 */
	protected function get_empty_commission_summary() {
		return array(
			'total_count'              => 0,
			'original_amount_total'    => 0.0,
			'current_amount_total'     => 0.0,
			'invalidated_amount_total' => 0.0,
			'pending_amount_total'     => 0.0,
			'pending_count'            => 0,
			'approved_amount_total'    => 0.0,
			'approved_count'           => 0,
			'paid_amount_total'        => 0.0,
			'paid_count'               => 0,
			'invalidated_count'        => 0,
		);
	}

	/**
	 * Get an empty payment summary structure.
	 *
	 * @return array<string, float|int|string>
	 */
	protected function get_empty_payment_summary() {
		return array(
			'draft_amount_total'      => 0.0,
			'draft_count'             => 0,
			'hold_amount_total'       => 0.0,
			'hold_count'              => 0,
			'processing_amount_total' => 0.0,
			'processing_count'        => 0,
			'paid_amount_total'       => 0.0,
			'paid_count'              => 0,
			'cancelled_amount_total'  => 0.0,
			'cancelled_count'         => 0,
			'last_paid_at'            => '',
		);
	}
}
