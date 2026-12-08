<?php
/**
 * Payment DAO.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Payment_DAO
 */
class NXTAF_Payment_DAO {


	/**
	 * Database handle.
	 *
	 * @var wpdb
	 */
	protected $wpdb;

	/**
	 * Payments table name.
	 *
	 * @var string
	 */
	protected $table_name;

	/**
	 * Affiliates table name.
	 *
	 * @var string
	 */
	protected $affiliates_table;

	/**
	 * Payment items table name.
	 *
	 * @var string
	 */
	protected $payment_items_table;

	/**
	 * Commissions table name.
	 *
	 * @var string
	 */
	protected $commissions_table;

	/**
	 * Allowed columns and formats.
	 *
	 * @var array<string, string>
	 */
	protected $allowed_columns = array(
		'payment_number'        => '%s',
		'affiliate_id'          => '%d',
		'currency'              => '%s',
		'gross_amount'          => '%f',
		'adjustment_amount'     => '%f',
		'adjustment_reason'     => '%s',
		'hold_reason'           => '%s',
		'net_amount'            => '%f',
		'status'                => '%s',
		'payment_method'        => '%s',
		'reference_number'      => '%s',
		'notes'                 => '%s',
		'meta_json'             => '%s',
		'processed_at'          => '%s',
		'cancelled_at'          => '%s',
		'cancelled_by'          => '%d',
		'paid_at'               => '%s',
		'paid_by'               => '%d',
		'created_at'            => '%s',
		'updated_at'            => '%s',
		'gateway'               => '%s',
		'gateway_batch_id'      => '%s',
		'external_payout_id'    => '%s',
		'fee_amount'            => '%f',
		'exchange_rate'         => '%f',
		'target_currency'       => '%s',
		'carryover_amount'      => '%f',
		'reconciliation_amount' => '%f',
		'balance_direction'     => '%s',
	);

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb                = $wpdb;
		$this->table_name          = $wpdb->prefix . 'nxtaf_payments';
		$this->affiliates_table    = $wpdb->prefix . 'nxtaf_affiliates';
		$this->payment_items_table = $wpdb->prefix . 'nxtaf_payment_items';
		$this->commissions_table   = $wpdb->prefix . 'nxtaf_commissions';
	}

	/**
	 * Begin a database transaction.
	 *
	 * @return bool
	 */
	public function begin_transaction() {
     // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Transaction control is required for payout batch consistency.
		return false !== $this->wpdb->query( 'START TRANSACTION' );
	}

	/**
	 * Commit the current transaction.
	 *
	 * @return bool
	 */
	public function commit_transaction() {
     // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Transaction control is required for payout batch consistency.
		return false !== $this->wpdb->query( 'COMMIT' );
	}

	/**
	 * Roll back the current transaction.
	 *
	 * @return bool
	 */
	public function rollback_transaction() {
     // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Transaction control is required for payout batch consistency.
		return false !== $this->wpdb->query( 'ROLLBACK' );
	}

	/**
	 * Acquire an advisory payment lock.
	 *
	 * @param  string $lock_suffix Lock suffix.
	 * @param  int    $timeout     Timeout in seconds.
	 * @return string
	 */
	public function acquire_payment_lock( $lock_suffix, $timeout = 5 ) {
		$lock_suffix = sanitize_key( $lock_suffix );
		$timeout     = max( 1, absint( $timeout ) );

		if ( '' === $lock_suffix ) {
			return '';
		}

		$lock_name = 'nxtaf_payment_' . $lock_suffix;
		$prepared  = $this->wpdb->prepare(
			'SELECT GET_LOCK( %s, %d )',
			$lock_name,
			$timeout
		);
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$acquired = (int) $this->wpdb->get_var( $prepared );

		return 1 === $acquired ? $lock_name : '';
	}

	/**
	 * Release an advisory payment lock.
	 *
	 * @param  string $lock_name Lock name.
	 * @return void
	 */
	public function release_payment_lock( $lock_name ) {
		$lock_name = sanitize_text_field( $lock_name );

		if ( '' === $lock_name ) {
			return;
		}

		$prepared = $this->wpdb->prepare(
			'SELECT RELEASE_LOCK( %s )',
			$lock_name
		);
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$this->wpdb->get_var( $prepared );
	}

	/**
	 * Insert a payment row.
	 *
	 * @param  array $data Row data.
	 * @return int|false
	 */
	public function insert_payment( $data ) {
		$data = $this->filter_data( $data );

		if ( empty( $data ) ) {
			return false;
		}

		$result = $this->wpdb->insert( $this->table_name, $data, $this->get_formats( $data ) );

		if ( false === $result ) {
			return false;
		}

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Update a payment row.
	 *
	 * @param  int   $payment_id Payment ID.
	 * @param  array $data       Data to update.
	 * @return bool
	 */
	public function update_payment( $payment_id, $data ) {
		$payment_id = absint( $payment_id );
		$data       = $this->filter_data( $data );

		if ( $payment_id < 1 || empty( $data ) ) {
			return false;
		}

		$result = $this->wpdb->update(
			$this->table_name,
			$data,
			array( 'id' => $payment_id ),
			$this->get_formats( $data ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get a payment row by ID.
	 *
	 * @param  int   $payment_id Payment ID.
	 * @param  array $fields     Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_payment( $payment_id, $fields = array() ) {
		$payment_id = absint( $payment_id );

		if ( $payment_id < 1 ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE id = %d LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar payment ID.
		$prepared = $this->wpdb->prepare( $sql, $payment_id );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get a payment row by payment number.
	 *
	 * @param  string $payment_number Payment number.
	 * @param  array  $fields         Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_payment_by_number( $payment_number, $fields = array() ) {
		$payment_number = sanitize_text_field( $payment_number );

		if ( '' === $payment_number ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE payment_number = %s LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar payment number.
		$prepared = $this->wpdb->prepare( $sql, $payment_number );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get paginated payment rows for the admin list page.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_payments( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'tab'            => 'all',
				'search'         => '',
				'status'         => '',
				'payment_method' => '',
				'affiliate_id'   => 0,
				'currency'       => '',
				'date_from_utc'  => '',
				'date_to_utc'    => '',
				'paged'          => 1,
				'per_page'       => NXTAF_Config::get_payments_per_page(),
				'orderby'        => 'created_at',
				'order'          => 'DESC',
			)
		);

		$where_parts = array( '1=1' );
		$params      = array();

		if ( 'all' !== $args['tab'] && isset( NXTAF_Config::get_payment_tabs()[ $args['tab'] ] ) ) {
			$where_parts[] = 'p.status = %s';
			$params[]      = $args['tab'];
		}

		if ( '' !== $args['status'] ) {
			$where_parts[] = 'p.status = %s';
			$params[]      = $args['status'];
		}

		if ( '' !== $args['payment_method'] ) {
			$where_parts[] = 'p.payment_method = %s';
			$params[]      = $args['payment_method'];
		}

		if ( ! empty( $args['affiliate_id'] ) ) {
			$where_parts[] = 'p.affiliate_id = %d';
			$params[]      = absint( $args['affiliate_id'] );
		}

		if ( '' !== $args['currency'] ) {
			$where_parts[] = 'p.currency = %s';
			$params[]      = sanitize_text_field( (string) $args['currency'] );
		}

		if ( ! empty( $args['date_from_utc'] ) ) {
			$where_parts[] = 'p.created_at >= %s';
			$params[]      = $args['date_from_utc'];
		}

		if ( ! empty( $args['date_to_utc'] ) ) {
			$where_parts[] = 'p.created_at <= %s';
			$params[]      = $args['date_to_utc'];
		}

		if ( '' !== $args['search'] ) {
			$like          = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
			$where_parts[] = '( p.payment_number LIKE %s OR a.full_name LIKE %s OR a.affiliate_number LIKE %s OR p.reference_number LIKE %s )';
			$params[]      = $like;
			$params[]      = $like;
			$params[]      = $like;
			$params[]      = $like;
		}

		$where_sql       = implode( ' AND ', $where_parts );
		$base_joins      = " LEFT JOIN {$this->affiliates_table} a ON p.affiliate_id = a.id";
		$item_count_join = " LEFT JOIN ( SELECT pi.payment_id, COUNT( pi.id ) AS commission_count, SUM( CASE WHEN pi.invalidated_amount_snapshot > 0 THEN 1 ELSE 0 END ) AS partial_refund_count FROM {$this->payment_items_table} pi GROUP BY pi.payment_id ) item_counts ON p.id = item_counts.payment_id";
		$list_joins      = $base_joins . $item_count_join;
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table aliases and joins are internal only.
		$total_sql = "SELECT COUNT( p.id ) FROM {$this->table_name} p {$base_joins} WHERE {$where_sql}";

		if ( ! empty( $params ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
			$total_sql = $this->wpdb->prepare( $total_sql, $params );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above when placeholders exist.
		$total = (int) $this->wpdb->get_var( $total_sql );

		$allowed_orderby = array(
			'payment_number'       => 'p.payment_number',
			'created_at'           => 'p.created_at',
			'gross_amount'         => 'p.gross_amount',
			'net_amount'           => 'p.net_amount',
			'payment_method'       => 'p.payment_method',
			'status'               => 'p.status',
			'paid_at'              => 'p.paid_at',
			'updated_at'           => 'p.updated_at',
			'commission_count'     => 'item_counts.commission_count',
			'partial_refund_count' => 'item_counts.partial_refund_count',
		);
		$orderby         = isset( $allowed_orderby[ $args['orderby'] ] ) ? $allowed_orderby[ $args['orderby'] ] : 'p.created_at';
		$order           = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$paged           = max( 1, absint( $args['paged'] ) );
		$per_page        = max( 1, absint( $args['per_page'] ) );
		$offset          = ( $paged - 1 ) * $per_page;
		$list_params     = $params;
		$list_params[]   = $per_page;
		$list_params[]   = $offset;

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table aliases, joins, and ORDER BY parts are internal only.
		$list_sql = 'SELECT ' . $this->get_list_select_fields() . " FROM {$this->table_name} p {$list_joins} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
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
	 * Count payment rows by status grouping.
	 *
	 * @return array<string, int>
	 */
	public function count_payments_by_status() {
		$counts = array_fill_keys( array_keys( NXTAF_Config::get_payment_tabs() ), 0 );

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal and there are no user inputs.
		$sql = "SELECT status, COUNT(*) AS total FROM {$this->table_name} GROUP BY status";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query contains no user input.
		$rows = $this->wpdb->get_results( $sql, ARRAY_A );

		foreach ( (array) $rows as $row ) {
			$status = isset( $row['status'] ) ? sanitize_key( (string) $row['status'] ) : '';

			if ( isset( $counts[ $status ] ) ) {
				$counts[ $status ] = isset( $row['total'] ) ? (int) $row['total'] : 0;
			}
		}

		$counts['all'] = array_sum( $counts );

		return $counts;
	}

	/**
	 * Get meta JSON values for a small payment set.
	 *
	 * @param  int[] $payment_ids Payment IDs.
	 * @return array<int, string>
	 */
	public function get_payment_meta_by_ids( $payment_ids ) {
		$payment_ids = array_values( array_filter( array_map( 'absint', (array) $payment_ids ) ) );

		if ( empty( $payment_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $payment_ids ), '%d' ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and placeholders are internal only.
		$sql = "SELECT id, meta_json FROM {$this->table_name} WHERE id IN ( {$placeholders} )";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$prepared = $this->wpdb->prepare( $sql, $payment_ids );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows     = $this->wpdb->get_results( $prepared, ARRAY_A );
		$meta_map = array();

		foreach ( (array) $rows as $row ) {
			$payment_id = isset( $row['id'] ) ? absint( $row['id'] ) : 0;

			if ( $payment_id > 0 ) {
				$meta_map[ $payment_id ] = isset( $row['meta_json'] ) ? (string) $row['meta_json'] : '{}';
			}
		}

		return $meta_map;
	}

	/**
	 * Build a validated SELECT field list.
	 *
	 * @param  array $fields Requested fields.
	 * @return string
	 */
	protected function get_select_fields( $fields ) {
		if ( empty( $fields ) || ! is_array( $fields ) ) {
			return '*';
		}

		$allowed = array_merge( array( 'id' ), array_keys( $this->allowed_columns ) );
		$fields  = array_values( array_intersect( $fields, $allowed ) );

		if ( empty( $fields ) ) {
			return '*';
		}

		$fields = array_map( 'sanitize_key', $fields );

		return implode( ', ', $fields );
	}

	/**
	 * Get list-table SELECT fields.
	 *
	 * @return string
	 */
	protected function get_list_select_fields() {
		return implode(
			', ',
			array(
				'p.id',
				'p.payment_number',
				'p.affiliate_id',
				'p.currency',
				'p.gross_amount',
				'p.adjustment_amount',
				'p.net_amount',
				'p.status',
				'p.payment_method',
				'p.reference_number',
				'p.paid_at',
				'p.paid_by',
				'p.updated_at',
				'p.created_at',
				'a.full_name AS affiliate_name',
				'a.affiliate_number AS affiliate_number_label',
				'COALESCE( item_counts.commission_count, 0 ) AS commission_count',
				'COALESCE( item_counts.partial_refund_count, 0 ) AS partial_refund_count',
			)
		);
	}

	/**
	 * Filter a data array down to allowed DB columns.
	 *
	 * @param  array $data Raw data.
	 * @return array<string, mixed>
	 */
	protected function filter_data( $data ) {
		$filtered = array();

		foreach ( $this->allowed_columns as $column => $format ) {
			unset( $format );

			if ( array_key_exists( $column, $data ) ) {
				$filtered[ $column ] = $data[ $column ];
			}
		}

		return $filtered;
	}

	/**
	 * Get the format list for a subset of data.
	 *
	 * @param  array $data Data subset.
	 * @return string[]
	 */
	protected function get_formats( $data ) {
		$formats = array();

		foreach ( $data as $column => $value ) {
			unset( $value );

			if ( isset( $this->allowed_columns[ $column ] ) ) {
				$formats[] = $this->allowed_columns[ $column ];
			}
		}

		return $formats;
	}
}
