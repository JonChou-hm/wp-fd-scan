<?php
/**
 * Notification log DAO.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Notification_DAO
 */
class NXTAF_Notification_DAO {


	/**
	 * Database handle.
	 *
	 * @var wpdb
	 */
	protected $wpdb;

	/**
	 * Notifications table name.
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
		'notification_number'    => '%s',
		'parent_notification_id' => '%d',
		'channel'                => '%s',
		'event_key'              => '%s',
		'entity_type'            => '%s',
		'entity_id'              => '%d',
		'dispatch_key'           => '%s',
		'recipient_mode'         => '%s',
		'recipient_target'       => '%s',
		'subject_snapshot'       => '%s',
		'content_type'           => '%s',
		'message_text_snapshot'  => '%s',
		'message_html_snapshot'  => '%s',
		'payload_json'           => '%s',
		'context_json'           => '%s',
		'provider_message_id'    => '%s',
		'provider_response_json' => '%s',
		'status'                 => '%s',
		'attempt_count'          => '%d',
		'last_error_code'        => '%s',
		'last_error_message'     => '%s',
		'triggered_by_user_id'   => '%d',
		'sent_at'                => '%s',
		'last_attempt_at'        => '%s',
		'created_at'             => '%s',
		'updated_at'             => '%s',
	);

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb       = $wpdb;
		$this->table_name = $wpdb->prefix . 'nxtaf_notifications';
	}

	/**
	 * Insert a notification row.
	 *
	 * @param  array $data Row data.
	 * @return int|false
	 */
	public function insert_notification( $data ) {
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
	 * Update a notification row.
	 *
	 * @param  int   $notification_id Notification ID.
	 * @param  array $data            Update data.
	 * @return bool
	 */
	public function update_notification( $notification_id, $data ) {
		$notification_id = absint( $notification_id );
		$data            = $this->filter_data( $data );

		if ( $notification_id < 1 || empty( $data ) ) {
			return false;
		}

		$result = $this->wpdb->update(
			$this->table_name,
			$data,
			array( 'id' => $notification_id ),
			$this->get_formats( $data ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Delete a notification log row.
	 *
	 * @param  int $notification_id Notification ID.
	 * @return bool
	 */
	public function delete_notification( $notification_id ) {
		$notification_id = absint( $notification_id );

		if ( $notification_id < 1 ) {
			return false;
		}

		$result = $this->wpdb->delete(
			$this->table_name,
			array( 'id' => $notification_id ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get one notification row by ID.
	 *
	 * @param  int   $notification_id Notification ID.
	 * @param  array $fields          Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_notification( $notification_id, $fields = array() ) {
		$notification_id = absint( $notification_id );

		if ( $notification_id < 1 ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE id = %d LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared from an internal SQL string with placeholders.
		$prepared = $this->wpdb->prepare( $sql, $notification_id );
		$row      = $this->wpdb->get_row( $prepared, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared above.

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get one notification row by dispatch key.
	 *
	 * @param  string $dispatch_key Dispatch key.
	 * @param  array  $fields       Optional fields.
	 * @return array<string, mixed>|null
	 */
	public function get_notification_by_dispatch_key( $dispatch_key, $fields = array() ) {
		$dispatch_key = sanitize_text_field( (string) $dispatch_key );

		if ( '' === $dispatch_key ) {
			return null;
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and field list are internal only.
		$sql = 'SELECT ' . $this->get_select_fields( $fields ) . " FROM {$this->table_name} WHERE dispatch_key = %s LIMIT 1";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared from an internal SQL string with placeholders.
		$prepared = $this->wpdb->prepare( $sql, $dispatch_key );
		$row      = $this->wpdb->get_row( $prepared, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared above.

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get a paginated notification list.
	 *
	 * @param  array $filters List filters.
	 * @return array<string, mixed>
	 */
	public function get_notifications( $filters ) {
		$filters  = is_array( $filters ) ? $filters : array();
		$paged    = max( 1, isset( $filters['paged'] ) ? absint( $filters['paged'] ) : 1 );
		$per_page = max( 1, min( 100, isset( $filters['per_page'] ) ? absint( $filters['per_page'] ) : 20 ) );
		$offset   = ( $paged - 1 ) * $per_page;
		$params   = array();
		$where    = $this->build_where_clause( $filters, $params );
		$sql      = "SELECT id, notification_number, parent_notification_id, channel, event_key, entity_type, entity_id, recipient_target, subject_snapshot, status, attempt_count, last_error_message, sent_at, created_at FROM {$this->table_name} {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
		$params[] = $per_page;
		$params[] = $offset;
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared from an internal SQL string with placeholders.
		$prepared = $this->wpdb->prepare( $sql, $params );
		$rows     = $this->wpdb->get_results( $prepared, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared above.
		$total    = $this->count_notifications( $filters );

		return array(
			'items'        => is_array( $rows ) ? $rows : array(),
			'total_items'  => $total,
			'per_page'     => $per_page,
			'current_page' => $paged,
			'total_pages'  => $per_page > 0 ? (int) ceil( $total / $per_page ) : 1,
		);
	}

	/**
	 * Count notifications for a filtered query.
	 *
	 * @param  array $filters Filters.
	 * @return int
	 */
	public function count_notifications( $filters ) {
		$params = array();
		$where  = $this->build_where_clause( $filters, $params );
		$sql    = "SELECT COUNT(*) FROM {$this->table_name} {$where}";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared from an internal SQL string with placeholders when filters are present.
		$prepared = empty( $params ) ? $sql : $this->wpdb->prepare( $sql, $params );
		$count    = $this->wpdb->get_var( $prepared ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared above when parameters exist.

		return absint( $count );
	}

	/**
	 * Build the filtered WHERE clause and prepared parameters.
	 *
	 * @param  array $filters Filters.
	 * @param  array $params  Prepared parameters.
	 * @return string
	 */
	protected function build_where_clause( $filters, &$params ) {
		$filters     = is_array( $filters ) ? $filters : array();
		$where_parts = array();
		$params      = array();

		if ( ! empty( $filters['channel'] ) ) {
			$where_parts[] = 'channel = %s';
			$params[]      = sanitize_key( (string) $filters['channel'] );
		}

		if ( ! empty( $filters['status'] ) ) {
			$where_parts[] = 'status = %s';
			$params[]      = sanitize_key( (string) $filters['status'] );
		}

		if ( ! empty( $filters['event_key'] ) ) {
			$where_parts[] = 'event_key = %s';
			$params[]      = sanitize_key( (string) $filters['event_key'] );
		}

		if ( ! empty( $filters['date_from_utc'] ) ) {
			$where_parts[] = 'created_at >= %s';
			$params[]      = sanitize_text_field( (string) $filters['date_from_utc'] );
		}

		if ( ! empty( $filters['date_to_utc'] ) ) {
			$where_parts[] = 'created_at <= %s';
			$params[]      = sanitize_text_field( (string) $filters['date_to_utc'] );
		}

		if ( ! empty( $filters['search'] ) ) {
			$search       = trim( (string) $filters['search'] );
			$like         = '%' . $this->wpdb->esc_like( $search ) . '%';
			$search_parts = array(
				'notification_number LIKE %s',
				'recipient_target LIKE %s',
				'subject_snapshot LIKE %s',
				'event_key LIKE %s',
				'provider_message_id LIKE %s',
			);
			$search_args  = array( $like, $like, $like, $like, $like );

			if ( ctype_digit( $search ) ) {
				$search_parts[] = 'entity_id = %d';
				$search_args[]  = absint( $search );
			}

			$where_parts[] = '( ' . implode( ' OR ', $search_parts ) . ' )';
			$params        = array_merge( $params, $search_args );
		}

		if ( empty( $where_parts ) ) {
			return '';
		}

		return 'WHERE ' . implode( ' AND ', $where_parts );
	}

	/**
	 * Filter row data to allowed columns only.
	 *
	 * @param  array $data Raw row data.
	 * @return array<string, mixed>
	 */
	protected function filter_data( $data ) {
		$data     = is_array( $data ) ? $data : array();
		$filtered = array();

		foreach ( $data as $column => $value ) {
			if ( isset( $this->allowed_columns[ $column ] ) ) {
				$filtered[ $column ] = $value;
			}
		}

		return $filtered;
	}

	/**
	 * Get insert/update formats for a filtered row.
	 *
	 * @param  array $data Row data.
	 * @return array<int, string>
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

	/**
	 * Get the select field list.
	 *
	 * @param  array $fields Requested fields.
	 * @return string
	 */
	protected function get_select_fields( $fields = array() ) {
		$fields = is_array( $fields ) ? array_filter( array_map( 'sanitize_key', $fields ) ) : array();

		if ( empty( $fields ) ) {
			return '*';
		}

		$allowed_fields = array_merge( array( 'id' ), array_keys( $this->allowed_columns ) );
		$fields         = array_values( array_intersect( $fields, $allowed_fields ) );

		if ( empty( $fields ) ) {
			return '*';
		}

		return implode( ', ', $fields );
	}
}
