<?php
/**
 * Submission timeline store — unified activity feed (#064 foundation).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin tables; table names from Sobiforms_DB only.

/**
 * CRUD for sobiforms_submission_timeline.
 */
final class Sobiforms_Submission_Timeline {

	const EVENT_NOTE       = 'note';
	const EVENT_TAG        = 'tag';
	const EVENT_STATUS     = 'status_change';
	const EVENT_REPLY_SENT = 'reply_sent';

	/**
	 * @return string
	 */
	public static function table_name() {
		return Sobiforms_DB::timeline_table_name();
	}

	/**
	 * Insert a timeline event.
	 *
	 * @param int                  $submission_id Submission ID.
	 * @param string               $event_type    Event type slug.
	 * @param array<string, mixed> $payload       Event payload.
	 * @param int                  $user_id       Acting user ID (0 = system/migration).
	 * @return int|false Insert ID or false.
	 */
	public static function insert_event( $submission_id, $event_type, array $payload, $user_id = 0 ) {
		$submission_id = absint( $submission_id );
		$event_type    = sanitize_key( (string) $event_type );
		$user_id       = absint( $user_id );

		if ( ! $submission_id || '' === $event_type ) {
			return false;
		}

		$encoded = wp_json_encode( $payload );
		if ( ! is_string( $encoded ) ) {
			return false;
		}

		global $wpdb;

		$inserted = $wpdb->insert(
			self::table_name(),
			array(
				'submission_id' => $submission_id,
				'user_id'       => $user_id,
				'event_type'    => $event_type,
				'payload'       => $encoded,
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * List timeline events for a submission (newest first).
	 *
	 * @param int $submission_id Submission ID.
	 * @param int $limit         Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_by_submission( $submission_id, $limit = 100 ) {
		$submission_id = absint( $submission_id );
		$limit         = max( 1, min( 500, absint( $limit ) ) );

		if ( ! $submission_id ) {
			return array();
		}

		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE submission_id = %d ORDER BY created_at DESC, id DESC LIMIT %d",
				$submission_id,
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Pro tier: append a new note event and mirror admin_note to the latest body.
	 *
	 * @param int    $submission_id Submission ID.
	 * @param string $body          Note body.
	 * @return int|false Insert ID or false.
	 */
	public static function append_pro_note( $submission_id, $body ) {
		$submission_id = absint( $submission_id );
		if ( ! $submission_id ) {
			return false;
		}

		$body = self::sanitize_note_body( $body );
		if ( '' === trim( $body ) ) {
			return false;
		}

		if ( ! Sobiforms_Submission_Store::get_by_id( $submission_id ) ) {
			return false;
		}

		$actor   = Sobiforms_Inbox_Actor::current();
		$payload = array_merge(
			array( 'body' => $body ),
			Sobiforms_Inbox_Actor::author_payload_fields( $actor )
		);

		$inserted = self::insert_event(
			$submission_id,
			self::EVENT_NOTE,
			$payload,
			Sobiforms_Inbox_Actor::timeline_user_id( $actor )
		);

		if ( ! $inserted ) {
			return false;
		}

		if ( ! self::mirror_admin_note_column( $submission_id, $body ) ) {
			return false;
		}

		return $inserted;
	}

	/**
	 * Free tier: upsert the editable admin note on the timeline and mirror admin_note.
	 *
	 * @param int    $submission_id Submission ID.
	 * @param string $body          Note body.
	 * @return bool
	 */
	public static function upsert_free_note( $submission_id, $body ) {
		$submission_id = absint( $submission_id );
		if ( ! $submission_id ) {
			return false;
		}

		$body = self::sanitize_note_body( $body );

		if ( ! Sobiforms_Submission_Store::get_by_id( $submission_id ) ) {
			return false;
		}

		global $wpdb;
		$table   = self::table_name();
		$payload = wp_json_encode( array( 'body' => $body ) );
		if ( ! is_string( $payload ) ) {
			return false;
		}

		$user_id     = get_current_user_id();
		$note_row_id = self::get_free_note_row_id( $submission_id );

		if ( $note_row_id ) {
			$updated = $wpdb->update(
				$table,
				array(
					'user_id' => $user_id,
					'payload' => $payload,
				),
				array( 'id' => $note_row_id ),
				array( '%d', '%s' ),
				array( '%d' )
			);
		} else {
			$updated = $wpdb->insert(
				$table,
				array(
					'submission_id' => $submission_id,
					'user_id'       => $user_id,
					'event_type'    => self::EVENT_NOTE,
					'payload'       => $payload,
					'created_at'    => current_time( 'mysql' ),
				),
				array( '%d', '%d', '%s', '%s', '%s' )
			);
		}

		if ( false === $updated ) {
			return false;
		}

		return self::mirror_admin_note_column( $submission_id, $body );
	}

	/**
	 * Migration helper: insert a note event from legacy admin_note.
	 *
	 * @param int    $submission_id Submission ID.
	 * @param string $body          Note body.
	 * @param int    $user_id       User ID (0 for migrated rows).
	 * @return int|false
	 */
	public static function insert_migrated_note( $submission_id, $body, $user_id = 0 ) {
		$body = self::sanitize_note_body( $body );
		if ( '' === trim( $body ) ) {
			return false;
		}

		return self::insert_event(
			$submission_id,
			self::EVENT_NOTE,
			array( 'body' => $body ),
			$user_id
		);
	}

	/**
	 * Record a reply_sent timeline event.
	 *
	 * @param int                  $submission_id Submission ID.
	 * @param array<string, mixed> $payload       Reply metadata (to, subject, mail_log_id, etc.).
	 * @param int|null             $user_id       Acting user ID; null = current WP user; 0 = portal/system.
	 * @return int|false Insert ID or false.
	 */
	public static function record_reply_sent( $submission_id, array $payload, $user_id = null ) {
		$submission_id = absint( $submission_id );
		if ( ! $submission_id ) {
			return false;
		}

		if ( null === $user_id ) {
			$user_id = get_current_user_id();
		} else {
			$user_id = absint( $user_id );
		}

		$sanitized = array(
			'to'          => sanitize_email( (string) ( $payload['to'] ?? '' ) ),
			'subject'     => sanitize_text_field( (string) ( $payload['subject'] ?? '' ) ),
			'mail_log_id' => absint( $payload['mail_log_id'] ?? 0 ),
			'body'        => self::sanitize_reply_body_for_timeline( (string) ( $payload['body'] ?? '' ) ),
		);

		if ( ! empty( $payload['authorEmail'] ) ) {
			$sanitized['authorEmail'] = sanitize_email( (string) $payload['authorEmail'] );
		}
		if ( ! empty( $payload['authorName'] ) ) {
			$sanitized['authorName'] = sanitize_text_field( (string) $payload['authorName'] );
		}

		return self::insert_event(
			$submission_id,
			self::EVENT_REPLY_SENT,
			$sanitized,
			$user_id
		);
	}

	/**
	 * Plain-text reply body for durable timeline display (survives mail-log purge).
	 *
	 * @param string $body Raw or HTML body.
	 * @return string
	 */
	public static function sanitize_reply_body_for_timeline( $body ) {
		$text = wp_strip_all_tags( html_entity_decode( (string) $body, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", (string) $text );
		return sanitize_textarea_field( trim( (string) $text ) );
	}

	/**
	 * Submission IDs among $ids that have at least one event of $event_type.
	 *
	 * @param int[]  $submission_ids Submission IDs.
	 * @param string $event_type     Event type slug.
	 * @return array<int, true> Map of submission_id => true.
	 */
	public static function map_submissions_with_event_type( array $submission_ids, $event_type ) {
		$event_type = sanitize_key( (string) $event_type );
		$ids        = array_values(
			array_unique(
				array_filter(
					array_map( 'absint', $submission_ids )
				)
			)
		);

		if ( ! $event_type || empty( $ids ) ) {
			return array();
		}

		global $wpdb;
		$table        = self::table_name();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$params       = array_merge( array( $event_type ), $ids );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$sql = call_user_func_array(
			array( $wpdb, 'prepare' ),
			array_merge(
				array( "SELECT DISTINCT submission_id FROM {$table} WHERE event_type = %s AND submission_id IN ({$placeholders})" ),
				$params
			)
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $sql ? $wpdb->get_col( $sql ) : array();
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$map = array();
		foreach ( $rows as $id ) {
			$map[ (int) $id ] = true;
		}

		return $map;
	}

	/**
	 * Downgrade helper: copy the latest timeline note body into admin_note.
	 *
	 * @param int $submission_id Submission ID.
	 * @return bool
	 */
	public static function mirror_latest_note_to_admin_note( $submission_id ) {
		$submission_id = absint( $submission_id );
		if ( ! $submission_id ) {
			return false;
		}

		$body = self::get_latest_note_body( $submission_id );
		if ( null === $body ) {
			return self::mirror_admin_note_column( $submission_id, '' );
		}

		return self::mirror_admin_note_column( $submission_id, $body );
	}

	/**
	 * Downgrade helper: mirror latest note for every submission with timeline notes.
	 *
	 * @return int Number of submissions updated.
	 */
	public static function mirror_all_latest_notes_to_admin_notes() {
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$submission_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT submission_id FROM {$table} WHERE event_type = %s",
				self::EVENT_NOTE
			)
		);

		$count = 0;
		foreach ( (array) $submission_ids as $submission_id ) {
			if ( self::mirror_latest_note_to_admin_note( (int) $submission_id ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Sanitize note body text for storage.
	 *
	 * @param string $body Raw note body.
	 * @return string
	 */
	public static function sanitize_note_body( $body ) {
		$body = sanitize_textarea_field( (string) $body );
		if ( strlen( $body ) > Sobiforms_Submission_Store::MAX_NOTE_LENGTH ) {
			$body = substr( $body, 0, Sobiforms_Submission_Store::MAX_NOTE_LENGTH );
		}

		return $body;
	}

	/**
	 * Decode note body from a stored payload JSON string.
	 *
	 * @param string $payload_json Stored payload.
	 * @return string
	 */
	public static function decode_note_body( $payload_json ) {
		$decoded = json_decode( (string) $payload_json, true );
		if ( ! is_array( $decoded ) ) {
			return '';
		}

		return sanitize_textarea_field( (string) ( $decoded['body'] ?? '' ) );
	}

	/**
	 * @param int $submission_id Submission ID.
	 * @return string|null Null when no note events exist.
	 */
	public static function get_latest_note_body( $submission_id ) {
		$row = self::get_latest_note_row( $submission_id );
		if ( ! $row ) {
			return null;
		}

		return self::decode_note_body( (string) ( $row['payload'] ?? '' ) );
	}

	/**
	 * @param int $submission_id Submission ID.
	 * @return array<string, mixed>|null
	 */
	private static function get_latest_note_row( $submission_id ) {
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE submission_id = %d AND event_type = %s ORDER BY created_at DESC, id DESC LIMIT 1",
				absint( $submission_id ),
				self::EVENT_NOTE
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Row ID used for Free single-note upsert (latest note event).
	 *
	 * @param int $submission_id Submission ID.
	 * @return int
	 */
	private static function get_free_note_row_id( $submission_id ) {
		$row = self::get_latest_note_row( $submission_id );

		return $row ? (int) ( $row['id'] ?? 0 ) : 0;
	}

	/**
	 * @param int    $submission_id Submission ID.
	 * @param string $body          Note body.
	 * @return bool
	 */
	private static function mirror_admin_note_column( $submission_id, $body ) {
		global $wpdb;

		$updated = $wpdb->update(
			Sobiforms_DB::table_name(),
			array( 'admin_note' => $body ),
			array( 'id' => absint( $submission_id ) ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return false;
		}

		if ( 0 === (int) $updated ) {
			$row = Sobiforms_Submission_Store::get_by_id( $submission_id );
			if ( ! $row ) {
				return false;
			}

			$stored = isset( $row['admin_note'] ) ? (string) $row['admin_note'] : '';

			return $stored === $body;
		}

		return true;
	}
}
