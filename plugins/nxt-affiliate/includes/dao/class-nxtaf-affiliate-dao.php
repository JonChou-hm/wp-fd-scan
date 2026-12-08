<?php
/**
 * Affiliates DAO.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliate_DAO
 */
class NXTAF_Affiliate_DAO {


	/**
	 * Database handle.
	 *
	 * @var wpdb
	 */
	protected $wpdb;

	/**
	 * Affiliates table name.
	 *
	 * @var string
	 */
	protected $table_name;

	/**
	 * Allowed columns and formats.
	 *
	 * @var array<string, string>
	 */
	protected $allowed_columns = array(
		'affiliate_number'           => '%s',
		'application_id'             => '%d',
		'wp_user_id'                 => '%d',
		'full_name'                  => '%s',
		'email'                      => '%s',
		'username'                   => '%s',
		'gender'                     => '%s',
		'website_profile_url'        => '%s',
		'phone_number'               => '%s',
		'whatsapp_number'            => '%s',
		'address_line_1'             => '%s',
		'address_line_2'             => '%s',
		'town_city'                  => '%s',
		'state_county'               => '%s',
		'country_region'             => '%s',
		'postcode_zip'               => '%s',
		'referral_code'              => '%s',
		'portal_status'              => '%s',
		'affiliate_status'           => '%s',
		'preferred_payment_method'   => '%s',
		'payout_paypal_email'        => '%s',
		'payout_upi_id'              => '%s',
		'payout_bank_account_name'   => '%s',
		'payout_bank_account_number' => '%s',
		'payout_bank_name'           => '%s',
		'payout_bank_ifsc_code'      => '%s',
		'notes'                      => '%s',
		'custom_data_json'           => '%s',
		'source_type'                => '%s',
		'approved_at'                => '%s',
		'approved_by'                => '%d',
		'last_login_at'              => '%s',
		'is_trashed'                 => '%d',
		'trashed_at'                 => '%s',
		'trashed_by'                 => '%d',
		'created_at'                 => '%s',
		'updated_at'                 => '%s',
	);

