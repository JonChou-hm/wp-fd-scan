<?php
/**
 * Failed webhook dispatch log (payload snapshots for Retry).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin tables; table names come from Sobiforms_DB only.

/**
 * CRUD for wp_sobiforms_webhook_logs.
 */
class Sobiforms_Webhook_Log {

	const RETENTION_DAYS = 30;
	const STATUS_FAILED   = 'failed';
	const STATUS_RESOLVED = 'resolved';
	const STATUS_SKIPPED  = 'skipped';
	const STATUS_WARNING  = 'warning';

	/**
	 * Insert a row when webhook delivery fails.
	 *
	 * @param array<string, mixed> $args form_id, submission_id (optional), destination_url, payload (array), http_status (optional), error_message (optional).
	 * @return int|false Log row ID.
	 */
	public static function insert_failure( $args ) {
		$form_id = absint( $args['form_id'] ?? 0 );
		if ( ! $form_id ) {
			return false;
		}

		$destination_url = isset( $args['destination_url'] ) ? esc_url_raw( (string) $args['destination_url'] ) : '';
		if ( '' === $destination_url ) {
			return false;
		}

		$payload = $args['payload'] ?? array();
		if ( ! is_array( $payload ) ) {
			$payload = array();
		}

		$request_meta = $args['request_meta'] ?? null;
		if ( is_array( $request_meta ) && ! empty( $request_meta ) ) {
			$payload = self::wrap_payload_for_storage( $payload, $request_meta );
		}

		$payload_json = wp_json_encode( $payload );
		if ( ! is_string( $payload_json ) ) {
			$payload_json = '{}';
		}

		$submission_id = isset( $args['submission_id'] ) ? absint( $args['submission_id'] ) : 0;
		$http_status   = isset( $args['http_status'] ) && is_numeric( $args['http_status'] ) ? (int) $args['http_status'] : null;

		$error_message = isset( $args['error_message'] ) ? (string) $args['error_message'] : __( 'Webhook delivery failed.', 'sobi-forms' );
		if ( '' === $error_message ) {
			$error_message = __( 'Webhook delivery failed.', 'sobi-forms' );
		}

		$error_code = self::derive_error_code( $error_message, $http_status );

		global $wpdb;

		$row = array(
			'form_id'         => $form_id,
			'destination_url' => $destination_url,
			'payload'         => $payload_json,
			'error_code'      => $error_code,
			'error_message'   => sanitize_textarea_field( $error_message ),
			'status'          => self::STATUS_FAILED,
			'created_at'      => current_time( 'mysql' ),
		);
		$format = array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' );

		if ( $submission_id > 0 ) {
			$row['submission_id'] = $submission_id;
			$format[]             = '%d';
		}

		if ( null !== $http_status && $http_status > 0 ) {
			$row['http_status'] = $http_status;
			$format[]           = '%d';
		}

		$inserted = $wpdb->insert(
			Sobiforms_DB::webhook_logs_table_name(),
			$row,
			$format
		);

		if ( ! $inserted ) {
			return false;
		}

		self::purge_older_than_days( self::RETENTION_DAYS );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Insert a skipped connector row (e.g. invalid email — no API call).
	 *
	 * @param array<string, mixed> $args form_id, submission_id (optional), destination_url, error_message, request_meta (optional).
	 * @return int|false Log row ID.
	 */
	public static function insert_skipped( $args ) {
		return self::insert_connector_row( self::STATUS_SKIPPED, $args, 'brevo_skipped' );
	}

	/**
	 * Insert a warning row (API success with omitted attributes).
	 *
	 * @param array<string, mixed> $args form_id, submission_id (optional), destination_url, error_message, request_meta (optional).
	 * @return int|false Log row ID.
	 */
	public static function insert_warning( $args ) {
		return self::insert_connector_row( self::STATUS_WARNING, $args, 'brevo_warning' );
	}

	/**
	 * Shared insert for skipped / warning Brevo (and future connector) log rows.
	 *
	 * @param string               $status     Log status slug.
	 * @param array<string, mixed> $args       Row args.
	 * @param string               $error_code Default error code.
	 * @return int|false
	 */
	private static function insert_connector_row( $status, $args, $error_code ) {
		$form_id = absint( $args['form_id'] ?? 0 );
		if ( ! $form_id ) {
			return false;
		}

		$destination_url = isset( $args['destination_url'] ) ? esc_url_raw( (string) $args['destination_url'] ) : '';
		if ( '' === $destination_url ) {
			return false;
		}

		$payload      = array();
		$request_meta = $args['request_meta'] ?? null;
		if ( is_array( $request_meta ) && ! empty( $request_meta ) ) {
			$payload = self::wrap_payload_for_storage( array(), $request_meta );
		}

		$payload_json = wp_json_encode( $payload );
		if ( ! is_string( $payload_json ) ) {
			$payload_json = '{}';
		}

		$submission_id = isset( $args['submission_id'] ) ? absint( $args['submission_id'] ) : 0;
		$error_message = isset( $args['error_message'] ) ? (string) $args['error_message'] : '';
		if ( '' === $error_message ) {
			$error_message = __( 'Automation skipped.', 'sobi-forms' );
		}

		global $wpdb;

		$row = array(
			'form_id'         => $form_id,
			'destination_url' => $destination_url,
			'payload'         => $payload_json,
			'error_code'      => sanitize_key( $error_code ),
			'error_message'   => sanitize_textarea_field( $error_message ),
			'status'          => sanitize_key( $status ),
			'created_at'      => current_time( 'mysql' ),
		);
		$format = array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' );

		if ( $submission_id > 0 ) {
			$row['submission_id'] = $submission_id;
			$format[]             = '%d';
		}

		$inserted = $wpdb->insert(
			Sobiforms_DB::webhook_logs_table_name(),
			$row,
			$format
		);

		if ( ! $inserted ) {
			return false;
		}

		self::purge_older_than_days( self::RETENTION_DAYS );

		return (int) $wpdb->insert_id;
	}

	/**
	 * List recent log rows for the admin Logs tab.
	 *
	 * @param int                  $limit Max rows.
	 * @param array<string, mixed> $args  Optional filters: destination_url, exclude_destination_url, destination_url_like, exclude_destination_url_like.
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_recent( $limit = 100, $args = array() ) {
		global $wpdb;

		$logs_table  = Sobiforms_DB::webhook_logs_table_name();
		$forms_table = Sobiforms_DB::forms_table_name();
		$limit       = max( 1, min( 500, absint( $limit ) ) );
		$where       = '1=1';

		if ( ! empty( $args['destination_url'] ) ) {
			$where .= $wpdb->prepare( ' AND l.destination_url = %s', (string) $args['destination_url'] );
		}

		if ( ! empty( $args['exclude_destination_url'] ) ) {
			$where .= $wpdb->prepare( ' AND l.destination_url != %s', (string) $args['exclude_destination_url'] );
		}

		if ( ! empty( $args['destination_url_like'] ) ) {
			$where .= $wpdb->prepare( ' AND l.destination_url LIKE %s', (string) $args['destination_url_like'] );
		}

		if ( ! empty( $args['exclude_destination_url_like'] ) ) {
			$where .= $wpdb->prepare( ' AND l.destination_url NOT LIKE %s', (string) $args['exclude_destination_url_like'] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Admin list; table names from Sobiforms_DB only.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.*, f.title AS form_title
				FROM {$logs_table} l
				LEFT JOIN {$forms_table} f ON f.id = l.form_id
				WHERE {$where}
				ORDER BY l.created_at DESC
				LIMIT %d",
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Load a log row for Retry (admin only).
	 *
	 * @param int $id Log ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_for_retry( $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			return null;
		}

		global $wpdb;

		$table = Sobiforms_DB::webhook_logs_table_name();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Single row by PK; table name from Sobiforms_DB only.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . $table . ' WHERE id = %d',
				$id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $row ) ) {
			return null;
		}

		$decoded = json_decode( (string) ( $row['payload'] ?? '{}' ), true );
		$unwrapped = self::unwrap_payload_for_retry( is_array( $decoded ) ? $decoded : array() );
		$row['payload_array'] = $unwrapped['payload'];
		$row['request_meta']  = $unwrapped['meta'];

		return $row;
	}

	/**
	 * Wrap outbound body with optional request metadata for Retry (automations).
	 *
	 * @param array<string, mixed> $payload Request JSON body.
	 * @param array<string, mixed> $meta    headers, automation_id, etc.
	 * @return array<string, mixed>
	 */
	public static function wrap_payload_for_storage( $payload, $meta ) {
		return array(
			'_sobiforms_log_v1' => $meta,
			'payload'           => is_array( $payload ) ? $payload : array(),
		);
	}

	/**
	 * Restore body + metadata from a stored log payload (backward compatible).
	 *
	 * @param array<string, mixed> $decoded Decoded payload column.
	 * @return array{payload: array<string, mixed>, meta: array<string, mixed>}
	 */
	public static function unwrap_payload_for_retry( $decoded ) {
		if (
			isset( $decoded['_sobiforms_log_v1'], $decoded['payload'] )
			&& is_array( $decoded['payload'] )
		) {
			return array(
				'payload' => $decoded['payload'],
				'meta'    => is_array( $decoded['_sobiforms_log_v1'] ) ? $decoded['_sobiforms_log_v1'] : array(),
			);
		}

		return array(
			'payload' => is_array( $decoded ) ? $decoded : array(),
			'meta'    => array(),
		);
	}

	/**
	 * Mark a log row resolved after successful Retry.
	 *
	 * @param int $id Log ID.
	 */
	public static function mark_resolved( $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			return;
		}

		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin retry status update by PK.
		$wpdb->update(
			Sobiforms_DB::webhook_logs_table_name(),
			array(
				'status'      => self::STATUS_RESOLVED,
				'resolved_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Update error fields when Retry fails again.
	 *
	 * @param int         $id          Log ID.
	 * @param string      $message     Error message.
	 * @param int|null    $http_status HTTP status when available.
	 */
	public static function update_on_retry_failure( $id, $message, $http_status = null ) {
		$id = absint( $id );
		if ( ! $id ) {
			return;
		}

		if ( '' === $message ) {
			$message = __( 'Webhook delivery failed.', 'sobi-forms' );
		}

		global $wpdb;

		$data = array(
			'error_code'    => self::derive_error_code( $message, $http_status ),
			'error_message' => sanitize_textarea_field( $message ),
		);
		$format = array( '%s', '%s' );

		if ( null !== $http_status && $http_status > 0 ) {
			$data['http_status'] = $http_status;
			$format[]            = '%d';
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin retry failure update by PK.
		$wpdb->update(
			Sobiforms_DB::webhook_logs_table_name(),
			$data,
			array( 'id' => $id ),
			$format,
			array( '%d' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Delete rows older than N days (indexed on created_at).
	 *
	 * @param int $days Retention window.
	 */
	public static function purge_older_than_days( $days ) {
		$days = max( 1, absint( $days ) );

		global $wpdb;

		$table  = Sobiforms_DB::webhook_logs_table_name();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Retention prune; table name from Sobiforms_DB only.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM ' . $table . ' WHERE created_at < %s',
				$cutoff
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Derive a stable error slug from transport message and optional HTTP status.
	 *
	 * @param string   $message     Full error text.
	 * @param int|null $http_status HTTP response code when available.
	 * @return string
	 */
	public static function derive_error_code( $message, $http_status = null ) {
		if ( null !== $http_status && $http_status >= 400 ) {
			return 'http_' . $http_status;
		}

		$lower = strtolower( (string) $message );

		if (
			false !== strpos( $lower, 'timeout' )
			|| false !== strpos( $lower, 'timed out' )
		) {
			return 'timeout';
		}

		if (
			false !== strpos( $lower, 'could not resolve' )
			|| false !== strpos( $lower, 'connection' )
			|| false !== strpos( $lower, 'curl error' )
		) {
			return 'connection_error';
		}

		if (
			false !== strpos( $lower, 'valid webhook url' )
			|| false !== strpos( $lower, 'invalid url' )
		) {
			return 'invalid_url';
		}

		return 'unknown';
	}

	/**
	 * Human-readable response label for the Logs table.
	 *
	 * @param array<string, mixed> $row Log row.
	 * @return string
	 */
	public static function response_label( $row ) {
		$http_status = isset( $row['http_status'] ) ? (int) $row['http_status'] : 0;
		if ( $http_status >= 100 ) {
			return (string) $http_status;
		}

		return (string) ( $row['error_code'] ?? 'unknown' );
	}
}
