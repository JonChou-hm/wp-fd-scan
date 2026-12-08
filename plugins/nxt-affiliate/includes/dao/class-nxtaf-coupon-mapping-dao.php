<?php
/**
 * Coupon mapping DAO.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Coupon_Mapping_DAO
 */
class NXTAF_Coupon_Mapping_DAO {


	/**
	 * Database handle.
	 *
	 * @var wpdb
	 */
	protected $wpdb;

	/**
	 * Coupon mappings table name.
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
		'mapping_number'           => '%s',
		'affiliate_id'             => '%d',
		'coupon_id'                => '%d',
		'coupon_code_snapshot'     => '%s',
		'mapping_status'           => '%s',
		'coupon_status_snapshot'   => '%s',
		'notes'                    => '%s',
		'meta_json'                => '%s',
		'valid_from'               => '%s',
		'valid_to'                 => '%s',
		'last_synced_at'           => '%s',
		'created_by'               => '%d',
		'updated_by'               => '%d',
		'priority'                 => '%d',
		'auto_generated'           => '%d',
		'template_id'              => '%d',
		'override_commission_json' => '%s',
		'product_scope_json'       => '%s',
		'created_at'               => '%s',
		'updated_at'               => '%s',
	);

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb             = $wpdb;
		$this->table_name       = $wpdb->prefix . 'nxtaf_coupon_mappings';
		$this->affiliates_table = $wpdb->prefix . 'nxtaf_affiliates';
	}

	/**
	 * Insert a coupon mapping.
	 *
	 * @param  array $data Row data.
	 * @return int|false
	 */
	public function insert_mapping( $data ) {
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
	 * Update a coupon mapping.
	 *
	 * @param  int   $mapping_id Mapping ID.
	 * @param  array $data       Data to update.
	 * @return bool
	 */
	public function update_mapping( $mapping_id, $data ) {
		$mapping_id = absint( $mapping_id );
		$data       = $this->filter_data( $data );

		if ( $mapping_id < 1 || empty( $data ) ) {
			return false;
		}

		$result = $this->wpdb->update(
			$this->table_name,
			$data,
			array( 'id' => $mapping_id ),
			$this->get_formats( $data ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get a mapping by internal ID.
	 *
	 * @param  int   $mapping_id Mapping ID.
	 * @param  array $fields     Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_mapping( $mapping_id, $fields = array() ) {
		$mapping_id = absint( $mapping_id );

		if ( $mapping_id < 1 ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and select fields are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE id = %d LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar mapping ID.
		$prepared = $this->wpdb->prepare( $sql, $mapping_id );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get a mapping by coupon ID.
	 *
	 * @param  int   $coupon_id Coupon ID.
	 * @param  array $fields    Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_mapping_by_coupon_id( $coupon_id, $fields = array() ) {
		$coupon_id = absint( $coupon_id );

		if ( $coupon_id < 1 ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and select fields are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE coupon_id = %d LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar coupon ID.
		$prepared = $this->wpdb->prepare( $sql, $coupon_id );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get a mapping by stored coupon code snapshot.
	 *
	 * @param  string $coupon_code Coupon code.
	 * @param  array  $fields      Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_mapping_by_coupon_code( $coupon_code, $fields = array() ) {
		$coupon_code = sanitize_text_field( $coupon_code );

		if ( function_exists( 'wc_format_coupon_code' ) ) {
			$coupon_code = (string) wc_format_coupon_code( $coupon_code );
		}

		$coupon_code = strtolower( $coupon_code );

		if ( '' === $coupon_code ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and select fields are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE LOWER(coupon_code_snapshot) = %s LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar coupon code.
		$prepared = $this->wpdb->prepare( $sql, $coupon_code );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Determine whether a mapping exists for a coupon ID.
	 *
	 * @param  int $coupon_id  Coupon ID.
	 * @param  int $exclude_id Mapping ID to exclude.
	 * @return bool
	 */
	public function mapping_exists_for_coupon( $coupon_id, $exclude_id = 0 ) {
		$coupon_id  = absint( $coupon_id );
		$exclude_id = absint( $exclude_id );
		$where_sql  = 'coupon_id = %d';
		$query_args = array( $coupon_id );

		if ( $coupon_id < 1 ) {
			return false;
		}

		if ( $exclude_id > 0 ) {
			$where_sql   .= ' AND id != %d';
			$query_args[] = $exclude_id;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and WHERE clause are internal only.
		$sql = "SELECT COUNT(*) FROM {$this->table_name} WHERE {$where_sql}";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$prepared = $this->wpdb->prepare( $sql, $query_args );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$total = (int) $this->wpdb->get_var( $prepared );

		return $total > 0;
	}

	/**
	 * Get paginated coupon mappings for the admin list page.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_mappings( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'tab'            => 'all',
				'search'         => '',
				'mapping_status' => '',
				'coupon_status'  => '',
				'affiliate_id'   => 0,
				'date_from'      => '',
				'date_to'        => '',
				'date_from_utc'  => '',
				'date_to_utc'    => '',
				'discount_type'  => '',
				'expiry_state'   => '',
				'paged'          => 1,
				'per_page'       => NXTAF_Config::get_coupons_per_page(),
				'orderby'        => 'created_at',
				'order'          => 'DESC',
			)
		);

		$where_parts = array( '1=1' );
		$params      = array();
		$joins       = $this->get_mapping_list_joins();
		$current_utc = time();

		switch ( $args['tab'] ) {
			case 'active':
			case 'inactive':
				$where_parts[] = 'm.mapping_status = %s';
				$params[]      = $args['tab'];
				break;

			case 'expired':
				$where_parts[] = '( m.mapping_status = %s OR m.coupon_status_snapshot = %s )';
				$params[]      = 'expired';
				$params[]      = 'expired';
				break;

			case 'orphaned':
				$where_parts[] = '( m.mapping_status = %s OR m.coupon_status_snapshot = %s )';
				$params[]      = 'orphaned';
				$params[]      = 'deleted';
				break;
		}

		if ( ! empty( $args['mapping_status'] ) && isset( NXTAF_Config::get_coupon_mapping_statuses()[ $args['mapping_status'] ] ) ) {
			$where_parts[] = 'm.mapping_status = %s';
			$params[]      = $args['mapping_status'];
		}

		if ( ! empty( $args['coupon_status'] ) && isset( NXTAF_Config::get_coupon_status_snapshots()[ $args['coupon_status'] ] ) ) {
			$where_parts[] = 'm.coupon_status_snapshot = %s';
			$params[]      = $args['coupon_status'];
		}

		if ( ! empty( $args['affiliate_id'] ) ) {
			$where_parts[] = 'm.affiliate_id = %d';
			$params[]      = absint( $args['affiliate_id'] );
		}

		if ( ! empty( $args['date_from_utc'] ) ) {
			$where_parts[] = 'm.created_at >= %s';
			$params[]      = $args['date_from_utc'];
		}

		if ( ! empty( $args['date_to_utc'] ) ) {
			$where_parts[] = 'm.created_at <= %s';
			$params[]      = $args['date_to_utc'];
		}

		if ( '' !== $args['discount_type'] ) {
			$where_parts[] = 'pm_discount.meta_value = %s';
			$params[]      = $args['discount_type'];
		}

		switch ( $args['expiry_state'] ) {
			case 'expired':
				$where_parts[] = 'pm_expiry.meta_value IS NOT NULL AND pm_expiry.meta_value != "" AND CAST( pm_expiry.meta_value AS UNSIGNED ) > 0 AND CAST( pm_expiry.meta_value AS UNSIGNED ) < %d';
				$params[]      = $current_utc;
				break;

			case 'not_expired':
				$where_parts[] = 'pm_expiry.meta_value IS NOT NULL AND pm_expiry.meta_value != "" AND CAST( pm_expiry.meta_value AS UNSIGNED ) >= %d';
				$params[]      = $current_utc;
				break;

			case 'no_expiry':
				$where_parts[] = '( pm_expiry.meta_value IS NULL OR pm_expiry.meta_value = "" OR CAST( pm_expiry.meta_value AS UNSIGNED ) = 0 )';
				break;
		}

		if ( '' !== $args['search'] ) {
			$like = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';

			if ( is_numeric( $args['search'] ) ) {
				$where_parts[] = '( m.coupon_code_snapshot LIKE %s OR m.mapping_number LIKE %s OR a.full_name LIKE %s OR a.affiliate_number LIKE %s OR m.coupon_id = %d )';
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = absint( $args['search'] );
			} else {
				$where_parts[] = '( m.coupon_code_snapshot LIKE %s OR m.mapping_number LIKE %s OR a.full_name LIKE %s OR a.affiliate_number LIKE %s )';
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
				$params[]      = $like;
			}
		}

		$where_sql = implode( ' AND ', $where_parts );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table aliases and joins are internal only.
		$total_sql = "SELECT COUNT( DISTINCT m.id ) FROM {$this->table_name} m {$joins} WHERE {$where_sql}";

		if ( ! empty( $params ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Dynamic query is prepared here.
			$total_sql = $this->wpdb->prepare( $total_sql, $params );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared above when placeholders exist.
		$total = (int) $this->wpdb->get_var( $total_sql );

		$allowed_orderby = array(
			'mapping_number'         => 'm.mapping_number',
			'coupon_code_snapshot'   => 'm.coupon_code_snapshot',
			'coupon_id'              => 'm.coupon_id',
			'mapping_status'         => 'm.mapping_status',
			'coupon_status_snapshot' => 'm.coupon_status_snapshot',
			'created_at'             => 'm.created_at',
			'updated_at'             => 'm.updated_at',
			'last_synced_at'         => 'm.last_synced_at',
		);
		$orderby         = isset( $allowed_orderby[ $args['orderby'] ] ) ? $allowed_orderby[ $args['orderby'] ] : 'm.created_at';
		$order           = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$paged           = max( 1, absint( $args['paged'] ) );
		$per_page        = max( 1, absint( $args['per_page'] ) );
		$offset          = ( $paged - 1 ) * $per_page;
		$list_params     = $params;
		$list_params[]   = $per_page;
		$list_params[]   = $offset;

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table aliases, joins, fields, and ORDER BY parts are internal only.
		$list_sql = 'SELECT DISTINCT ' . $this->get_list_select_fields() . " FROM {$this->table_name} m {$joins} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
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
	 * Count mappings by tab status.
	 *
	 * @return array<string, int>
	 */
	public function count_mappings_by_status() {
		$counts = array_fill_keys( array_keys( NXTAF_Config::get_coupon_tabs() ), 0 );

     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal and there are no user inputs.
		$status_rows = $this->wpdb->get_results(
			"SELECT mapping_status, COUNT(*) AS total FROM {$this->table_name} GROUP BY mapping_status",
			ARRAY_A
		);
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( is_array( $status_rows ) ) {
			foreach ( $status_rows as $row ) {
				$status = isset( $row['mapping_status'] ) ? $row['mapping_status'] : '';
				$total  = isset( $row['total'] ) ? (int) $row['total'] : 0;

				if ( isset( $counts[ $status ] ) ) {
					$counts[ $status ] = $total;
				}
			}
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal and there are no user inputs.
		$aggregate_sql = "SELECT COUNT(*) AS total_all, SUM(CASE WHEN mapping_status = 'expired' OR coupon_status_snapshot = 'expired' THEN 1 ELSE 0 END) AS total_expired, SUM(CASE WHEN mapping_status = 'orphaned' OR coupon_status_snapshot = 'deleted' THEN 1 ELSE 0 END) AS total_orphaned FROM {$this->table_name}";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query contains only an internal table name.
		$aggregate_row = $this->wpdb->get_row( $aggregate_sql, ARRAY_A );
		$aggregate_row = is_array( $aggregate_row ) ? $aggregate_row : array();

		$counts['all']      = isset( $aggregate_row['total_all'] ) ? (int) $aggregate_row['total_all'] : 0;
		$counts['expired']  = isset( $aggregate_row['total_expired'] ) ? (int) $aggregate_row['total_expired'] : 0;
		$counts['orphaned'] = isset( $aggregate_row['total_orphaned'] ) ? (int) $aggregate_row['total_orphaned'] : 0;

		return $counts;
	}

	/**
	 * Delete a coupon mapping row.
	 *
	 * @param  int $mapping_id Mapping ID.
	 * @return bool
	 */
	public function delete_mapping( $mapping_id ) {
		$mapping_id = absint( $mapping_id );

		if ( $mapping_id < 1 ) {
			return false;
		}

		$result = $this->wpdb->delete( $this->table_name, array( 'id' => $mapping_id ), array( '%d' ) );

		return false !== $result;
	}

	/**
	 * Get a lightweight set of mappings for bulk sync.
	 *
	 * @param  int $limit  Optional row limit.
	 * @param  int $offset Optional row offset.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_mappings_for_sync( $limit = 0, $offset = 0 ) {
		$limit  = absint( $limit );
		$offset = absint( $offset );
		$sql    = 'SELECT ' . $this->get_select_fields(
			array(
				'id',
				'affiliate_id',
				'coupon_id',
				'coupon_code_snapshot',
				'mapping_status',
				'coupon_status_snapshot',
				'created_at',
				'updated_at',
			)
		) . " FROM {$this->table_name} ORDER BY id ASC";

		if ( $limit > 0 ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name, field list, and pagination placeholders are internal only.
			$sql = $this->wpdb->prepare( $sql . ' LIMIT %d OFFSET %d', $limit, $offset );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is internally generated and prepared when needed.
		$rows = $this->wpdb->get_results( $sql, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get mapped coupon IDs.
	 *
	 * @return int[]
	 */
	public function get_mapped_coupon_ids() {
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal and there are no user inputs.
		$sql = "SELECT coupon_id FROM {$this->table_name} WHERE coupon_id > 0";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query contains only an internal table name.
		$results = $this->wpdb->get_col( $sql );
		$ids     = is_array( $results ) ? array_map( 'absint', $results ) : array();

		return array_values( array_filter( array_unique( $ids ) ) );
	}

	/**
	 * Get unassigned WooCommerce coupons.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_unassigned_woocommerce_coupons( $args ) {
		$items = array();
		$list  = $this->query_unassigned_coupon_ids( $args );

		foreach ( $list['ids'] as $coupon_id ) {
			$items[] = array(
				'coupon_id' => $coupon_id,
			);
		}

		return array(
			'items'    => $items,
			'total'    => $list['total'],
			'paged'    => $list['paged'],
			'per_page' => $list['per_page'],
			'pages'    => $list['pages'],
		);
	}

	/**
	 * Count unassigned WooCommerce coupons.
	 *
	 * @return int
	 */
	public function count_unassigned_woocommerce_coupons() {
		$count = $this->query_unassigned_coupon_ids(
			array(
				'paged'    => 1,
				'per_page' => 1,
			)
		);

		return isset( $count['total'] ) ? (int) $count['total'] : 0;
	}

	/**
	 * Build the list-table SELECT field list.
	 *
	 * @return string
	 */
	protected function get_list_select_fields() {
		return implode(
			', ',
			array(
				'm.id',
				'm.mapping_number',
				'm.affiliate_id',
				'm.coupon_id',
				'm.coupon_code_snapshot',
				'm.mapping_status',
				'm.coupon_status_snapshot',
				'm.notes',
				'm.last_synced_at',
				'm.created_at',
				'm.updated_at',
				'a.full_name AS affiliate_name',
				'a.affiliate_number AS affiliate_number_label',
			)
		);
	}

	/**
	 * Get JOIN clauses for the mapping list query.
	 *
	 * @return string
	 */
	protected function get_mapping_list_joins() {
		return " LEFT JOIN {$this->affiliates_table} a ON m.affiliate_id = a.id
			LEFT JOIN {$this->wpdb->posts} p ON m.coupon_id = p.ID AND p.post_type = 'shop_coupon'
			LEFT JOIN {$this->wpdb->postmeta} pm_discount ON m.coupon_id = pm_discount.post_id AND pm_discount.meta_key = 'discount_type'
			LEFT JOIN {$this->wpdb->postmeta} pm_expiry ON m.coupon_id = pm_expiry.post_id AND pm_expiry.meta_key = 'date_expires'";
	}

	/**
	 * Query unassigned WooCommerce coupon IDs with pagination metadata.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	protected function query_unassigned_coupon_ids( $args ) {
		if ( ! post_type_exists( 'shop_coupon' ) ) {
			return array(
				'ids'      => array(),
				'total'    => 0,
				'paged'    => 1,
				'per_page' => max( 1, absint( NXTAF_Config::get_coupons_per_page() ) ),
				'pages'    => 1,
			);
		}

		$args          = wp_parse_args(
			$args,
			array(
				'search'        => '',
				'coupon_status' => '',
				'discount_type' => '',
				'expiry_state'  => '',
				'paged'         => 1,
				'per_page'      => NXTAF_Config::get_coupons_per_page(),
			)
		);
		$paged         = max( 1, absint( $args['paged'] ) );
		$per_page      = max( 1, absint( $args['per_page'] ) );
		$offset        = ( $paged - 1 ) * $per_page;
		$current_utc   = time();
		$where_parts   = array( "p.post_type = 'shop_coupon'", 'm.id IS NULL' );
		$params        = array();
		$post_statuses = array( 'publish', 'draft', 'pending', 'private', 'future' );

		if ( 'draft' === $args['coupon_status'] ) {
			$post_statuses = array( 'draft', 'pending', 'future' );
		} elseif ( 'valid' === $args['coupon_status'] || 'expired' === $args['coupon_status'] ) {
			$post_statuses = array( 'publish', 'private' );
		}

		$status_placeholders = implode( ', ', array_fill( 0, count( $post_statuses ), '%s' ) );
		$where_parts[]       = "p.post_status IN ({$status_placeholders})";
		$params              = array_merge( $params, $post_statuses );

		if ( '' !== $args['discount_type'] ) {
			$where_parts[] = 'pm_discount.meta_value = %s';
			$params[]      = $args['discount_type'];
		}

		switch ( $args['expiry_state'] ) {
			case 'expired':
				$where_parts[] = 'pm_expiry.meta_value IS NOT NULL AND pm_expiry.meta_value != "" AND CAST( pm_expiry.meta_value AS UNSIGNED ) > 0 AND CAST( pm_expiry.meta_value AS UNSIGNED ) < %d';
				$params[]      = $current_utc;
				break;

			case 'not_expired':
				$where_parts[] = 'pm_expiry.meta_value IS NOT NULL AND pm_expiry.meta_value != "" AND CAST( pm_expiry.meta_value AS UNSIGNED ) >= %d';
				$params[]      = $current_utc;
				break;

			case 'no_expiry':
				$where_parts[] = '( pm_expiry.meta_value IS NULL OR pm_expiry.meta_value = "" OR CAST( pm_expiry.meta_value AS UNSIGNED ) = 0 )';
				break;
		}

		if ( 'expired' === $args['coupon_status'] ) {
			$where_parts[] = 'pm_expiry.meta_value IS NOT NULL AND pm_expiry.meta_value != "" AND CAST( pm_expiry.meta_value AS UNSIGNED ) > 0 AND CAST( pm_expiry.meta_value AS UNSIGNED ) < %d';
			$params[]      = $current_utc;
		} elseif ( 'valid' === $args['coupon_status'] ) {
			$where_parts[] = '( pm_expiry.meta_value IS NULL OR pm_expiry.meta_value = "" OR CAST( pm_expiry.meta_value AS UNSIGNED ) = 0 OR CAST( pm_expiry.meta_value AS UNSIGNED ) >= %d )';
			$params[]      = $current_utc;
		}

		if ( '' !== $args['search'] ) {
			$like = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';

			if ( is_numeric( $args['search'] ) ) {
				$where_parts[] = '( p.post_title LIKE %s OR p.ID = %d )';
				$params[]      = $like;
				$params[]      = absint( $args['search'] );
			} else {
				$where_parts[] = 'p.post_title LIKE %s';
				$params[]      = $like;
			}
		}

		$where_sql = implode( ' AND ', $where_parts );
		$joins     = " LEFT JOIN {$this->table_name} m ON p.ID = m.coupon_id
			LEFT JOIN {$this->wpdb->postmeta} pm_discount ON p.ID = pm_discount.post_id AND pm_discount.meta_key = 'discount_type'
			LEFT JOIN {$this->wpdb->postmeta} pm_expiry ON p.ID = pm_expiry.post_id AND pm_expiry.meta_key = 'date_expires'";
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names, aliases, and clauses only.
		$count_sql = "SELECT COUNT( DISTINCT p.ID ) FROM {$this->wpdb->posts} p {$joins} WHERE {$where_sql}";

		if ( ! empty( $params ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Dynamic SQL is prepared with scalar values only.
			$count_sql = $this->wpdb->prepare( $count_sql, $params );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared above when placeholders exist.
		$total         = (int) $this->wpdb->get_var( $count_sql );
		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal table names, aliases, and clauses only.
		$list_sql = "SELECT DISTINCT p.ID FROM {$this->wpdb->posts} p {$joins} WHERE {$where_sql} ORDER BY p.post_date DESC, p.ID DESC LIMIT %d OFFSET %d";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Dynamic SQL is prepared with scalar values only.
		$list_sql = $this->wpdb->prepare( $list_sql, $list_params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$ids = $this->wpdb->get_col( $list_sql );

		return array(
			'ids'      => is_array( $ids ) ? array_map( 'absint', $ids ) : array(),
			'total'    => $total,
			'paged'    => $paged,
			'per_page' => $per_page,
			'pages'    => (int) max( 1, ceil( $total / $per_page ) ),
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
