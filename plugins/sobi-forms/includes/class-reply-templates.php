<?php
/**
 * Reply templates store for inbox Pro replies (#064).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin tables; table names from Sobiforms_DB only.

/**
 * CRUD for sobiforms_reply_templates.
 */
final class Sobiforms_Reply_Templates {

	const MAX_TITLE_LENGTH   = 255;
	const MAX_SUBJECT_LENGTH = 500;

	/**
	 * @return string
	 */
	public static function table_name() {
		return Sobiforms_DB::reply_templates_table_name();
	}

	/**
	 * List all templates for a form (sorted by sort_order, id).
	 *
	 * @param int $form_id Form ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_by_form( $form_id ) {
		$form_id = absint( $form_id );
		if ( ! $form_id ) {
			return array();
		}

		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE form_id = %d ORDER BY sort_order ASC, id ASC",
				$form_id
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * List all reply templates (sorted by form_id, sort_order, id).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_all() {
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT * FROM {$table} ORDER BY form_id ASC, sort_order ASC, id ASC",
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get a single template by ID.
	 *
	 * @param int $id Template ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id ) {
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
	 * Create a new reply template.
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<string, mixed> $data    Template data (title, subject, body).
	 * @return array<string, mixed>|null Created template or null on failure.
	 */
	public static function create( $form_id, $data ) {
		$form_id = absint( $form_id );
		if ( ! $form_id ) {
			return null;
		}

		$sanitized = self::sanitize( $data );

		global $wpdb;
		$table = self::table_name();

		$now = current_time( 'mysql' );

		// Get next sort_order for this form.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$max_order = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(sort_order) FROM {$table} WHERE form_id = %d",
				$form_id
			)
		);

		$inserted = $wpdb->insert(
			$table,
			array(
				'form_id'    => $form_id,
				'title'      => $sanitized['title'],
				'subject'    => $sanitized['subject'],
				'body'       => $sanitized['body'],
				'sort_order' => $max_order + 1,
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return null;
		}

		return self::get( (int) $wpdb->insert_id );
	}

	/**
	 * Update an existing reply template.
	 *
	 * @param int                  $id   Template ID.
	 * @param array<string, mixed> $data Template data (title, subject, body).
	 * @return array<string, mixed>|null Updated template or null on failure.
	 */
	public static function update( $id, $data ) {
		$id = absint( $id );
		if ( ! $id ) {
			return null;
		}

		$existing = self::get( $id );
		if ( ! $existing ) {
			return null;
		}

		$sanitized = self::sanitize( $data );

		global $wpdb;
		$table = self::table_name();

		$wpdb->update(
			$table,
			array(
				'title'      => $sanitized['title'],
				'subject'    => $sanitized['subject'],
				'body'       => $sanitized['body'],
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		return self::get( $id );
	}

	/**
	 * Delete a reply template.
	 *
	 * @param int $id Template ID.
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
	 * Sanitize template data.
	 *
	 * @param array<string, mixed> $data Raw data.
	 * @return array{title: string, subject: string, body: string}
	 */
	public static function sanitize( $data ) {
		$title = isset( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
		if ( mb_strlen( $title ) > self::MAX_TITLE_LENGTH ) {
			$title = mb_substr( $title, 0, self::MAX_TITLE_LENGTH );
		}

		$subject = isset( $data['subject'] ) ? sanitize_text_field( (string) $data['subject'] ) : '';
		if ( mb_strlen( $subject ) > self::MAX_SUBJECT_LENGTH ) {
			$subject = mb_substr( $subject, 0, self::MAX_SUBJECT_LENGTH );
		}

		// Body is HTML — sanitize with email-safe kses (done at send time; store raw here).
		$body = isset( $data['body'] ) ? (string) $data['body'] : '';

		return array(
			'title'   => $title,
			'subject' => $subject,
			'body'    => $body,
		);
	}

	/**
	 * Serialize a template row for JSON API.
	 *
	 * @param array<string, mixed> $row Template row.
	 * @return array<string, mixed>
	 */
	public static function serialize( $row ) {
		return array(
			'id'        => (int) ( $row['id'] ?? 0 ),
			'formId'    => (int) ( $row['form_id'] ?? 0 ),
			'title'     => (string) ( $row['title'] ?? '' ),
			'subject'   => (string) ( $row['subject'] ?? '' ),
			'body'      => (string) ( $row['body'] ?? '' ),
			'sortOrder' => (int) ( $row['sort_order'] ?? 0 ),
		);
	}

	/**
	 * Serialize multiple template rows.
	 *
	 * @param array<int, array<string, mixed>> $rows Template rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function serialize_list( $rows ) {
		return array_map( array( __CLASS__, 'serialize' ), $rows );
	}
}
