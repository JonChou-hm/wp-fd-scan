<?php
/**
 * Commission DAO.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Commission_DAO
 */
class NXTAF_Commission_DAO {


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
	protected $table_name;

	/**
	 * Affiliates table name.
	 *
	 * @var string
	 */
	protected $affiliates_table;

	/**
	 * Tracking table name.
	 *
	 * @var string
	 */
	protected $tracking_table;

	/**
	 * Payments table name.
	 *
	 * @var string
	 */
	protected $payments_table;

	/**
	 * Payment items table name.
	 *
	 * @var string
	 */
	protected $payment_items_table;

	/**
	 * Allowed columns and formats.
	 *
	 * @var array<string, string>
	 */
	protected $allowed_columns = array(
		'commission_number'    => '%s',
		'affiliate_id'         => '%d',
		'tracking_id'          => '%d',
		'order_id'             => '%d',
		'source_type'          => '%s',
		'source_value'         => '%s',
		'coupon_id'            => '%d',
		'coupon_code_snapshot' => '%s',
		'customer_id'          => '%d',
		'customer_email'       => '%s',
		'base_amount'          => '%f',
		'commission_type'      => '%s',
		'commission_rate'      => '%f',
		'original_amount'      => '%f',
		'commission_amount'    => '%f',
		'invalidated_amount'   => '%f',
		'currency'             => '%s',
		'status'               => '%s',
		'reason_code'          => '%s',
		'notes'                => '%s',
		'action_reason'        => '%s',
		'meta_json'            => '%s',
		'tracking_share_id'    => '%d',
		'allocation_mode'      => '%s',
		'allocation_percent'   => '%f',
		'approved_at'          => '%s',
		'approved_by'          => '%d',
		'paid_at'              => '%s',
		'paid_by'              => '%d',
		'invalidated_at'       => '%s',
		'created_at'           => '%s',
		'updated_at'           => '%s',
		'rule_id'              => '%d',
		'override_source'      => '%s',
		'tier_level'           => '%d',
		'parent_commission_id' => '%d',
		'recurrence_key'       => '%s',
	);

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb                = $wpdb;
		$this->table_name          = $wpdb->prefix . 'nxtaf_commissions';
		$this->affiliates_table    = $wpdb->prefix . 'nxtaf_affiliates';
		$this->tracking_table      = $wpdb->prefix . 'nxtaf_tracking';
		$this->payments_table      = $wpdb->prefix . 'nxtaf_payments';
		$this->payment_items_table = $wpdb->prefix . 'nxtaf_payment_items';
	}

	/**
	 * Insert a commission row.
	 *
	 * @param  array $data Row data.
	 * @return int|false
	 */
	public function insert_commission( $data ) {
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
	 * Update a commission row.
	 *
	 * @param  int   $commission_id Commission ID.
	 * @param  array $data          Data to update.
	 * @return bool
	 */
	public function update_commission( $commission_id, $data ) {
		$commission_id = absint( $commission_id );
		$data          = $this->filter_data( $data );

		if ( $commission_id < 1 || empty( $data ) ) {
			return false;
		}

		$result = $this->wpdb->update(
			$this->table_name,
			$data,
			array( 'id' => $commission_id ),
			$this->get_formats( $data ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get a commission row by ID.
	 *
	 * @param  int   $commission_id Commission ID.
	 * @param  array $fields        Optional field list.
	 * @return array<string, mixed>|null
	 */
	public function get_commission( $commission_id, $fields = array() ) {
		$commission_id = absint( $commission_id );

		if ( $commission_id < 1 ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE id = %d LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar commission ID.
		$prepared = $this->wpdb->prepare( $sql, $commission_id );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get a commission row by commission number.
	 *
	 * @param  string $commission_number Commission number.
	 * @param  array  $fields            Optional field list.
	 * @return array<string, mixed>|null
	 */
	public function get_commission_by_number( $commission_number, $fields = array() ) {
		$commission_number = sanitize_text_field( $commission_number );

		if ( '' === $commission_number ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE commission_number = %s LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar commission number.
		$prepared = $this->wpdb->prepare( $sql, $commission_number );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get a commission row by tracking ID.
	 *
	 * @param  int   $tracking_id Tracking ID.
	 * @param  array $fields      Optional field list.
	 * @return array<string, mixed>|null
	 */
	public function get_commission_by_tracking_id( $tracking_id, $fields = array() ) {
		$tracking_id = absint( $tracking_id );

		if ( $tracking_id < 1 ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE tracking_id = %d LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar tracking ID.
		$prepared = $this->wpdb->prepare( $sql, $tracking_id );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get commission rows by WooCommerce order ID.
	 *
	 * @param  int   $order_id Order ID.
	 * @param  array $fields   Optional field list.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_commissions_by_order_id( $order_id, $fields = array() ) {
		$order_id = absint( $order_id );

		if ( $order_id < 1 ) {
			return array();
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE order_id = %d ORDER BY id ASC";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar order ID.
		$prepared = $this->wpdb->prepare( $sql, $order_id );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $prepared, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get pending commission rows by WooCommerce order ID.
	 *
	 * @param  int   $order_id Order ID.
	 * @param  array $fields   Optional field list.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_pending_commissions_by_order_id( $order_id, $fields = array() ) {
		$order_id = absint( $order_id );

		if ( $order_id < 1 ) {
			return array();
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE order_id = %d AND status = %s ORDER BY id ASC";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$prepared = $this->wpdb->prepare( $sql, $order_id, 'pending' );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $prepared, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get a small set of commissions by ID.
	 *
	 * @param  int[] $commission_ids Commission IDs.
	 * @param  array $fields         Optional fields.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_commissions_by_ids( $commission_ids, $fields = array() ) {
		$commission_ids = array_values( array_filter( array_map( 'absint', (array) $commission_ids ) ) );

		if ( empty( $commission_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $commission_ids ), '%d' ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name, field list, and placeholder string are built from trusted values only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE id IN ( {$placeholders} ) ORDER BY id ASC";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with integer IDs only.
		$prepared = $this->wpdb->prepare( $sql, $commission_ids );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $prepared, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Determine whether a commission already exists for one tracking record.
	 *
	 * @param  int $tracking_id Tracking ID.
	 * @return bool
	 */
	public function commission_exists_for_tracking( $tracking_id ) {
		$tracking_id = absint( $tracking_id );

		if ( $tracking_id < 1 ) {
			return false;
		}

		$prepared = $this->wpdb->prepare(
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal only.
			"SELECT COUNT(*) FROM {$this->table_name} WHERE tracking_id = %d",
			$tracking_id
		);
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$total = (int) $this->wpdb->get_var( $prepared );

		return $total > 0;
	}

	/**
	 * Get decoded meta payloads for a small set of commission rows.
	 *
	 * @param  int[] $commission_ids Commission IDs.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_commission_meta_by_ids( $commission_ids ) {
		$commission_ids = array_values( array_filter( array_map( 'absint', (array) $commission_ids ) ) );

		if ( empty( $commission_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $commission_ids ), '%d' ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and placeholder string are built from trusted values only.
		$sql = "SELECT id, meta_json FROM {$this->table_name} WHERE id IN ( {$placeholders} )";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with integer IDs only.
		$prepared = $this->wpdb->prepare( $sql, $commission_ids );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $prepared, ARRAY_A );
		$meta = array();

		if ( ! is_array( $rows ) ) {
			return $meta;
		}

		foreach ( $rows as $row ) {
			$commission_id = isset( $row['id'] ) ? absint( $row['id'] ) : 0;

			if ( $commission_id < 1 ) {
				continue;
			}

			$meta[ $commission_id ] = NXTAF_Json_Helper::decode(
				isset( $row['meta_json'] ) ? (string) $row['meta_json'] : '{}',
				array()
			);
		}

		return $meta;
	}

	/**
	 * Get paginated commission rows for the admin list page.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_commissions( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'tab'           => 'all',
				'search'        => '',
				'status'        => '',
				'source_type'   => '',
				'affiliate_id'  => 0,
				'date_from_utc' => '',
				'date_to_utc'   => '',
				'reason_code'   => '',
				'paged'         => 1,
				'per_page'      => NXTAF_Config::get_commissions_per_page(),
				'orderby'       => 'created_at',
				'order'         => 'DESC',
			)
		);

		$where_parts = array( '1=1' );
		$params      = array();

		if ( 'all' !== $args['tab'] && isset( NXTAF_Config::get_commission_tabs()[ $args['tab'] ] ) ) {
			$where_parts[] = 'c.status = %s';
			$params[]      = $args['tab'];
		}

		if ( '' !== $args['status'] ) {
			$where_parts[] = 'c.status = %s';
			$params[]      = $args['status'];
		}

		if ( '' !== $args['source_type'] ) {
			$where_parts[] = 'c.source_type = %s';
			$params[]      = $args['source_type'];
		}

		if ( ! empty( $args['affiliate_id'] ) ) {
			$where_parts[] = 'c.affiliate_id = %d';
			$params[]      = absint( $args['affiliate_id'] );
		}

		if ( ! empty( $args['date_from_utc'] ) ) {
			$where_parts[] = 'c.created_at >= %s';
			$params[]      = $args['date_from_utc'];
		}

		if ( ! empty( $args['date_to_utc'] ) ) {
			$where_parts[] = 'c.created_at <= %s';
			$params[]      = $args['date_to_utc'];
		}

		if ( '' !== $args['reason_code'] ) {
			$where_parts[] = 'c.reason_code = %s';
			$params[]      = $args['reason_code'];
		}

		if ( '' !== $args['search'] ) {
			$like = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';

			if ( is_numeric( $args['search'] ) ) {
				$where_parts[] = '( c.commission_number LIKE %s OR c.order_id = %d OR t.tracking_number LIKE %s OR a.full_name LIKE %s OR a.affiliate_number LIKE %s OR c.coupon_code_snapshot LIKE %s OR c.customer_email LIKE %s )';
				$params[]      = $like;
				$params[]      = absint( $args['search'] );
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
			} else {
				$where_parts[] = '( c.commission_number LIKE %s OR t.tracking_number LIKE %s OR a.full_name LIKE %s OR a.affiliate_number LIKE %s OR c.coupon_code_snapshot LIKE %s OR c.customer_email LIKE %s )';
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
			}
		}

		$where_sql = implode( ' AND ', $where_parts );
		$joins     = " LEFT JOIN {$this->affiliates_table} a ON c.affiliate_id = a.id LEFT JOIN {$this->tracking_table} t ON c.tracking_id = t.id";
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table aliases and join are internal only.
		$total_sql = "SELECT COUNT( c.id ) FROM {$this->table_name} c {$joins} WHERE {$where_sql}";

		if ( ! empty( $params ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
			$total_sql = $this->wpdb->prepare( $total_sql, $params );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared above when placeholders exist.
		$total = (int) $this->wpdb->get_var( $total_sql );

		$allowed_orderby = array(
			'commission_number' => 'c.commission_number',
			'created_at'        => 'c.created_at',
			'order_id'          => 'c.order_id',
			'base_amount'       => 'c.base_amount',
			'commission_amount' => 'c.commission_amount',
			'status'            => 'c.status',
			'approved_at'       => 'c.approved_at',
			'paid_at'           => 'c.paid_at',
			'updated_at'        => 'c.updated_at',
		);
		$orderby         = isset( $allowed_orderby[ $args['orderby'] ] ) ? $allowed_orderby[ $args['orderby'] ] : 'c.created_at';
		$order           = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$paged           = max( 1, absint( $args['paged'] ) );
		$per_page        = max( 1, absint( $args['per_page'] ) );
		$offset          = ( $paged - 1 ) * $per_page;
		$list_params     = $params;
		$list_params[]   = $per_page;
		$list_params[]   = $offset;

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table aliases, join, and ORDER BY parts are internal only.
		$list_sql = 'SELECT ' . $this->get_list_select_fields() . " FROM {$this->table_name} c {$joins} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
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
	 * Count commission rows by status grouping.
	 *
	 * @return array<string, int>
	 */
	public function count_commissions_by_status() {
		$counts = array_fill_keys( array_keys( NXTAF_Config::get_commission_tabs() ), 0 );

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal and there are no user inputs.
		$sql = "SELECT COUNT(*) AS total_all, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS total_pending, SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS total_approved, SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS total_rejected, SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) AS total_paid, SUM(CASE WHEN status = 'invalidated' THEN 1 ELSE 0 END) AS total_invalidated FROM {$this->table_name}";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query contains only an internal table name.
		$row = $this->wpdb->get_row( $sql, ARRAY_A );
		$row = is_array( $row ) ? $row : array();

		$counts['all']         = isset( $row['total_all'] ) ? (int) $row['total_all'] : 0;
		$counts['pending']     = isset( $row['total_pending'] ) ? (int) $row['total_pending'] : 0;
		$counts['approved']    = isset( $row['total_approved'] ) ? (int) $row['total_approved'] : 0;
		$counts['rejected']    = isset( $row['total_rejected'] ) ? (int) $row['total_rejected'] : 0;
		$counts['paid']        = isset( $row['total_paid'] ) ? (int) $row['total_paid'] : 0;
		$counts['invalidated'] = isset( $row['total_invalidated'] ) ? (int) $row['total_invalidated'] : 0;

		return $counts;
	}

	/**
	 * Get paginated eligible commissions for the payment workspace.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_eligible_commissions_for_payment( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'search'        => '',
				'affiliate_id'  => 0,
				'currency'      => '',
				'date_from_utc' => '',
				'date_to_utc'   => '',
				'paged'         => 1,
				'per_page'      => NXTAF_Config::get_payment_workspace_per_page(),
				'orderby'       => 'approved_at',
				'order'         => 'DESC',
			)
		);

		$query = $this->build_eligible_for_payment_query_parts( $args );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table aliases and joins are internal only.
		$total_sql = "SELECT COUNT( c.id ) FROM {$this->table_name} c {$query['joins']} WHERE {$query['where_sql']}";

		if ( ! empty( $query['params'] ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
			$total_sql = $this->wpdb->prepare( $total_sql, $query['params'] );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above when placeholders exist.
		$total = (int) $this->wpdb->get_var( $total_sql );

		$allowed_orderby = array(
			'approved_at'        => 'c.approved_at',
			'commission_number'  => 'c.commission_number',
			'created_at'         => 'c.created_at',
			'order_id'           => 'c.order_id',
			'original_amount'    => 'c.original_amount',
			'invalidated_amount' => 'c.invalidated_amount',
			'commission_amount'  => 'c.commission_amount',
			'currency'           => 'c.currency',
		);
		$orderby         = isset( $allowed_orderby[ $args['orderby'] ] ) ? $allowed_orderby[ $args['orderby'] ] : 'c.approved_at';
		$order           = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$paged           = max( 1, absint( $args['paged'] ) );
		$per_page        = max( 1, absint( $args['per_page'] ) );
		$offset          = ( $paged - 1 ) * $per_page;
		$list_params     = $query['params'];
		$list_params[]   = $per_page;
		$list_params[]   = $offset;

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table aliases, joins, and ORDER BY parts are internal only.
		$list_sql = 'SELECT ' . $this->get_payment_workspace_select_fields() . " FROM {$this->table_name} c {$query['joins']} WHERE {$query['where_sql']} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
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
	 * Get eligible commission rows for a specific ID set.
	 *
	 * @param  int[] $commission_ids Commission IDs.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_eligible_commissions_by_ids_for_payment( $commission_ids ) {
		$commission_ids = array_values( array_filter( array_map( 'absint', (array) $commission_ids ) ) );

		if ( empty( $commission_ids ) ) {
			return array();
		}

		$query = $this->build_eligible_for_payment_query_parts(
			array(
				'commission_ids' => $commission_ids,
			)
		);
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table aliases and joins are internal only.
		$sql = 'SELECT ' . $this->get_payment_workspace_select_fields() . " FROM {$this->table_name} c {$query['joins']} WHERE {$query['where_sql']} ORDER BY c.affiliate_id ASC, c.approved_at ASC, c.id ASC";

		if ( ! empty( $query['params'] ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
			$sql = $this->wpdb->prepare( $sql, $query['params'] );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above when placeholders exist.
		$rows = $this->wpdb->get_results( $sql, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get eligible commission IDs for all rows matching the current workspace filter.
	 *
	 * @param  array $args Query arguments.
	 * @return int[]
	 */
	public function get_eligible_commission_ids_for_payment( $args ) {
		$query = $this->build_eligible_for_payment_query_parts( $args );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table aliases and joins are internal only.
		$sql = "SELECT c.id FROM {$this->table_name} c {$query['joins']} WHERE {$query['where_sql']} ORDER BY c.affiliate_id ASC, c.approved_at ASC, c.id ASC";

		if ( ! empty( $query['params'] ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
			$sql = $this->wpdb->prepare( $sql, $query['params'] );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above when placeholders exist.
		$ids = $this->wpdb->get_col( $sql );

		return array_values( array_filter( array_map( 'absint', is_array( $ids ) ? $ids : array() ) ) );
	}

	/**
	 * Get aggregate totals for a selected set of eligible commissions.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, float|int>
	 */
	public function get_eligible_commission_summary_for_payment( $args ) {
		$query = $this->build_eligible_for_payment_query_parts( $args );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table aliases and joins are internal only.
		$sql = "SELECT COUNT( c.id ) AS commission_count, SUM( CASE WHEN c.invalidated_amount > 0 THEN 1 ELSE 0 END ) AS partial_refund_count, COUNT( DISTINCT c.affiliate_id ) AS affiliate_count, COALESCE( SUM( c.original_amount ), 0 ) AS total_original_amount, COALESCE( SUM( c.invalidated_amount ), 0 ) AS total_invalidated_amount, COALESCE( SUM( c.commission_amount ), 0 ) AS total_payable_amount FROM {$this->table_name} c {$query['joins']} WHERE {$query['where_sql']}";

		if ( ! empty( $query['params'] ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
			$sql = $this->wpdb->prepare( $sql, $query['params'] );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above when placeholders exist.
		$row = $this->wpdb->get_row( $sql, ARRAY_A );
		$row = is_array( $row ) ? $row : array();

		return array(
			'commission_count'         => isset( $row['commission_count'] ) ? (int) $row['commission_count'] : 0,
			'partial_refund_count'     => isset( $row['partial_refund_count'] ) ? (int) $row['partial_refund_count'] : 0,
			'affiliate_count'          => isset( $row['affiliate_count'] ) ? (int) $row['affiliate_count'] : 0,
			'total_original_amount'    => isset( $row['total_original_amount'] ) ? (float) $row['total_original_amount'] : 0,
			'total_invalidated_amount' => isset( $row['total_invalidated_amount'] ) ? (float) $row['total_invalidated_amount'] : 0,
			'total_payable_amount'     => isset( $row['total_payable_amount'] ) ? (float) $row['total_payable_amount'] : 0,
		);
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
	 * Get the list-table SELECT field list.
	 *
	 * @return string
	 */
	protected function get_list_select_fields() {
		return implode(
			', ',
			array(
				'c.id',
				'c.commission_number',
				'c.affiliate_id',
				'c.tracking_id',
				'c.order_id',
				'c.source_type',
				'c.source_value',
				'c.coupon_id',
				'c.coupon_code_snapshot',
				'c.customer_id',
				'c.customer_email',
				'c.base_amount',
				'c.commission_type',
				'c.commission_rate',
				'c.commission_amount',
				'c.currency',
				'c.status',
				'c.reason_code',
				'c.approved_at',
				'c.paid_at',
				'c.updated_at',
				'c.created_at',
				'a.full_name AS affiliate_name',
				'a.affiliate_number AS affiliate_number_label',
				't.tracking_number AS tracking_number_label',
			)
		);
	}

	/**
	 * Get the payment workspace SELECT field list.
	 *
	 * @return string
	 */
	protected function get_payment_workspace_select_fields() {
		return implode(
			', ',
			array(
				'c.id',
				'c.commission_number',
				'c.affiliate_id',
				'c.order_id',
				'c.original_amount',
				'c.invalidated_amount',
				'c.commission_amount',
				'c.currency',
				'c.status',
				'c.coupon_code_snapshot',
				'c.customer_email',
				'c.source_type',
				'c.created_at',
				'c.approved_at',
				'a.full_name AS affiliate_name',
				'a.affiliate_number AS affiliate_number_label',
			)
		);
	}

	/**
	 * Build query parts for eligible payment-workspace commission queries.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	protected function build_eligible_for_payment_query_parts( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'search'         => '',
				'affiliate_id'   => 0,
				'currency'       => '',
				'date_from_utc'  => '',
				'date_to_utc'    => '',
				'commission_ids' => array(),
			)
		);

		$where_parts = array(
			"c.status = 'approved'",
			'c.commission_amount > 0',
			"NOT EXISTS (
				SELECT 1
				FROM {$this->payment_items_table} pi
				INNER JOIN {$this->payments_table} p ON pi.payment_id = p.id
				WHERE pi.commission_id = c.id
				AND p.status != 'cancelled'
			)",
		);
		$params      = array();

		if ( ! empty( $args['commission_ids'] ) ) {
			$commission_ids = array_values( array_filter( array_map( 'absint', (array) $args['commission_ids'] ) ) );

			if ( empty( $commission_ids ) ) {
				$where_parts[] = '1 = 0';
			} else {
				$placeholders  = implode( ', ', array_fill( 0, count( $commission_ids ), '%d' ) );
				$where_parts[] = "c.id IN ( {$placeholders} )";
				$params        = array_merge( $params, $commission_ids );
			}
		}

		if ( ! empty( $args['affiliate_id'] ) ) {
			$where_parts[] = 'c.affiliate_id = %d';
			$params[]      = absint( $args['affiliate_id'] );
		}

		if ( '' !== (string) $args['currency'] ) {
			$where_parts[] = 'c.currency = %s';
			$params[]      = sanitize_text_field( (string) $args['currency'] );
		}

		if ( ! empty( $args['date_from_utc'] ) ) {
			$where_parts[] = 'c.approved_at >= %s';
			$params[]      = $args['date_from_utc'];
		}

		if ( ! empty( $args['date_to_utc'] ) ) {
			$where_parts[] = 'c.approved_at <= %s';
			$params[]      = $args['date_to_utc'];
		}

		if ( '' !== (string) $args['search'] ) {
			$like = '%' . $this->wpdb->esc_like( (string) $args['search'] ) . '%';

			if ( is_numeric( $args['search'] ) ) {
				$where_parts[] = '( c.commission_number LIKE %s OR c.order_id = %d OR a.full_name LIKE %s OR a.affiliate_number LIKE %s OR c.coupon_code_snapshot LIKE %s OR c.customer_email LIKE %s )';
				$params[]      = $like;
				$params[]      = absint( $args['search'] );
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
			} else {
				$where_parts[] = '( c.commission_number LIKE %s OR a.full_name LIKE %s OR a.affiliate_number LIKE %s OR c.coupon_code_snapshot LIKE %s OR c.customer_email LIKE %s )';
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
			}
		}

		return array(
			'joins'     => " LEFT JOIN {$this->affiliates_table} a ON c.affiliate_id = a.id",
			'where_sql' => implode( ' AND ', $where_parts ),
			'params'    => $params,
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
	 * Get DB formats for a filtered data array.
	 *
	 * @param  array $data Filtered data.
	 * @return string[]
	 */
	protected function get_formats( $data ) {
		$formats = array();

		foreach ( array_keys( $data ) as $column ) {
			$formats[] = isset( $this->allowed_columns[ $column ] ) ? $this->allowed_columns[ $column ] : '%s';
		}

		return $formats;
	}
}
