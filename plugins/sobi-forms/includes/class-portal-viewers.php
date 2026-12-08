<?php
/**
 * Portal viewers CRUD for inbox portal (#076).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin tables; table names from Sobiforms_DB only.

/**
 * CRUD for sobiforms_portal_viewers.
 */
final class Sobiforms_Portal_Viewers {

	/**
	 * @return string
	 */
	public static function table_name() {
		return Sobiforms_DB::portal_viewers_table_name();
	}

	/**
	 * List all viewers (sorted by email).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_all() {
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT * FROM {$table} ORDER BY email ASC",
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get a single viewer by ID.
	 *
	 * @param int $id Viewer ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_by_id( $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			return null;
		}

		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d",
				$id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get a single viewer by email.
	 *
	 * @param string $email Viewer email.
	 * @return array<string, mixed>|null
	 */
	public static function get_by_email( $email ) {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return null;
		}

		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE email = %s",
				$email
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Create a new viewer.
	 *
	 * @param array<string, mixed> $data Viewer data (email, scope, form_ids).
	 * @return array<string, mixed>|null Created viewer or null on failure.
	 */
	public static function create( $data ) {
		$sanitized = self::sanitize( $data );

		if ( ! is_email( $sanitized['email'] ) ) {
			return null;
		}

		// Check for duplicate email.
		if ( self::get_by_email( $sanitized['email'] ) ) {
			return null;
		}

		global $wpdb;
		$table = self::table_name();

		$now = current_time( 'mysql' );

		$inserted = $wpdb->insert(
			$table,
			array(
				'email'         => $sanitized['email'],
				'scope'         => $sanitized['scope'],
				'form_ids'      => wp_json_encode( $sanitized['form_ids'] ),
				'enabled'       => $sanitized['enabled'] ? 1 : 0,
				'can_export'    => $sanitized['can_export'] ? 1 : 0,
				'token_version' => 1,
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return null;
		}

		return self::get_by_id( (int) $wpdb->insert_id );
	}

	/**
	 * Update an existing viewer.
	 *
	 * @param int                  $id   Viewer ID.
	 * @param array<string, mixed> $data Viewer data (email, scope, form_ids, enabled).
	 * @return array<string, mixed>|null Updated viewer or null on failure.
	 */
	public static function update( $id, $data ) {
		$id = absint( $id );
		if ( ! $id ) {
			return null;
		}

		$existing = self::get_by_id( $id );
		if ( ! $existing ) {
			return null;
		}

		$sanitized = self::sanitize( $data );

		if ( ! is_email( $sanitized['email'] ) ) {
			return null;
		}

		// Check for duplicate email (but allow same email if it's the current record).
		$duplicate = self::get_by_email( $sanitized['email'] );
		if ( $duplicate && (int) $duplicate['id'] !== $id ) {
			return null;
		}

		global $wpdb;
		$table = self::table_name();

		$wpdb->update(
			$table,
			array(
				'email'      => $sanitized['email'],
				'scope'      => $sanitized['scope'],
				'form_ids'   => wp_json_encode( $sanitized['form_ids'] ),
				'enabled'    => $sanitized['enabled'] ? 1 : 0,
				'can_export' => $sanitized['can_export'] ? 1 : 0,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s', '%d', '%d', '%s' ),
			array( '%d' )
		);

		return self::get_by_id( $id );
	}

	/**
	 * Delete a viewer.
	 *
	 * @param int $id Viewer ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			return false;
		}

		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->delete(
			$table,
			array( 'id' => $id ),
			array( '%d' )
		);

		return $deleted > 0;
	}

	/**
	 * Bump token_version for a viewer (invalidates all active sessions).
	 *
	 * @param int $id Viewer ID.
	 * @return bool
	 */
	public static function bump_token_version( $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			return false;
		}

		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET token_version = token_version + 1, updated_at = %s WHERE id = %d",
				current_time( 'mysql' ),
				$id
			)
		);

		return true;
	}

	/**
	 * Sanitize viewer data.
	 *
	 * @param array<string, mixed> $data Raw data.
	 * @return array{email: string, scope: string, form_ids: array<int>, enabled: bool, can_export: bool}
	 */
	public static function sanitize( $data ) {
		$email = isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '';

		$scope = isset( $data['scope'] ) ? (string) $data['scope'] : 'all';
		if ( ! in_array( $scope, array( 'all', 'forms' ), true ) ) {
			$scope = 'all';
		}

		$form_ids = isset( $data['form_ids'] ) ? $data['form_ids'] : array();
		if ( is_string( $form_ids ) ) {
			$form_ids = json_decode( $form_ids, true );
		}
		if ( ! is_array( $form_ids ) ) {
			$form_ids = array();
		}
		$form_ids = array_map( 'absint', $form_ids );
		$form_ids = array_filter( $form_ids );
		$form_ids = array_values( $form_ids );

		$enabled    = isset( $data['enabled'] ) ? (bool) $data['enabled'] : true;
		// Default on when key omitted (new viewers).
		$can_export = array_key_exists( 'can_export', $data ) ? (bool) $data['can_export'] : true;

		return array(
			'email'      => $email,
			'scope'      => $scope,
			'form_ids'   => $form_ids,
			'enabled'    => $enabled,
			'can_export' => $can_export,
		);
	}

	/**
	 * Serialize a viewer row for JSON API.
	 *
	 * @param array<string, mixed> $row Viewer row.
	 * @return array<string, mixed>
	 */
	public static function serialize( $row ) {
		$form_ids = isset( $row['form_ids'] ) ? json_decode( (string) $row['form_ids'], true ) : array();
		if ( ! is_array( $form_ids ) ) {
			$form_ids = array();
		}

		return array(
			'id'           => (int) ( $row['id'] ?? 0 ),
			'email'        => (string) ( $row['email'] ?? '' ),
			'scope'        => (string) ( $row['scope'] ?? 'all' ),
			'formIds'      => array_map( 'absint', $form_ids ),
			'enabled'      => ! empty( $row['enabled'] ),
			'canExport'    => ! array_key_exists( 'can_export', $row ) || ! empty( $row['can_export'] ),
			'tokenVersion' => (int) ( $row['token_version'] ?? 1 ),
			'createdAt'    => (string) ( $row['created_at'] ?? '' ),
			'updatedAt'    => (string) ( $row['updated_at'] ?? '' ),
		);
	}

	/**
	 * Serialize multiple viewer rows.
	 *
	 * @param array<int, array<string, mixed>> $rows Viewer rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function serialize_list( $rows ) {
		return array_map( array( __CLASS__, 'serialize' ), $rows );
	}
}
