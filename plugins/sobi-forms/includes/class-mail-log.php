<?php
/**
 * Failed outbound mail log (snapshots for Retry).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin tables; table names come from Sobiforms_DB only.

/**
 * CRUD for wp_sobiforms_mail_logs.
 */
class Sobiforms_Mail_Log {

	const RETENTION_DAYS = 30;
	const STATUS_FAILED  = 'failed';
	const STATUS_RESOLVED = 'resolved';
	const STATUS_SENT    = 'sent';

	/**
	 * Allowed mail types for the mail log.
	 *
	 * @return string[]
	 */
	public static function get_allowed_mail_types() {
		return array( 'notification', 'confirmation', 'inbox_reply' );
	}

	/**
	 * Sanitize mail type to allowed values.
	 *
	 * @param string $mail_type Raw mail type.
	 * @return string
	 */
	public static function sanitize_mail_type( $mail_type ) {
		$mail_type = sanitize_key( $mail_type );
		if ( in_array( $mail_type, self::get_allowed_mail_types(), true ) ) {
			return $mail_type;
		}
		return 'notification';
	}

	/**
	 * Insert a row when transport delivery fails.
	 *
	 * @param array<string, mixed> $args form_id, submission_id (optional), mail_type, recipient, subject, body, headers (array), error_message (optional).
	 * @return int|false Log row ID.
	 */
	public static function insert_failure( $args ) {
		$form_id = absint( $args['form_id'] ?? 0 );
		if ( ! $form_id ) {
			return false;
		}

		$mail_type = self::sanitize_mail_type( $args['mail_type'] ?? 'notification' );

		$submission_id = isset( $args['submission_id'] ) ? absint( $args['submission_id'] ) : 0;
		$recipient       = sanitize_text_field( (string) ( $args['recipient'] ?? '' ) );
		$subject         = (string) ( $args['subject'] ?? '' );
		$body            = (string) ( $args['body'] ?? '' );
		$headers         = $args['headers'] ?? array();
		if ( ! is_array( $headers ) ) {
			$headers = array();
		}

		$error_message = isset( $args['error_message'] ) ? (string) $args['error_message'] : Sobiforms_Mail::get_last_error();
		if ( '' === $error_message ) {
			$error_message = __( 'Email delivery failed.', 'sobi-forms' );
		}

		$headers_json = wp_json_encode( array_values( $headers ) );
		if ( false === $headers_json ) {
			$headers_json = '[]';
		}

		global $wpdb;

		$row = array(
			'form_id' => $form_id,
		);
		$format = array( '%d' );

		if ( $submission_id > 0 ) {
			$row['submission_id'] = $submission_id;
			$format[]             = '%d';
		}

		$row = array_merge(
			$row,
			array(
				'mail_type'     => $mail_type,
				'recipient'     => $recipient,
				'subject'       => $subject,
				'body'          => $body,
				'headers'       => $headers_json,
				'error_code'    => self::derive_error_code( $error_message ),
				'error_message' => sanitize_textarea_field( $error_message ),
				'transport'     => self::detect_transport(),
				'status'        => self::STATUS_FAILED,
				'created_at'    => current_time( 'mysql' ),
			)
		);
		$format = array_merge( $format, array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );

		$inserted = $wpdb->insert(
			Sobiforms_DB::mail_logs_table_name(),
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
	 * Insert a row for a successful mail delivery.
	 *
	 * @param array<string, mixed> $args form_id, submission_id (optional), mail_type, recipient, subject, body, headers (array).
	 * @return int|false Log row ID.
	 */
	public static function insert_success( $args ) {
		$form_id = absint( $args['form_id'] ?? 0 );
		if ( ! $form_id ) {
			return false;
		}

		$mail_type     = self::sanitize_mail_type( $args['mail_type'] ?? 'notification' );
		$submission_id = isset( $args['submission_id'] ) ? absint( $args['submission_id'] ) : 0;
		$recipient     = sanitize_text_field( (string) ( $args['recipient'] ?? '' ) );
		$subject       = (string) ( $args['subject'] ?? '' );
		$body          = (string) ( $args['body'] ?? '' );
		$headers       = $args['headers'] ?? array();
		if ( ! is_array( $headers ) ) {
			$headers = array();
		}

		$headers_json = wp_json_encode( array_values( $headers ) );
		if ( false === $headers_json ) {
			$headers_json = '[]';
		}

		global $wpdb;

		$row = array(
			'form_id' => $form_id,
		);
		$format = array( '%d' );

		if ( $submission_id > 0 ) {
			$row['submission_id'] = $submission_id;
			$format[]             = '%d';
		}

		$row = array_merge(
			$row,
			array(
				'mail_type'     => $mail_type,
				'recipient'     => $recipient,
				'subject'       => $subject,
				'body'          => $body,
				'headers'       => $headers_json,
				'error_code'    => '',
				'error_message' => '',
				'transport'     => self::detect_transport(),
				'status'        => self::STATUS_SENT,
				'created_at'    => current_time( 'mysql' ),
			)
		);
		$format = array_merge( $format, array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );

		$inserted = $wpdb->insert(
			Sobiforms_DB::mail_logs_table_name(),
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
	 * @param int $limit Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_recent( $limit = 100 ) {
		global $wpdb;

		$logs_table  = Sobiforms_DB::mail_logs_table_name();
		$forms_table = Sobiforms_DB::forms_table_name();
		$limit       = max( 1, min( 500, absint( $limit ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin list; small result set.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.*, f.title AS form_title
				FROM {$logs_table} l
				LEFT JOIN {$forms_table} f ON f.id = l.form_id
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

		$table = Sobiforms_DB::mail_logs_table_name();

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

		$decoded              = json_decode( (string) ( $row['headers'] ?? '[]' ), true );
		$row['headers_array'] = is_array( $decoded ) ? $decoded : array();

		return $row;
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
			Sobiforms_DB::mail_logs_table_name(),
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
	 * @param int    $id      Log ID.
	 * @param string $message Transport error message.
	 */
	public static function update_on_retry_failure( $id, $message ) {
		$id = absint( $id );
		if ( ! $id ) {
			return;
		}

		if ( '' === $message ) {
			$message = __( 'Email delivery failed.', 'sobi-forms' );
		}

		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin retry failure update by PK.
		$wpdb->update(
			Sobiforms_DB::mail_logs_table_name(),
			array(
				'error_code'    => self::derive_error_code( $message ),
				'error_message' => sanitize_textarea_field( $message ),
				'transport'     => self::detect_transport(),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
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

		$table  = Sobiforms_DB::mail_logs_table_name();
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
	 * Derive a stable error slug from a transport message.
	 *
	 * @param string $message Full error text.
	 * @return string
	 */
	public static function derive_error_code( $message ) {
		$lower = strtolower( (string) $message );

		if (
			false !== strpos( $lower, 'authentication' )
			|| false !== strpos( $lower, 'auth failed' )
			|| false !== strpos( $lower, '535' )
			|| false !== strpos( $lower, 'username and password' )
		) {
			return 'smtp_auth';
		}

		if (
			false !== strpos( $lower, 'timeout' )
			|| false !== strpos( $lower, 'timed out' )
			|| false !== strpos( $lower, 'could not connect' )
		) {
			return 'connection_timeout';
		}

		if (
			false !== strpos( $lower, 'recipient' )
			|| false !== strpos( $lower, 'mailbox' )
			|| false !== strpos( $lower, '550' )
			|| false !== strpos( $lower, '553' )
			|| false !== strpos( $lower, 'invalid address' )
		) {
			return 'invalid_recipient';
		}

		return 'unknown';
	}

	/**
	 * Which transport was active when the failure occurred.
	 *
	 * @return string smtp|wp_mail
	 */
	public static function detect_transport() {
		return Sobiforms_Smtp::get_active_account() ? 'smtp' : 'wp_mail';
	}

	/**
	 * Human-readable mail type label.
	 *
	 * @param string $mail_type notification|confirmation|inbox_reply.
	 * @return string
	 */
	public static function mail_type_label( $mail_type ) {
		if ( 'confirmation' === $mail_type ) {
			return __( 'Confirmation', 'sobi-forms' );
		}

		if ( 'inbox_reply' === $mail_type ) {
			return __( 'Inbox reply', 'sobi-forms' );
		}

		return __( 'Notification', 'sobi-forms' );
	}
}