	/**
	 * Searchable identity fields and formats.
	 *
	 * @var array<string, string>
	 */
	protected $searchable_fields = array(
		'id'                  => '%d',
		'affiliate_number'    => '%s',
		'application_id'      => '%d',
		'wp_user_id'          => '%d',
		'email'               => '%s',
		'username'            => '%s',
		'referral_code'       => '%s',
		'phone_number'        => '%s',
		'whatsapp_number'     => '%s',
		'website_profile_url' => '%s',
	);

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb       = $wpdb;
		$this->table_name = $wpdb->prefix . 'nxtaf_affiliates';
	}

	/**
	 * Insert an affiliate.
	 *
	 * @param  array $data Row data.
	 * @return int|false
	 */
	public function insert_affiliate( $data ) {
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
	 * Update an affiliate.
	 *
	 * @param  int   $affiliate_id Affiliate ID.
	 * @param  array $data         Data to update.
	 * @return bool
	 */
	public function update_affiliate( $affiliate_id, $data ) {
		$affiliate_id = absint( $affiliate_id );
		$data         = $this->filter_data( $data );

		if ( $affiliate_id < 1 || empty( $data ) ) {
			return false;
		}

		$result = $this->wpdb->update(
			$this->table_name,
			$data,
			array( 'id' => $affiliate_id ),
			$this->get_formats( $data ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get an affiliate by ID.
	 *
	 * @param  int   $affiliate_id    Affiliate ID.
	 * @param  bool  $include_trashed Whether to include trashed records.
	 * @param  array $fields          Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate( $affiliate_id, $include_trashed = true, $fields = array() ) {
		$affiliate_id = absint( $affiliate_id );

		if ( $affiliate_id < 1 ) {
			return null;
		}

		return $this->get_single_by_field( 'id', $affiliate_id, $include_trashed, $fields );
	}

	/**
	 * Get an affiliate by affiliate number.
	 *
	 * @param  string $affiliate_number Affiliate number.
	 * @param  bool   $include_trashed  Whether to include trashed records.
	 * @param  array  $fields           Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_number( $affiliate_number, $include_trashed = true, $fields = array() ) {
		$affiliate_number = sanitize_text_field( $affiliate_number );

		if ( '' === $affiliate_number ) {
			return null;
		}

		return $this->get_single_by_field( 'affiliate_number', $affiliate_number, $include_trashed, $fields );
	}

	/**
	 * Get an affiliate by email.
	 *
	 * @param  string $email           Email address.
	 * @param  bool   $include_trashed Whether to include trashed records.
	 * @param  array  $fields          Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_email( $email, $include_trashed = true, $fields = array() ) {
		$email = sanitize_email( $email );

		if ( '' === $email ) {
			return null;
		}

		return $this->get_single_by_field( 'email', $email, $include_trashed, $fields );
	}

	/**
	 * Get an affiliate by username.
	 *
	 * @param  string $username        Username.
	 * @param  bool   $include_trashed Whether to include trashed records.
	 * @param  array  $fields          Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_username( $username, $include_trashed = true, $fields = array() ) {
		$username = sanitize_user( $username, true );

		if ( '' === $username ) {
			return null;
		}

		return $this->get_single_by_field( 'username', strtolower( $username ), $include_trashed, $fields );
	}

	/**
	 * Get an affiliate by referral code.
	 *
	 * @param  string $referral_code   Referral code.
	 * @param  bool   $include_trashed Whether to include trashed records.
	 * @param  array  $fields          Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_referral_code( $referral_code, $include_trashed = true, $fields = array() ) {
		$referral_code = sanitize_text_field( strtolower( $referral_code ) );

		if ( '' === $referral_code ) {
			return null;
		}

		return $this->get_single_by_field( 'referral_code', $referral_code, $include_trashed, $fields );
	}

	/**
	 * Get an affiliate by linked WordPress user ID.
	 *
	 * @param  int   $wp_user_id      WordPress user ID.
	 * @param  bool  $include_trashed Whether to include trashed records.
	 * @param  array $fields          Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_wp_user_id( $wp_user_id, $include_trashed = true, $fields = array() ) {
		$wp_user_id = absint( $wp_user_id );

		if ( $wp_user_id < 1 ) {
			return null;
		}

		return $this->get_single_by_field( 'wp_user_id', $wp_user_id, $include_trashed, $fields );
	}

	/**
	 * Get an affiliate by source application ID.
	 *
	 * @param  int   $application_id  Application ID.
	 * @param  bool  $include_trashed Whether to include trashed records.
	 * @param  array $fields          Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_application_id( $application_id, $include_trashed = true, $fields = array() ) {
		$application_id = absint( $application_id );

		if ( $application_id < 1 ) {
			return null;
		}

		return $this->get_single_by_field( 'application_id', $application_id, $include_trashed, $fields );
	}

	/**
	 * Get possible identity conflicts.
	 *
	 * @param  string $field           Supported DB field.
	 * @param  mixed  $value           Normalized field value.
	 * @param  int    $exclude_id      Affiliate ID to exclude.
	 * @param  bool   $include_trashed Whether to include trashed records.
	 * @param  array  $fields          Optional fields.
	 * @return array<int, array<string, mixed>>
	 */
	public function find_affiliate_conflicts( $field, $value, $exclude_id = 0, $include_trashed = true, $fields = array() ) {
		$field = sanitize_key( $field );

		if ( ! isset( $this->searchable_fields[ $field ] ) ) {
			return array();
		}

		if ( in_array( $field, array( 'id', 'application_id', 'wp_user_id' ), true ) ) {
			$value = absint( $value );

			if ( $value < 1 ) {
				return array();
			}
		} else {
			$value = is_scalar( $value ) ? (string) $value : '';

			if ( '' === $value ) {
				return array();
			}
		}

		$sql        = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE {$field} = {$this->searchable_fields[ $field ]}";
		$params     = array( $value );
		$exclude_id = absint( $exclude_id );

		if ( ! $include_trashed ) {
			$sql .= ' AND is_trashed = 0';
		}

		if ( $exclude_id > 0 ) {
			$sql     .= ' AND id != %d';
			$params[] = $exclude_id;
		}

		$sql .= ' ORDER BY id ASC LIMIT 2';
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$prepared = $this->wpdb->prepare( $sql, $params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $prepared, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get paginated affiliates.
	 *
	 * @param  array $args Query args.
	 * @return array<string, mixed>
	 */
	public function get_affiliates( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'affiliate_status' => 'all',
				'search'           => '',
				'portal_status'    => '',
				'country_region'   => '',
				'source_type'      => '',
				'linked_user'      => '',
				'date_from'        => '',
				'date_to'          => '',
				'date_from_utc'    => '',
				'date_to_utc'      => '',
				'include_trashed'  => false,
				'only_trashed'     => false,
				'paged'            => 1,
				'per_page'         => NXTAF_Config::get_affiliates_per_page(),
				'orderby'          => 'created_at',
				'order'            => 'DESC',
			)
		);

		$where_parts = array( '1=1' );
		$params      = array();

		if ( ! empty( $args['only_trashed'] ) || 'trash' === $args['affiliate_status'] ) {
			$where_parts[] = 'is_trashed = 1';
		} elseif ( empty( $args['include_trashed'] ) ) {
			$where_parts[] = 'is_trashed = 0';
		}

		if ( ! empty( $args['affiliate_status'] ) && ! in_array( $args['affiliate_status'], array( 'all', 'trash' ), true ) ) {
			$where_parts[] = 'affiliate_status = %s';
			$params[]      = $args['affiliate_status'];
		}

		if ( ! empty( $args['portal_status'] ) ) {
			$where_parts[] = 'portal_status = %s';
			$params[]      = $args['portal_status'];
		}

		if ( ! empty( $args['country_region'] ) ) {
			$where_parts[] = 'country_region LIKE %s';
			$params[]      = '%' . $this->wpdb->esc_like( $args['country_region'] ) . '%';
		}

		if ( ! empty( $args['source_type'] ) ) {
			$where_parts[] = 'source_type = %s';
			$params[]      = $args['source_type'];
		}

		if ( 'linked' === $args['linked_user'] ) {
			$where_parts[] = 'wp_user_id > 0';
		} elseif ( 'unlinked' === $args['linked_user'] ) {
			$where_parts[] = 'wp_user_id = 0';
		}

		if ( ! empty( $args['date_from_utc'] ) ) {
			$where_parts[] = 'created_at >= %s';
			$params[]      = $args['date_from_utc'];
		}

		if ( ! empty( $args['date_to_utc'] ) ) {
			$where_parts[] = 'created_at <= %s';
			$params[]      = $args['date_to_utc'];
		}

		if ( ! empty( $args['search'] ) ) {
			$like          = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
			$where_parts[] = '(affiliate_number LIKE %s OR full_name LIKE %s OR username LIKE %s OR email LIKE %s OR referral_code LIKE %s OR phone_number LIKE %s OR whatsapp_number LIKE %s OR website_profile_url LIKE %s)';
			$params[]      = $like;
			$params[]      = $like;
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
			'affiliate_number',
			'created_at',
			'full_name',
			'email',
			'referral_code',
			'affiliate_status',
			'portal_status',
		);
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'created_at';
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
	 * Count affiliates by affiliate status.
	 *
	 * @return array<string, int>
	 */
	public function count_affiliates_by_status() {
     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal and there are no user-controlled parameters.
		$results = $this->wpdb->get_results(
			"SELECT affiliate_status, COUNT(*) AS total FROM {$this->table_name} WHERE is_trashed = 0 GROUP BY affiliate_status",
			ARRAY_A
		);
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = array_fill_keys( array_keys( NXTAF_Config::get_affiliate_statuses() ), 0 );

		if ( is_array( $results ) ) {
			foreach ( $results as $row ) {
				$status = isset( $row['affiliate_status'] ) ? $row['affiliate_status'] : '';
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
	 * Count trashed affiliates.
	 *
	 * @return int
	 */
	public function count_trashed_affiliates() {
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal and there are no user-controlled parameters.
		$sql = "SELECT COUNT(*) FROM {$this->table_name} WHERE is_trashed = 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query contains only an internal table name.
		return (int) $this->wpdb->get_var( $sql );
	}

	/**
	 * Get multiple affiliates by ID.
	 *
	 * @param  int[] $affiliate_ids Affiliate IDs.
	 * @param  array $fields        Optional fields.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_affiliates_by_ids( $affiliate_ids, $fields = array() ) {
		$affiliate_ids = array_values( array_filter( array_map( 'absint', (array) $affiliate_ids ) ) );

		if ( empty( $affiliate_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $affiliate_ids ), '%d' ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name, selected fields, and placeholders are internally controlled.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE id IN ({$placeholders})";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with integer IDs.
		$prepared = $this->wpdb->prepare( $sql, $affiliate_ids );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $prepared, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get active, non-trashed affiliates for coupon assignment.
	 *
	 * @param  array $fields Optional fields.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_affiliates_for_coupon_assignment( $fields = array() ) {
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and selected fields are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE is_trashed = 0 AND affiliate_status = 'active' ORDER BY full_name ASC";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query contains only internal identifiers and literals.
		$rows = $this->wpdb->get_results( $sql, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get all affiliates for coupon filter controls.
	 *
	 * @param  array $fields Optional fields.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_affiliates_for_coupon_filters( $fields = array() ) {
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and selected fields are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} ORDER BY is_trashed ASC, full_name ASC";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query contains only internal identifiers and literals.
		$rows = $this->wpdb->get_results( $sql, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Permanently delete an affiliate row.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return bool
	 */
	public function delete_affiliate( $affiliate_id ) {
		$affiliate_id = absint( $affiliate_id );

		if ( $affiliate_id < 1 ) {
			return false;
		}

		$result = $this->wpdb->delete( $this->table_name, array( 'id' => $affiliate_id ), array( '%d' ) );

		return false !== $result;
	}

	/**
	 * Get trashed affiliate IDs older than the supplied UTC datetime.
	 *
	 * @param  string $cutoff_datetime UTC cutoff datetime.
	 * @param  int    $limit           Result limit.
	 * @return int[]
	 */
	public function get_expired_trashed_affiliate_ids( $cutoff_datetime, $limit = 100 ) {
		$cutoff_datetime = is_string( $cutoff_datetime ) ? trim( $cutoff_datetime ) : '';
		$limit           = max( 1, absint( $limit ) );

		if ( '' === $cutoff_datetime ) {
			return array();
		}

     // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal and parameters are prepared below.
		$sql = $this->wpdb->prepare(
			"SELECT id FROM {$this->table_name} WHERE is_trashed = 1 AND trashed_at IS NOT NULL AND trashed_at <= %s ORDER BY trashed_at ASC LIMIT %d",
			$cutoff_datetime,
			$limit
		);
     // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$results = $this->wpdb->get_col( $sql );
		$ids     = is_array( $results ) ? array_map( 'absint', $results ) : array();

		return array_values( array_filter( $ids ) );
	}

	/**
	 * Get a single affiliate row by field.
	 *
	 * @param  string $field           DB field.
	 * @param  mixed  $value           Field value.
	 * @param  bool   $include_trashed Whether to include trashed records.
	 * @param  array  $fields          Optional fields.
	 * @return array<string, mixed>|null
	 */
	protected function get_single_by_field( $field, $value, $include_trashed, $fields ) {
		$rows = $this->find_affiliate_conflicts( $field, $value, 0, $include_trashed, $fields );
		return ! empty( $rows[0] ) ? $rows[0] : null;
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
	 * Get the select list used for affiliate table pages.
	 *
	 * @return string
	 */
	protected function get_list_select_fields() {
		return $this->get_select_fields(
			array(
				'id',
				'affiliate_number',
				'application_id',
				'wp_user_id',
				'full_name',
				'email',
				'username',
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
				'referral_code',
				'portal_status',
				'affiliate_status',
				'source_type',
				'approved_at',
				'approved_by',
				'is_trashed',
				'trashed_at',
				'trashed_by',
				'created_at',
				'updated_at',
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
}
