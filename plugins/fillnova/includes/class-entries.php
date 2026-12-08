<?php
/**
 * Entries data layer.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_Entries
 */
class Fillnova_Entries {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'fillnova_entries';
	}

	/**
	 * Insert an entry.
	 *
	 * @param int   $form_id Form ID.
	 * @param array $data    Field values keyed by field id.
	 * @param array $meta    Extra meta.
	 * @param array $args    status, token.
	 * @return int Entry ID (0 on failure).
	 */
	public static function insert( $form_id, $data, $meta = array(), $args = array() ) {
		global $wpdb;
		$now = current_time( 'mysql' );
		$ok  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'form_id'    => absint( $form_id ),
				'data'       => wp_json_encode( $data ),
				'meta'       => wp_json_encode( $meta ),
				'status'     => isset( $args['status'] ) ? sanitize_key( $args['status'] ) : 'unread',
				'user_id'    => get_current_user_id(),
				'ip'         => apply_filters( 'fillnova_store_ip', ! fillnova_get_setting( 'disable_ip' ) ) ? fillnova_client_ip() : '',
				'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 250 ) : '',
				'source_url' => isset( $meta['source_url'] ) ? substr( esc_url_raw( $meta['source_url'] ), 0, 250 ) : '',
				'token'      => isset( $args['token'] ) ? sanitize_key( $args['token'] ) : '',
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update an entry.
	 *
	 * @param int   $id     Entry ID.
	 * @param array $fields Columns => values (data/meta arrays are JSON encoded).
	 * @return bool
	 */
	public static function update( $id, $fields ) {
		global $wpdb;
		foreach ( array( 'data', 'meta' ) as $json ) {
			if ( isset( $fields[ $json ] ) && is_array( $fields[ $json ] ) ) {
				$fields[ $json ] = wp_json_encode( $fields[ $json ] );
			}
		}
		$fields['updated_at'] = current_time( 'mysql' );
		return false !== $wpdb->update( self::table(), $fields, array( 'id' => absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Get an entry.
	 *
	 * @param int $id Entry ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', absint( $id ) ), ARRAY_A ); // phpcs:ignore
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Get an entry by token.
	 *
	 * @param string $token Token.
	 * @return array|null
	 */
	public static function get_by_token( $token ) {
		global $wpdb;
		if ( '' === $token ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE token = %s ORDER BY id DESC LIMIT 1', sanitize_key( $token ) ), ARRAY_A ); // phpcs:ignore
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Decode JSON columns.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	protected static function hydrate( $row ) {
		$row['data'] = json_decode( $row['data'], true );
		$row['meta'] = $row['meta'] ? json_decode( $row['meta'], true ) : array();
		$row['data'] = is_array( $row['data'] ) ? $row['data'] : array();
		$row['meta'] = is_array( $row['meta'] ) ? $row['meta'] : array();
		return $row;
	}

	/**
	 * Query entries.
	 *
	 * @param array $args form_id, status, search, per_page, page, orderby, order, exclude_status.
	 * @return array { items, total }
	 */
	public static function query( $args = array() ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'form_id'        => 0,
				'status'         => '',
				'exclude_status' => array( 'partial', 'trash' ),
				'starred'        => null,
				'search'         => '',
				'per_page'       => 20,
				'page'           => 1,
				'orderby'        => 'id',
				'order'          => 'DESC',
			)
		);

		$form_id  = absint( $args['form_id'] );
		$status   = $args['status'] ? sanitize_key( $args['status'] ) : '';
		$exclude  = ( ! $status && ! empty( $args['exclude_status'] ) ) ? 1 : 0; // Hide partial + trashed entries by default.
		$starred  = null === $args['starred'] ? -1 : ( $args['starred'] ? 1 : 0 );
		$search   = $args['search'] ? '%' . $wpdb->esc_like( $args['search'] ) . '%' : '';
		$orderby  = in_array( $args['orderby'], array( 'id', 'created_at', 'status' ), true ) ? $args['orderby'] : 'id';
		$limit    = max( 1, (int) $args['per_page'] );
		$offset   = max( 0, ( (int) $args['page'] - 1 ) * $limit );
		$table    = self::table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table; results are paginated per request.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %d = 0 OR form_id = %d ) AND ( %s = '' OR status = %s ) AND ( %d = 0 OR status NOT IN ('partial','trash') ) AND ( %d = -1 OR starred = %d ) AND ( %s = '' OR data LIKE %s )",
				$table,
				$form_id,
				$form_id,
				$status,
				$status,
				$exclude,
				$starred,
				$starred,
				$search,
				$search
			)
		);
		if ( 'ASC' === strtoupper( $args['order'] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %d = 0 OR form_id = %d ) AND ( %s = '' OR status = %s ) AND ( %d = 0 OR status NOT IN ('partial','trash') ) AND ( %d = -1 OR starred = %d ) AND ( %s = '' OR data LIKE %s ) ORDER BY %i ASC LIMIT %d OFFSET %d", $table, $form_id, $form_id, $status, $status, $exclude, $starred, $starred, $search, $search, $orderby, $limit, $offset ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %d = 0 OR form_id = %d ) AND ( %s = '' OR status = %s ) AND ( %d = 0 OR status NOT IN ('partial','trash') ) AND ( %d = -1 OR starred = %d ) AND ( %s = '' OR data LIKE %s ) ORDER BY %i DESC LIMIT %d OFFSET %d", $table, $form_id, $form_id, $status, $status, $exclude, $starred, $starred, $search, $search, $orderby, $limit, $offset ), ARRAY_A );
		}
		// phpcs:enable

		return array(
			'items' => array_map( array( __CLASS__, 'hydrate' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Count entries for a form.
	 *
	 * @param int    $form_id Form ID.
	 * @param string $status  Optional status.
	 * @return int
	 */
	public static function count( $form_id, $status = '' ) {
		global $wpdb;
		$table = self::table();
		if ( $status ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE form_id = %d AND status = %s", $form_id, $status ) ); // phpcs:ignore
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE form_id = %d AND status NOT IN ('partial','trash')", $form_id ) ); // phpcs:ignore
	}

	/**
	 * Delete an entry (and its uploaded files).
	 *
	 * @param int $id Entry ID.
	 */
	public static function delete( $id ) {
		global $wpdb;
		$entry = self::get( $id );
		if ( $entry && ! empty( $entry['meta']['files'] ) ) {
			foreach ( (array) $entry['meta']['files'] as $path ) {
				$path = (string) $path;
				$base = trailingslashit( wp_upload_dir()['basedir'] ) . 'fillnova/';
				if ( 0 === strpos( wp_normalize_path( $path ), wp_normalize_path( $base ) ) && file_exists( $path ) ) {
					wp_delete_file( $path );
				}
			}
		}
		$wpdb->delete( self::table(), array( 'id' => absint( $id ) ), array( '%d' ) ); // phpcs:ignore
		do_action( 'fillnova_entry_deleted', $id );
	}

	/**
	 * Delete all entries of a form.
	 *
	 * @param int $form_id Form ID.
	 */
	public static function delete_by_form( $form_id ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE form_id = %d', $form_id ) ); // phpcs:ignore
		foreach ( $ids as $id ) {
			self::delete( $id );
		}
	}

	/**
	 * Whether a value already exists for a field in a form (for "unique" fields).
	 *
	 * @param int    $form_id  Form ID.
	 * @param string $field_id Field ID.
	 * @param string $value    Value.
	 * @return bool
	 */
	public static function value_exists( $form_id, $field_id, $value ) {
		global $wpdb;
		$needle = '%' . $wpdb->esc_like( '"' . $field_id . '":' . wp_json_encode( (string) $value ) ) . '%';
		$found  = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . " WHERE form_id = %d AND status NOT IN ('partial','trash') AND data LIKE %s LIMIT 1", $form_id, $needle ) ); // phpcs:ignore
		return (bool) $found;
	}
}
