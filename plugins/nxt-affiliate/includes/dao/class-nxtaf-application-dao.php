<?php
/**
 * Applications DAO.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Application_DAO
 */
class NXTAF_Application_DAO {


	/**
	 * Database handle.
	 *
	 * @var wpdb
	 */
	protected $wpdb;

	/**
	 * Applications table name.
	 *
	 * @var string
	 */
	protected $table_name;

	/**
	 * Allowed data columns and formats.
	 *
	 * @var array<string, string>
	 */
	protected $allowed_columns = array(
		'application_number'  => '%s',
		'applied_date'        => '%s',
		'full_name'           => '%s',
		'username'            => '%s',
		'email'               => '%s',
		'gender'              => '%s',
		'website_profile_url' => '%s',
		'phone_number'        => '%s',
		'whatsapp_number'     => '%s',
		'address_line_1'      => '%s',
		'address_line_2'      => '%s',
		'town_city'           => '%s',
		'state_county'        => '%s',
		'country_region'      => '%s',
		'postcode_zip'        => '%s',
		'promotion_data_json' => '%s',
		'custom_data_json'    => '%s',
		'status'              => '%s',
		'admin_notes'         => '%s',
		'status_reason'       => '%s',
		'status_changed_by'   => '%d',
		'status_changed_at'   => '%s',
		'status_history_json' => '%s',
		'ip_address'          => '%s',
		'user_agent'          => '%s',
		'created_at'          => '%s',
		'updated_at'          => '%s',
	);

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb       = $wpdb;
		$this->table_name = $wpdb->prefix . 'nxtaf_applications';
	}

	/**
	 * Insert an application record.
	 *
	 * @param  array $data Row data.
	 * @return int|false
	 */
	public function insert_application( $data ) {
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
	 * Update an application record.
	 *
	 * @param  int   $application_id Application ID.
	 * @param  array $data           Updated fields.
	 * @return bool
	 */
	public function update_application( $application_id, $data ) {
		$application_id = absint( $application_id );
		$data           = $this->filter_data( $data );

		if ( $application_id < 1 || empty( $data ) ) {
			return false;
		}

		$result = $this->wpdb->update(
			$this->table_name,
			$data,
			array( 'id' => $application_id ),
			$this->get_formats( $data ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get an application by ID.
	 *
	 * @param  int   $application_id Application ID.
	 * @param  array $fields         Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_application( $application_id, $fields = array() ) {
		$application_id = absint( $application_id );

		if ( $application_id < 1 ) {
			return null;
		}

     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Table name and selected fields are internally whitelisted.
		$sql = $this->wpdb->prepare(
			'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE id = %d",
			$application_id
		);
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $sql, ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get an application by application number.
	 *
	 * @param  string $application_number Application number.
	 * @param  array  $fields             Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_application_by_number( $application_number, $fields = array() ) {
		$application_number = sanitize_text_field( $application_number );

		if ( '' === $application_number ) {
			return null;
		}

     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Table name and selected fields are internally whitelisted.
		$sql = $this->wpdb->prepare(
			'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE application_number = %s",
			$application_number
		);
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $sql, ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get an application by email.
	 *
	 * @param  string $email  Email address.
	 * @param  array  $fields Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_application_by_email( $email, $fields = array() ) {
		$email = sanitize_email( $email );

		if ( '' === $email ) {
			return null;
		}

     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Table name and selected fields are internally whitelisted.
		$sql = $this->wpdb->prepare(
			'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE email = %s ORDER BY id DESC LIMIT 1",
			$email
		);
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $sql, ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get paginated applications.
	 *
	 * @param  array $args Query args.
	 * @return array<string, mixed>
	 */
	public function get_applications( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'status'         => '',
				'search'         => '',
				'country_region' => '',
				'gender'         => '',
				'date_from'      => '',
				'date_to'        => '',
				'date_from_utc'  => '',
				'date_to_utc'    => '',
				'paged'          => 1,
				'per_page'       => NXTAF_Config::get_applications_per_page(),
				'orderby'        => 'applied_date',
				'order'          => 'DESC',
			)
		);

		$where_parts = array( '1=1' );
		$params      = array();

		if ( ! empty( $args['status'] ) && 'all' !== $args['status'] ) {
			$where_parts[] = 'status = %s';
			$params[]      = $args['status'];
		}

		if ( ! empty( $args['country_region'] ) ) {
			$where_parts[] = 'country_region = %s';
			$params[]      = $args['country_region'];
		}

		if ( ! empty( $args['gender'] ) ) {
			$where_parts[] = 'gender = %s';
			$params[]      = $args['gender'];
		}

		if ( ! empty( $args['date_from_utc'] ) ) {
			$where_parts[] = 'applied_date >= %s';
			$params[]      = $args['date_from_utc'];
		}

		if ( ! empty( $args['date_to_utc'] ) ) {
			$where_parts[] = 'applied_date <= %s';
			$params[]      = $args['date_to_utc'];
		}

		if ( ! empty( $args['search'] ) ) {
			$like          = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
			$where_parts[] = '(application_number LIKE %s OR full_name LIKE %s OR email LIKE %s OR phone_number LIKE %s OR whatsapp_number LIKE %s OR website_profile_url LIKE %s)';
			$params[]      = $like;
			$params[]      = $like;
			$params[]      = $like;
			$params[]      = $like;
			$params[]      = $like;
			$params[]      = $like;
		}

		$where_sql = implode( ' AND ', $where_parts );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and WHERE fragments are internally whitelisted.
		$total_sql = "SELECT COUNT(*) FROM {$this->table_name} WHERE {$where_sql}";

		if ( ! empty( $params ) ) {
         // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Dynamic WHERE clause is prepared here.
			$total_sql = $this->wpdb->prepare( $total_sql, $params );
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared when parameters exist and otherwise contains only whitelisted fragments.
		$total = (int) $this->wpdb->get_var( $total_sql );

		$allowed_orderby = array(
			'application_number',
			'applied_date',
			'full_name',
			'email',
			'country_region',
			'status',
			'created_at',
		);
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'applied_date';
		$order           = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$paged           = max( 1, absint( $args['paged'] ) );
		$per_page        = max( 1, absint( $args['per_page'] ) );
		$offset          = ( $paged - 1 ) * $per_page;

		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name, selected fields, and ORDER BY parts are whitelisted before prepare().
		$list_sql = 'SELECT ' . $this->get_list_select_fields() . " FROM {$this->table_name} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared above with scalar values only.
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
	 * Get minimal application rows by ID.
	 *
	 * @param  int[] $application_ids Application IDs.
	 * @param  array $fields          Optional select fields.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_applications_by_ids( $application_ids, $fields = array() ) {
		$application_ids = array_values( array_filter( array_map( 'absint', (array) $application_ids ) ) );

		if ( empty( $application_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $application_ids ), '%d' ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name, selected fields, and placeholders are internally controlled.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE id IN ({$placeholders})";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with integer IDs.
		$prepared = $this->wpdb->prepare( $sql, $application_ids );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $prepared, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count applications by status.
	 *
	 * @return array<string, int>
	 */
	public function count_applications_by_status() {
     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal and there are no user-controlled parameters.
		$results = $this->wpdb->get_results(
			"SELECT status, COUNT(*) AS total FROM {$this->table_name} GROUP BY status",
			ARRAY_A
		);
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = array_fill_keys( array_keys( NXTAF_Config::get_application_statuses() ), 0 );

		if ( is_array( $results ) ) {
			foreach ( $results as $row ) {
				$status = isset( $row['status'] ) ? $row['status'] : '';
				$total  = isset( $row['total'] ) ? (int) $row['total'] : 0;

				if ( isset( $counts[ $status ] ) ) {
					$counts[ $status ] = $total;
				}
			}
		}

		$counts['all'] = array_sum( $counts );

		return $counts;
	}

	/**
	 * Delete an application record.
	 *
	 * @param  int $application_id Application ID.
	 * @return bool
	 */
	public function delete_application( $application_id ) {
		$application_id = absint( $application_id );

		if ( $application_id < 1 ) {
			return false;
		}

		$result = $this->wpdb->delete( $this->table_name, array( 'id' => $application_id ), array( '%d' ) );
		return false !== $result;
	}

	/**
	 * Filter data to allowed columns.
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
	 * Get column formats for a filtered data row.
	 *
	 * @param  array $data Filtered row data.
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
	 * Get the select list used for application table pages.
	 *
	 * @return string
	 */
	protected function get_list_select_fields() {
		return $this->get_select_fields(
			array(
				'id',
				'application_number',
				'applied_date',
				'full_name',
				'username',
				'email',
				'gender',
				'website_profile_url',
				'phone_number',
				'whatsapp_number',
				'address_line_1',
				'address_line_2',
				'town_city',
				'state_county',
				'country_region',
				'postcode_zip',
				'promotion_data_json',
				'status',
				'created_at',
				'updated_at',
			)
		);
	}
}
