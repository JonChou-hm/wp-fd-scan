<?php
/**
 * Tracking DAO.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Tracking_DAO
 */
class NXTAF_Tracking_DAO {


	/**
	 * Database handle.
	 *
	 * @var wpdb
	 */
	protected $wpdb;

	/**
	 * Tracking table name.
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
	 * Allowed columns and formats.
	 *
	 * @var array<string, string>
	 */
	protected $allowed_columns = array(
		'tracking_number'         => '%s',
		'affiliate_id'            => '%d',
		'source_type'             => '%s',
		'source_value'            => '%s',
		'coupon_id'               => '%d',
		'coupon_code_snapshot'    => '%s',
		'order_id'                => '%d',
		'customer_id'             => '%d',
		'customer_email'          => '%s',
		'status'                  => '%s',
		'reason_code'             => '%s',
		'matched_coupon_count'    => '%d',
		'matched_affiliate_count' => '%d',
		'attribution_mode'        => '%s',
		'is_multi_coupon'         => '%d',
		'is_multi_affiliate'      => '%d',
		'winner_count'            => '%d',
		'attribution_group_key'   => '%s',
		'notes'                   => '%s',
		'meta_json'               => '%s',
		'campaign_id'             => '%d',
		'referral_code_snapshot'  => '%s',
		'created_at'              => '%s',
		'updated_at'              => '%s',
	);

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb             = $wpdb;
		$this->table_name       = $wpdb->prefix . 'nxtaf_tracking';
		$this->affiliates_table = $wpdb->prefix . 'nxtaf_affiliates';
	}

	/**
	 * Insert a tracking row.
	 *
	 * @param  array $data Row data.
	 * @return int|false
	 */
	public function insert_tracking( $data ) {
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
	 * Update a tracking row.
	 *
	 * @param  int   $tracking_id Tracking ID.
	 * @param  array $data        Data to update.
	 * @return bool
	 */
	public function update_tracking( $tracking_id, $data ) {
		$tracking_id = absint( $tracking_id );
		$data        = $this->filter_data( $data );

		if ( $tracking_id < 1 || empty( $data ) ) {
			return false;
		}

		$result = $this->wpdb->update(
			$this->table_name,
			$data,
			array( 'id' => $tracking_id ),
			$this->get_formats( $data ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get a tracking row by ID.
	 *
	 * @param  int   $tracking_id Tracking ID.
	 * @param  array $fields      Optional field list.
	 * @return array<string, mixed>|null
	 */
	public function get_tracking( $tracking_id, $fields = array() ) {
		$tracking_id = absint( $tracking_id );

		if ( $tracking_id < 1 ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE id = %d LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar tracking ID.
		$prepared = $this->wpdb->prepare( $sql, $tracking_id );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get a tracking row by tracking number.
	 *
	 * @param  string $tracking_number Tracking number.
	 * @param  array  $fields          Optional field list.
	 * @return array<string, mixed>|null
	 */
	public function get_tracking_by_tracking_number( $tracking_number, $fields = array() ) {
		$tracking_number = sanitize_text_field( $tracking_number );

		if ( '' === $tracking_number ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE tracking_number = %s LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar tracking number.
		$prepared = $this->wpdb->prepare( $sql, $tracking_number );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get a tracking row by order/source context.
	 *
	 * @param  int    $order_id     Order ID.
	 * @param  string $source_type  Source type.
	 * @param  int    $coupon_id    Optional coupon ID.
	 * @param  int    $affiliate_id Optional affiliate ID.
	 * @param  array  $fields       Optional field list.
	 * @return array<string, mixed>|null
	 */
	public function get_tracking_by_order_source( $order_id, $source_type, $coupon_id = 0, $affiliate_id = 0, $fields = array() ) {
		$order_id     = absint( $order_id );
		$source_type  = sanitize_key( $source_type );
		$coupon_id    = absint( $coupon_id );
		$affiliate_id = absint( $affiliate_id );

		if ( $order_id < 1 || '' === $source_type ) {
			return null;
		}

		$where_parts = array(
			'order_id = %d',
			'source_type = %s',
		);
		$params      = array(
			$order_id,
			$source_type,
		);

		if ( $coupon_id > 0 ) {
			$where_parts[] = 'coupon_id = %d';
			$params[]      = $coupon_id;
		}

		if ( $affiliate_id > 0 ) {
			$where_parts[] = 'affiliate_id = %d';
			$params[]      = $affiliate_id;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE " . implode( ' AND ', $where_parts ) . ' ORDER BY id DESC LIMIT 1';
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$prepared = $this->wpdb->prepare( $sql, $params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Determine whether a tracking row already exists for one order/coupon-code/source pair.
	 *
	 * @param  int    $order_id    Order ID.
	 * @param  string $coupon_code Coupon code snapshot.
	 * @param  string $source_type Source type.
	 * @return bool
	 */
	public function tracking_exists_for_order_coupon_code( $order_id, $coupon_code, $source_type = 'coupon' ) {
		$order_id    = absint( $order_id );
		$coupon_code = sanitize_text_field( $coupon_code );
		$source_type = sanitize_key( $source_type );

		if ( $order_id < 1 || '' === $coupon_code || '' === $source_type ) {
			return false;
		}

		$prepared = $this->wpdb->prepare(
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal only.
			"SELECT COUNT(*) FROM {$this->table_name} WHERE order_id = %d AND source_type = %s AND ( coupon_code_snapshot = %s OR source_value = %s )",
			$order_id,
			$source_type,
			$coupon_code,
			$coupon_code
		);
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$total = (int) $this->wpdb->get_var( $prepared );

		return $total > 0;
	}

	/**
	 * Get decoded meta payloads for a small set of tracking rows.
	 *
	 * @param  int[] $tracking_ids Tracking IDs.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_tracking_meta_by_ids( $tracking_ids ) {
		$tracking_ids = array_values( array_filter( array_map( 'absint', (array) $tracking_ids ) ) );

		if ( empty( $tracking_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $tracking_ids ), '%d' ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and placeholder string are built from trusted values only.
		$sql = "SELECT id, meta_json FROM {$this->table_name} WHERE id IN ( {$placeholders} )";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with integer IDs only.
		$prepared = $this->wpdb->prepare( $sql, $tracking_ids );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $prepared, ARRAY_A );
		$meta = array();

		if ( ! is_array( $rows ) ) {
			return $meta;
		}

		foreach ( $rows as $row ) {
			$tracking_id = isset( $row['id'] ) ? absint( $row['id'] ) : 0;

			if ( $tracking_id < 1 ) {
				continue;
			}

			$meta[ $tracking_id ] = NXTAF_Json_Helper::decode(
				isset( $row['meta_json'] ) ? (string) $row['meta_json'] : '{}',
				array()
			);
		}

		return $meta;
	}

	/**
	 * Acquire an advisory lock for the single Free tracking outcome on one order/source pair.
	 *
	 * @param  int    $order_id    Order ID.
	 * @param  string $source_type Source type.
	 * @param  int    $timeout     Lock timeout in seconds.
	 * @return string
	 */
	public function acquire_order_tracking_lock( $order_id, $source_type = 'coupon', $timeout = 5 ) {
		$order_id    = absint( $order_id );
		$source_type = sanitize_key( $source_type );
		$timeout     = max( 0, absint( $timeout ) );

		if ( $order_id < 1 || '' === $source_type ) {
			return '';
		}

		$lock_name = $this->build_tracking_lock_name( $order_id, 0, 0, 'order_' . $source_type );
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
	 * Release a previously acquired advisory tracking lock.
	 *
	 * @param  string $lock_name Lock name.
	 * @return void
	 */
	public function release_tracking_lock( $lock_name ) {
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
	 * Get paginated tracking rows for the admin list page.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_trackings( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'tab'           => 'coupon_attributions',
				'search'        => '',
				'status'        => '',
				'source_type'   => '',
				'affiliate_id'  => 0,
				'date_from_utc' => '',
				'date_to_utc'   => '',
				'reason_code'   => '',
				'paged'         => 1,
				'per_page'      => NXTAF_Config::get_tracking_per_page(),
				'orderby'       => 'created_at',
				'order'         => 'DESC',
			)
		);

		$where_parts = array( '1=1' );
		$params      = array();

		switch ( $args['tab'] ) {
			case 'coupon_attributions':
				$where_parts[] = 't.source_type = %s';
				$where_parts[] = 't.status = %s';
				$params[]      = 'coupon';
				$params[]      = 'tracked';
				break;

			case 'rejected':
				$where_parts[] = 't.status = %s';
				$params[]      = 'rejected';
				break;
		}

		if ( '' !== $args['status'] ) {
			$where_parts[] = 't.status = %s';
			$params[]      = $args['status'];
		}

		if ( '' !== $args['source_type'] ) {
			$where_parts[] = 't.source_type = %s';
			$params[]      = $args['source_type'];
		}

		if ( ! empty( $args['affiliate_id'] ) ) {
			$where_parts[] = 't.affiliate_id = %d';
			$params[]      = absint( $args['affiliate_id'] );
		}

		if ( ! empty( $args['date_from_utc'] ) ) {
			$where_parts[] = 't.created_at >= %s';
			$params[]      = $args['date_from_utc'];
		}

		if ( ! empty( $args['date_to_utc'] ) ) {
			$where_parts[] = 't.created_at <= %s';
			$params[]      = $args['date_to_utc'];
		}

		if ( '' !== $args['reason_code'] ) {
			$where_parts[] = 't.reason_code = %s';
			$params[]      = $args['reason_code'];
		}

		if ( '' !== $args['search'] ) {
			$like = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';

			if ( is_numeric( $args['search'] ) ) {
				$where_parts[] = '( t.tracking_number LIKE %s OR t.source_value LIKE %s OR t.coupon_code_snapshot LIKE %s OR t.order_id = %d OR a.full_name LIKE %s OR a.affiliate_number LIKE %s OR t.customer_email LIKE %s OR t.reason_code LIKE %s OR t.attribution_mode LIKE %s OR t.referral_code_snapshot LIKE %s )';
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = absint( $args['search'] );
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
			} else {
				$where_parts[] = '( t.tracking_number LIKE %s OR t.source_value LIKE %s OR t.coupon_code_snapshot LIKE %s OR a.full_name LIKE %s OR a.affiliate_number LIKE %s OR t.customer_email LIKE %s OR t.reason_code LIKE %s OR t.attribution_mode LIKE %s OR t.referral_code_snapshot LIKE %s )';
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
			}
		}

		$where_sql = implode( ' AND ', $where_parts );
		$joins     = " LEFT JOIN {$this->affiliates_table} a ON t.affiliate_id = a.id";
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table aliases and join are internal only.
		$total_sql = "SELECT COUNT( t.id ) FROM {$this->table_name} t {$joins} WHERE {$where_sql}";

		if ( ! empty( $params ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
			$total_sql = $this->wpdb->prepare( $total_sql, $params );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared above when placeholders exist.
		$total = (int) $this->wpdb->get_var( $total_sql );

		$allowed_orderby = array(
			'tracking_number'      => 't.tracking_number',
			'created_at'           => 't.created_at',
			'coupon_code_snapshot' => 't.coupon_code_snapshot',
			'order_id'             => 't.order_id',
			'status'               => 't.status',
			'updated_at'           => 't.updated_at',
		);
		$orderby         = isset( $allowed_orderby[ $args['orderby'] ] ) ? $allowed_orderby[ $args['orderby'] ] : 't.created_at';
		$order           = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$paged           = max( 1, absint( $args['paged'] ) );
		$per_page        = max( 1, absint( $args['per_page'] ) );
		$offset          = ( $paged - 1 ) * $per_page;
		$list_params     = $params;
		$list_params[]   = $per_page;
		$list_params[]   = $offset;

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table aliases, join, and ORDER BY parts are internal only.
		$list_sql = 'SELECT ' . $this->get_list_select_fields() . " FROM {$this->table_name} t {$joins} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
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
	 * Count tracking rows by tab grouping.
	 *
	 * @return array<string, int>
	 */
	public function count_trackings_by_status() {
		$counts = array_fill_keys( array_keys( NXTAF_Config::get_tracking_tabs() ), 0 );

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal and there are no user inputs.
		$sql = "SELECT COUNT(*) AS total_all, SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS total_rejected, SUM(CASE WHEN source_type = 'coupon' AND status = 'tracked' THEN 1 ELSE 0 END) AS total_coupon_attributions FROM {$this->table_name}";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query contains only an internal table name.
		$row = $this->wpdb->get_row( $sql, ARRAY_A );
		$row = is_array( $row ) ? $row : array();

		$counts['all']                 = isset( $row['total_all'] ) ? (int) $row['total_all'] : 0;
		$counts['rejected']            = isset( $row['total_rejected'] ) ? (int) $row['total_rejected'] : 0;
		$counts['coupon_attributions'] = isset( $row['total_coupon_attributions'] ) ? (int) $row['total_coupon_attributions'] : 0;

		return $counts;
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
				't.id',
				't.tracking_number',
				't.affiliate_id',
				't.source_type',
				't.source_value',
				't.coupon_id',
				't.coupon_code_snapshot',
				't.order_id',
				't.customer_id',
				't.customer_email',
				't.status',
				't.reason_code',
				't.matched_coupon_count',
				't.matched_affiliate_count',
				't.attribution_mode',
				't.is_multi_coupon',
				't.is_multi_affiliate',
				't.winner_count',
				'SUBSTRING( t.notes, 1, 180 ) AS notes_preview_raw',
				't.created_at',
				't.updated_at',
				'a.full_name AS affiliate_name',
				'a.affiliate_number AS affiliate_number_label',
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

	/**
	 * Build a compact advisory lock name for one tracked coupon-attribution key.
	 *
	 * @param  int    $order_id     Order ID.
	 * @param  int    $coupon_id    Coupon ID.
	 * @param  int    $affiliate_id Affiliate ID.
	 * @param  string $source_type  Source type.
	 * @return string
	 */
	protected function build_tracking_lock_name( $order_id, $coupon_id, $affiliate_id, $source_type ) {
		$key = implode(
			':',
			array(
				absint( $order_id ),
				absint( $coupon_id ),
				absint( $affiliate_id ),
				sanitize_key( $source_type ),
			)
		);

		return 'nxtaf_trk_' . md5( $key );
	}
}
