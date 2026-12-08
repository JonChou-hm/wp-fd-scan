<?php
/**
 * CRUD for forms and field schema sanitization.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin tables; table names come from Sobiforms_DB only.

/**
 * Form persistence and validation.
 */
class Sobiforms_Form_Repository {

	const CACHE_GROUP = 'sobiforms';
	const CACHE_TTL   = 3600;

	const ALLOWED_TYPES       = array( 'text', 'email', 'textarea', 'checkbox', 'phone', 'number', 'date', 'select', 'radio', 'url', 'title', 'paragraph', 'page_break', 'hidden', 'file' );
	const MAX_TEXTAREA_LENGTH = 10000;
	const MAX_TEXT_LENGTH     = 255;
	const MAX_URL_LENGTH      = 2048;
	const MAX_FIELD_OPTIONS   = 20;
	const PREFILL_SCALAR_TYPES = array( 'text', 'email', 'phone', 'url', 'number', 'date', 'textarea' );
	const SUCCESS_ACTION_MSG      = 'message';
	const SUCCESS_ACTION_REDIRECT = 'redirect';
	const MAX_SUBMIT_BUTTON_TEXT  = 100;
	const DEFAULT_RETENTION_DAYS  = 90;
	const MAX_CLOSE_LIMIT         = 100000;

	/**
	 * Count all forms.
	 *
	 * @return int
	 */
	public static function count( $search = '' ) {
		global $wpdb;
		$table  = Sobiforms_DB::forms_table_name();
		$search = sanitize_text_field( $search );

		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE title LIKE %s OR slug LIKE %s OR recipient_email LIKE %s",
					$like,
					$like,
					$like
				)
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Get form by ID.
	 *
	 * @param int $id Form ID.
	 * @return array|null
	 */
	public static function get_by_id( $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			return null;
		}

		$cache_key = self::form_cache_key_id( $id );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$table = Sobiforms_DB::forms_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ),
			ARRAY_A
		);

		if ( ! $row ) {
			return null;
		}

		$form = self::hydrate_row( $row );
		self::set_form_cache( $form );

		return $form;
	}

	/**
	 * Get form by slug.
	 *
	 * @param string $slug Form slug.
	 * @return array|null
	 */
	public static function get_by_slug( $slug ) {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return null;
		}

		$cache_key = self::form_cache_key_slug( $slug );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$table = Sobiforms_DB::forms_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s", $slug ),
			ARRAY_A
		);

		if ( ! $row ) {
			return null;
		}

		$form = self::hydrate_row( $row );
		self::set_form_cache( $form );

		return $form;
	}

	/**
	 * Whether a form with this exact title already exists.
	 *
	 * @param string $title Form title.
	 * @return bool
	 */
	public static function title_exists( $title ) {
		$title = sanitize_text_field( (string) $title );
		if ( '' === $title ) {
			return false;
		}

		global $wpdb;
		$table = Sobiforms_DB::forms_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$found = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE title = %s LIMIT 1", $title )
		);

		return null !== $found && false !== $found;
	}

	/**
	 * List all forms.
	 *
	 * @param string $search Optional search on title, slug, or recipient email.
	 * @return array[]
	 */
	public static function get_all( $search = '' ) {
		global $wpdb;
		$table  = Sobiforms_DB::forms_table_name();
		$search = sanitize_text_field( $search );

		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE title LIKE %s OR slug LIKE %s OR recipient_email LIKE %s ORDER BY updated_at DESC, id DESC",
					$like,
					$like,
					$like
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY updated_at DESC, id DESC", ARRAY_A );
		}

		return array_map( array( __CLASS__, 'hydrate_row' ), $rows );
	}

	/**
	 * Lightweight form list for dropdowns and maps (no fields JSON).
	 *
	 * @param string $search Optional search on title or slug.
	 * @return array<int, array{id: int, title: string, slug: string}>
	 */
	public static function get_all_light( $search = '' ) {
		global $wpdb;
		$table  = Sobiforms_DB::forms_table_name();
		$search = sanitize_text_field( $search );

		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, title, slug FROM {$table} WHERE title LIKE %s OR slug LIKE %s ORDER BY title ASC",
					$like,
					$like
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( "SELECT id, title, slug FROM {$table} ORDER BY title ASC", ARRAY_A );
		}

		return array_map(
			static function ( $row ) {
				return array(
					'id'    => (int) $row['id'],
					'title' => (string) $row['title'],
					'slug'  => (string) $row['slug'],
				);
			},
			$rows
		);
	}

	/**
	 * Store hydrated form in object cache (by id and slug).
	 *
	 * @param array $form Hydrated form row.
	 */
	private static function set_form_cache( $form ) {
		if ( empty( $form['id'] ) ) {
			return;
		}

		wp_cache_set( self::form_cache_key_id( (int) $form['id'] ), $form, self::CACHE_GROUP, self::CACHE_TTL );

		if ( ! empty( $form['slug'] ) ) {
			wp_cache_set( self::form_cache_key_slug( (string) $form['slug'] ), $form, self::CACHE_GROUP, self::CACHE_TTL );
		}
	}

	/**
	 * Invalidate cached form rows after create, update, or delete.
	 *
	 * @param int    $id   Form ID.
	 * @param string $slug Form slug (optional).
	 */
	public static function flush_form_cache( $id = 0, $slug = '' ) {
		if ( $id ) {
			wp_cache_delete( self::form_cache_key_id( $id ), self::CACHE_GROUP );
		}
		if ( '' !== $slug ) {
			wp_cache_delete( self::form_cache_key_slug( $slug ), self::CACHE_GROUP );
		}
	}

	/**
	 * @param int $id Form ID.
	 * @return string
	 */
	private static function form_cache_key_id( $id ) {
		return 'form_id_' . absint( $id );
	}

	/**
	 * @param string $slug Form slug.
	 * @return string
	 */
	private static function form_cache_key_slug( $slug ) {
		return 'form_slug_' . sanitize_title( $slug );
	}

	/**
	 * Whether any saved form includes a file upload field.
	 *
	 * @return bool
	 */
	public static function any_form_has_file_fields() {
		foreach ( self::get_all() as $form ) {
			if ( Sobiforms_File_Upload::form_has_file_fields( $form ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Create a new form.
	 *
	 * @param array $data Form data.
	 * @return int|false
	 */
	public static function create( $data ) {
		global $wpdb;

		$fields = self::sanitize_fields_schema( $data['fields'] ?? array() );
		if ( false === $fields ) {
			return false;
		}

		$title = self::normalize_form_title( $data['title'] ?? '' );

		$prepared = self::prepare_actions_and_legacy(
			$data,
			$fields,
			array(
				'new_form_defaults' => ! isset( $data['submission_actions'] ),
			)
		);
		if ( false === $prepared ) {
			return false;
		}

		$automations_prepared = self::prepare_automations_and_legacy( $data, $fields, $prepared );
		if ( false === $automations_prepared ) {
			return false;
		}

		$data             = $automations_prepared['data'];
		$prepared         = $automations_prepared['prepared'];
		$save_submissions = $prepared['save_submissions'];
		$email            = self::sanitize_recipient_emails( $data['recipient_email'] ?? '', true );
		if ( false === $email ) {
			return false;
		}

		$now  = current_time( 'mysql' );
		$slug = self::generate_unique_slug( $title );

		$close_enabled = ! empty( $data['close_enabled'] ) ? 1 : 0;
		$close_at      = null;
		if ( $close_enabled ) {
			$close_at = self::sanitize_close_at( $data['close_at'] ?? '', true );
			if ( false === $close_at ) {
				return false;
			}
		}

		$close_limit_enabled = ! empty( $data['close_limit_enabled'] ) ? 1 : 0;
		$close_limit         = null;
		if ( $close_limit_enabled ) {
			$close_limit = self::sanitize_close_limit( $data['close_limit'] ?? '', true );
			if ( false === $close_limit ) {
				return false;
			}
		}

		$inserted = $wpdb->insert(
			Sobiforms_DB::forms_table_name(),
			array(
				'title'           => $title,
				'slug'            => $slug,
				'recipient_email' => $email,
				'success_message'  => sanitize_text_field(
					$data['success_message'] ?? __( 'Thank you! Your message has been sent.', 'sobi-forms' )
				),
				'error_message'    => sanitize_text_field(
					$data['error_message'] ?? __( 'Something went wrong. Please try again.', 'sobi-forms' )
				),
				'success_action'   => self::sanitize_success_action( $data['success_action'] ?? self::SUCCESS_ACTION_MSG ),
				'redirect_page_id' => self::sanitize_redirect_page_id( $data['redirect_page_id'] ?? 0 ),
				'fields'            => wp_json_encode( $fields ),
				'submit_button_text' => self::sanitize_submit_button_text( $data['submit_button_text'] ?? '' ),
				'save_submissions'   => $save_submissions,
				'retention_days'     => self::sanitize_retention_days( $data['retention_days'] ?? self::DEFAULT_RETENTION_DAYS ),
				'paused'             => ! empty( $data['paused'] ) ? 1 : 0,
				'close_enabled'      => $close_enabled,
				'close_at'           => $close_at,
				'close_limit_enabled' => $close_limit_enabled,
				'close_limit'        => $close_limit,
				'submission_count'   => 0,
				'unavailable_message'  => self::sanitize_unavailable_message( $data['unavailable_message'] ?? '' ),
				'require_login'          => ! empty( $data['require_login'] ) ? 1 : 0,
				'login_required_message' => self::sanitize_login_required_message( $data['login_required_message'] ?? '' ),
				'send_confirmation_email' => ! empty( $data['send_confirmation_email'] ) ? 1 : 0,
				'confirmation_email_field_id' => sanitize_key( $data['confirmation_email_field_id'] ?? '' ),
				'webhook_enabled' => ! empty( $data['webhook_enabled'] ) ? 1 : 0,
				'webhook_url'     => isset( $data['webhook_url'] ) ? (string) $data['webhook_url'] : '',
				'submission_actions' => $prepared['submission_actions'],
				'automations'        => $automations_prepared['automations_json'],
				'is_default'         => 0,
				'created_at'         => $now,
				'updated_at'         => $now),
			array(
				'%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d',
				'%d', '%d', '%s', '%d', '%d', '%d', '%s', '%d', '%s', '%d', '%s',
				'%d', '%s', '%s', '%s', '%d', '%s', '%s',
			)
		);

		if ( $inserted && Sobiforms_File_Upload::form_has_file_fields( array( 'fields' => $fields ) ) ) {
			Sobiforms_File_Upload::clear_upload_web_access_cache();
		}

		if ( $inserted ) {
			self::flush_form_cache( (int) $wpdb->insert_id, $slug );
		}

		return $inserted ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update an existing form.
	 *
	 * @param int   $id   Form ID.
	 * @param array $data Form data.
	 * @return bool
	 */
	public static function update( $id, $data ) {
		global $wpdb;

		$existing = self::get_by_id( $id );
		if ( ! $existing ) {
			return false;
		}

		$fields = self::sanitize_fields_schema( $data['fields'] ?? array() );
		if ( false === $fields ) {
			return false;
		}

		$title = self::normalize_form_title( $data['title'] ?? '' );

		$close_enabled = ! empty( $data['close_enabled'] ) ? 1 : 0;
		if ( $close_enabled ) {
			$close_at = self::sanitize_close_at( $data['close_at'] ?? '', true );
			if ( false === $close_at ) {
				return false;
			}
		} else {
			$close_at = null;
		}

		$close_limit_enabled = ! empty( $data['close_limit_enabled'] ) ? 1 : 0;
		if ( $close_limit_enabled ) {
			$close_limit = self::sanitize_close_limit( $data['close_limit'] ?? '', true );
			if ( false === $close_limit ) {
				return false;
			}
		} else {
			$close_limit = null;
		}

		$prepared = self::prepare_actions_and_legacy( $data, $fields );
		if ( false === $prepared ) {
			return false;
		}

		$automations_prepared = self::prepare_automations_and_legacy( $data, $fields, $prepared );
		if ( false === $automations_prepared ) {
			return false;
		}

		$data             = $automations_prepared['data'];
		$prepared         = $automations_prepared['prepared'];
		$save_submissions = $prepared['save_submissions'];
		$email            = self::sanitize_recipient_emails( $data['recipient_email'] ?? '', true );
		if ( false === $email ) {
			return false;
		}

		// Slug is assigned on create and preserved on update (embedded shortcodes stay valid).
		$slug = isset( $existing['slug'] ) ? (string) $existing['slug'] : '';
		if ( '' === $slug ) {
			$slug = self::generate_unique_slug( $title, $id );
		}

		$updated = $wpdb->update(
			Sobiforms_DB::forms_table_name(),
			array(
				'title'           => $title,
				'slug'            => $slug,
				'recipient_email' => $email,
				'success_message'  => sanitize_text_field( $data['success_message'] ?? '' ),
				'error_message'    => sanitize_text_field( $data['error_message'] ?? '' ),
				'success_action'   => self::sanitize_success_action( $data['success_action'] ?? self::SUCCESS_ACTION_MSG ),
				'redirect_page_id' => self::sanitize_redirect_page_id( $data['redirect_page_id'] ?? 0 ),
				'fields'            => wp_json_encode( $fields ),
				'submit_button_text' => self::sanitize_submit_button_text( $data['submit_button_text'] ?? '' ),
				'save_submissions'   => $save_submissions,
				'retention_days'     => self::sanitize_retention_days( $data['retention_days'] ?? self::DEFAULT_RETENTION_DAYS ),
				'paused'             => ! empty( $data['paused'] ) ? 1 : 0,
				'close_enabled'      => $close_enabled,
				'close_at'           => $close_at,
				'close_limit_enabled' => $close_limit_enabled,
				'close_limit'        => $close_limit,
				'unavailable_message'  => self::sanitize_unavailable_message( $data['unavailable_message'] ?? '' ),
				'require_login'          => ! empty( $data['require_login'] ) ? 1 : 0,
				'login_required_message' => self::sanitize_login_required_message( $data['login_required_message'] ?? '' ),
				'send_confirmation_email' => ! empty( $data['send_confirmation_email'] ) ? 1 : 0,
				'confirmation_email_field_id' => sanitize_key( $data['confirmation_email_field_id'] ?? '' ),
				'webhook_enabled' => ! empty( $data['webhook_enabled'] ) ? 1 : 0,
				'webhook_url'     => isset( $data['webhook_url'] ) ? (string) $data['webhook_url'] : '',
				'submission_actions' => $prepared['submission_actions'],
				'automations'        => $automations_prepared['automations_json'],
				'is_default'         => 0,
				'updated_at'         => current_time( 'mysql' )),
			array( 'id' => $id ),
			array(
				'%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d',
				'%d', '%d', '%s', '%d', '%d', '%s', '%d', '%s', '%d', '%s', '%d',
				'%s', '%s', '%s', '%d', '%s',
			),
			array( '%d' )
		);

		if ( false !== $updated && Sobiforms_File_Upload::form_has_file_fields( array( 'fields' => $fields ) ) ) {
			Sobiforms_File_Upload::clear_upload_web_access_cache();
		}

		if ( false !== $updated ) {
			self::flush_form_cache( $id, $slug );
			if ( ! empty( $existing['slug'] ) && $existing['slug'] !== $slug ) {
				self::flush_form_cache( 0, (string) $existing['slug'] );
			}
		}

		return false !== $updated;
	}

	/**
	 * Delete a form.
	 *
	 * @param int $id Form ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		$existing = self::get_by_id( $id );
		global $wpdb;
		$deleted = $wpdb->delete( Sobiforms_DB::forms_table_name(), array( 'id' => $id ), array( '%d' ) );
		if ( false !== $deleted && $deleted > 0 ) {
			if ( $existing ) {
				self::flush_form_cache( (int) $id, (string) ( $existing['slug'] ?? '' ) );
			} else {
				self::flush_form_cache( (int) $id );
			}
			return true;
		}
		return false;
	}

	/**
	 * Duplicate a form.
	 *
	 * @param int $id Source form ID.
	 * @return int|false
	 */
	public static function duplicate( $id ) {
		$form = self::get_by_id( $id );
		if ( ! $form ) {
			return false;
		}

		return self::create(
			array(
				'title'           => $form['title'] . ' ' . __( '(copy)', 'sobi-forms' ),
				'recipient_email' => $form['recipient_email'],
				'success_message'  => $form['success_message'],
				'error_message'    => $form['error_message'],
				'success_action'   => $form['success_action'],
				'redirect_page_id' => $form['redirect_page_id'],
				'fields'            => $form['fields'],
				'submit_button_text' => $form['submit_button_text'] ?? '',
				'save_submissions'   => $form['save_submissions'] ?? 0,
				'retention_days'     => $form['retention_days'] ?? self::DEFAULT_RETENTION_DAYS,
				'paused'             => $form['paused'] ?? 0,
				'close_enabled'      => $form['close_enabled'] ?? 0,
				'close_at'           => $form['close_at'] ?? null,
				'close_limit_enabled' => $form['close_limit_enabled'] ?? 0,
				'close_limit'        => $form['close_limit'] ?? null,
				'unavailable_message' => $form['unavailable_message'] ?? '',
				'require_login'          => $form['require_login'] ?? 0,
				'login_required_message' => $form['login_required_message'] ?? '',
				'send_confirmation_email' => $form['send_confirmation_email'] ?? 0,
				'confirmation_email_field_id' => $form['confirmation_email_field_id'] ?? '',
				'webhook_enabled' => $form['webhook_enabled'] ?? 0,
				'webhook_url'     => $form['webhook_url'] ?? '',
				'submission_actions' => array(
					'actions' => $form['submission_actions'] ?? Sobiforms_Submission_Actions::default_actions_from_legacy( $form ),
				),
			)
		);
	}

	/**
	 * Whether field IDs are locked in the builder (persisted form).
	 *
	 * @param int $form_id Form ID.
	 * @return bool
	 */
	public static function field_ids_locked( $form_id ) {
		return absint( $form_id ) > 0;
	}

	/**
	 * Default front-end submit button label.
	 *
	 * @return string
	 */
	public static function default_submit_button_text() {
		return __( 'Send', 'sobi-forms' );
	}

	/**
	 * Default title for a new form before the admin renames it.
	 *
	 * @return string
	 */
	public static function default_new_form_title() {
		return __( 'Untitled form', 'sobi-forms' );
	}

	/**
	 * Use default title when the admin leaves the name empty.
	 *
	 * @param string $title Raw form title.
	 * @return string
	 */
	public static function normalize_form_title( $title ) {
		$title = sanitize_text_field( (string) $title );
		if ( '' === $title ) {
			return self::default_new_form_title();
		}

		return $title;
	}

	/**
	 * Whether a form has an active outbound webhook (app on, enabled, URL, not paused).
	 *
	 * @param array $form Form row.
	 * @return bool
	 */
	public static function is_webhook_active( $form ) {
		return class_exists( 'Sobiforms_Webhooks' ) && Sobiforms_Webhooks::is_form_webhook_active( $form );
	}

	/**
	 * Validate a webhook destination URL.
	 *
	 * @param string $raw     Raw URL.
	 * @param bool   $require When true, empty string is invalid.
	 * @return string|false Sanitized URL or false.
	 */
	public static function sanitize_webhook_url( $raw, $require = false ) {
		$url = esc_url_raw( trim( (string) $raw ) );

		if ( '' === $url ) {
			return $require ? false : '';
		}

		if ( ! wp_http_validate_url( $url ) ) {
			return false;
		}

		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}

		/**
		 * Filter webhook destination URL after sanitization.
		 *
		 * @param string $url Sanitized URL.
		 */
		$url = apply_filters( 'sobiforms_webhook_url', $url );

		return is_string( $url ) && '' !== $url ? $url : false;
	}

	/**
	 * Resolved submit button text for display (custom or default).
	 *
	 * @param array $form Form row.
	 * @return string
	 */
	public static function get_submit_button_text( $form ) {
		$text = isset( $form['submit_button_text'] ) ? trim( (string) $form['submit_button_text'] ) : '';

		return '' !== $text ? $text : self::default_submit_button_text();
	}

	/**
	 * Sanitize custom submit button label.
	 *
	 * @param mixed $raw Raw POST value.
	 * @return string
	 */
	public static function sanitize_submit_button_text( $raw ) {
		$text = sanitize_text_field( is_string( $raw ) ? $raw : '' );

		if ( mb_strlen( $text ) > self::MAX_SUBMIT_BUTTON_TEXT ) {
			$text = mb_substr( $text, 0, self::MAX_SUBMIT_BUTTON_TEXT );
		}

		return $text;
	}

	/**
	 * Whitelist post-submit success behavior.
	 *
	 * @param mixed $value Raw action value.
	 * @return string `message` or `redirect`.
	 */
	public static function sanitize_success_action( $value ) {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';
		return self::SUCCESS_ACTION_REDIRECT === $value ? self::SUCCESS_ACTION_REDIRECT : self::SUCCESS_ACTION_MSG;
	}

	/**
	 * Validate a published WordPress page ID for redirect.
	 *
	 * @param mixed $id Page ID.
	 * @return int Valid page ID or 0.
	 */
	public static function sanitize_redirect_page_id( $id ) {
		$id = absint( $id );
		if ( $id <= 0 ) {
			return 0;
		}

		$post = get_post( $id );
		if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status ) {
			return 0;
		}

		return $id;
	}

	/**
	 * Email of the logged-in user creating a form (for new-form defaults only).
	 *
	 * @return string Valid email or empty string.
	 */
	public static function default_creator_recipient_email() {
		$user = wp_get_current_user();
		if ( ! $user || ! $user->ID ) {
			return '';
		}

		$email = sanitize_email( $user->user_email );
		return is_email( $email ) ? $email : '';
	}

	/**
	 * Whether a recipient part is a single {{token}} placeholder (#086).
	 *
	 * @param string $part Trimmed part.
	 * @return bool
	 */
	public static function is_recipient_token( $part ) {
		return (bool) preg_match( '/^\{\{\s*[a-z0-9_.]+\s*\}\}$/i', (string) $part );
	}

	/**
	 * Normalize a recipient token to {{token}} (lowercase, no inner spaces).
	 *
	 * @param string $part Raw token part.
	 * @return string
	 */
	public static function normalize_recipient_token( $part ) {
		if ( ! preg_match( '/^\{\{\s*([a-z0-9_.]+)\s*\}\}$/i', (string) $part, $matches ) ) {
			return '';
		}

		return '{{' . strtolower( $matches[1] ) . '}}';
	}

	/**
	 * Parse, validate, and normalize one or more recipient emails.
	 *
	 * Accepts comma- or semicolon-separated input. Returns a comma-space
	 * separated string for storage and wp_mail(), or false if invalid.
	 *
	 * When $allow_tokens is true, parts like {{acf.agent_email}} are kept
	 * for runtime resolution (#086).
	 *
	 * @param string $raw          Raw recipient field value.
	 * @param bool   $allow_tokens Whether to persist {{token}} parts.
	 * @return string|false
	 */
	public static function sanitize_recipient_emails( $raw, $allow_tokens = false ) {
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( '' === $raw ) {
			return '';
		}

		$parts  = preg_split( '/[;,]+/', $raw );
		$emails = array();
		$seen   = array();

		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}

			if ( $allow_tokens && self::is_recipient_token( $part ) ) {
				$token = self::normalize_recipient_token( $part );
				if ( '' === $token ) {
					return false;
				}
				$key = strtolower( $token );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$emails[]     = $token;
				continue;
			}

			$email = sanitize_email( $part );
			if ( ! is_email( $email ) ) {
				return false;
			}

			$key = strtolower( $email );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$emails[]     = $email;
		}

		if ( empty( $emails ) ) {
			return false;
		}

		return implode( ', ', $emails );
	}

	/**
	 * Sanitize per-form retention days (0 = no auto-delete).
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public static function sanitize_retention_days( $value ) {
		return absint( $value );
	}

	/**
	 * Sanitize visitor message when the form is not accepting submissions.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_unavailable_message( $value ) {
		$message = sanitize_textarea_field( (string) $value );
		if ( strlen( $message ) > 500 ) {
			$message = substr( $message, 0, 500 );
		}
		return $message;
	}

	/**
	 * Sanitize visitor message when login is required and the visitor is a guest.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_login_required_message( $value ) {
		return self::sanitize_unavailable_message( $value );
	}

	/**
	 * Whether this form requires a logged-in WordPress user (#085).
	 *
	 * @param array $form Form row.
	 * @return bool
	 */
	public static function requires_login( $form ) {
		return is_array( $form ) && ! empty( $form['require_login'] );
	}

	/**
	 * Whether a guest is blocked by the require-login gate.
	 * Call only after {@see is_accepting_submissions()} is true.
	 *
	 * @param array $form Form row.
	 * @return bool
	 */
	public static function is_login_required_blocked( $form ) {
		return self::requires_login( $form ) && ! is_user_logged_in();
	}

	/**
	 * Parse admin close datetime (site timezone) for storage.
	 *
	 * @param string $value     Raw datetime-local or SQL string.
	 * @param bool   $required  When true, empty/invalid returns false.
	 * @return string|false|null SQL datetime, null when not required and empty, false when invalid.
	 */
	public static function sanitize_close_at( $value, $required = false ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return $required ? false : null;
		}

		$value = str_replace( 'T', ' ', $value );
		$tz    = wp_timezone();
		$dt    = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $value, $tz );
		if ( ! $dt ) {
			$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $value, $tz );
		}

		if ( ! $dt ) {
			return false;
		}

		return $dt->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Whether the form accepts new submissions (not paused and not past close time).
	 *
	 * @param array $form Form row.
	 * @return bool
	 */
	public static function is_accepting_submissions( $form ) {
		if ( ! is_array( $form ) ) {
			return false;
		}

		if ( ! empty( $form['paused'] ) ) {
			return false;
		}

		if ( ! empty( $form['close_enabled'] ) && ! empty( $form['close_at'] ) ) {
			$close_at = self::parse_close_at( $form['close_at'] );
			if ( $close_at && $close_at <= self::site_now() ) {
				return false;
			}
		}

		if ( ! empty( $form['close_limit_enabled'] ) && ! empty( $form['close_limit'] ) ) {
			$count = isset( $form['submission_count'] ) ? (int) $form['submission_count'] : 0;
			$limit = (int) $form['close_limit'];
			if ( $limit > 0 && $count >= $limit ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Availability label for admin lists (forms table, etc.).
	 *
	 * @param array $form Form row.
	 * @return array{label: string, slug: string, detail: string}
	 */
	public static function get_availability_status( $form ) {
		if ( ! is_array( $form ) ) {
			return array(
				'label'  => '',
				'slug'   => 'active',
				'detail' => '',
			);
		}

		if ( ! empty( $form['paused'] ) ) {
			return array(
				'label'  => __( 'Paused', 'sobi-forms' ),
				'slug'   => 'paused',
				'detail' => '',
			);
		}

		if ( ! empty( $form['close_enabled'] ) && ! empty( $form['close_at'] ) ) {
			$close_at = self::parse_close_at( $form['close_at'] );
			if ( $close_at && $close_at <= self::site_now() ) {
				return array(
					'label'  => __( 'Closed', 'sobi-forms' ),
					'slug'   => 'closed',
					'detail' => '',
				);
			}
		}

		if ( ! empty( $form['close_limit_enabled'] ) && ! empty( $form['close_limit'] ) ) {
			$count = (int) ( $form['submission_count'] ?? 0 );
			$limit = (int) $form['close_limit'];
			if ( $limit > 0 && $count >= $limit ) {
				return array(
					'label'  => __( 'Limit reached', 'sobi-forms' ),
					'slug'   => 'limit',
					'detail' => '',
				);
			}
		}

		$detail_parts = array();

		if ( ! empty( $form['close_enabled'] ) && ! empty( $form['close_at'] ) ) {
			$close_at = self::parse_close_at( $form['close_at'] );
			if ( $close_at && $close_at > self::site_now() ) {
				$detail_parts[] = sprintf(
					/* translators: %s: formatted close datetime */
					__( 'Closes %s', 'sobi-forms' ),
					wp_date( 'M j, Y g:i a', $close_at->getTimestamp() )
				);
			}
		}

		if ( ! empty( $form['close_limit_enabled'] ) && ! empty( $form['close_limit'] ) ) {
			$count = (int) ( $form['submission_count'] ?? 0 );
			$limit = (int) $form['close_limit'];
			if ( $limit > 0 ) {
				$detail_parts[] = sprintf(
					/* translators: 1: current submission count, 2: submission limit */
					__( '%1$d / %2$d submissions', 'sobi-forms' ),
					$count,
					$limit
				);
			}
		}

		return array(
			'label'  => __( 'Active', 'sobi-forms' ),
			'slug'   => 'active',
			'detail' => implode( ' · ', $detail_parts ),
		);
	}

	/**
	 * Atomically reserve one submission slot when a per-form limit is enabled.
	 *
	 * @param int $form_id Form ID.
	 * @return bool|null True when reserved, false when cap reached, null on SQL error.
	 */
	public static function try_reserve_submission_slot( $form_id ) {
		global $wpdb;

		$form_id = absint( $form_id );
		if ( ! $form_id ) {
			return false;
		}

		$table = Sobiforms_DB::forms_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from Sobiforms_DB only.
		$affected = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table}
				SET submission_count = submission_count + 1
				WHERE id = %d
				AND close_limit_enabled = 1
				AND submission_count < close_limit",
				$form_id
			)
		);

		if ( false === $affected ) {
			return null;
		}

		return $affected > 0;
	}

	/**
	 * Sanitize optional submission cap (when enabled).
	 *
	 * @param mixed $raw      Raw limit value.
	 * @param bool  $required Whether a positive integer is required.
	 * @return int|false|null Limit, false when invalid and required, null when empty and optional.
	 */
	public static function sanitize_close_limit( $raw, $required = false ) {
		$limit = absint( $raw );

		if ( $limit < 1 ) {
			return $required ? false : null;
		}

		if ( $limit > self::MAX_CLOSE_LIMIT ) {
			$limit = self::MAX_CLOSE_LIMIT;
		}

		return $limit;
	}

	/**
	 * Message shown when the form is unavailable (custom or default).
	 *
	 * @param array $form Form row.
	 * @return string
	 */
	public static function get_unavailable_message( $form ) {
		$custom = isset( $form['unavailable_message'] ) ? trim( (string) $form['unavailable_message'] ) : '';
		if ( '' !== $custom ) {
			return $custom;
		}

		return __( 'This form is not accepting submissions at the moment.', 'sobi-forms' );
	}

	/**
	 * Message shown when require-login is on and the visitor is a guest.
	 *
	 * @param array $form Form row.
	 * @return string
	 */
	public static function get_login_required_message( $form ) {
		$custom = isset( $form['login_required_message'] ) ? trim( (string) $form['login_required_message'] ) : '';
		if ( '' !== $custom ) {
			return $custom;
		}

		return __( 'Please log in to submit this form.', 'sobi-forms' );
	}

	/**
	 * Format stored close_at for datetime-local input (site timezone).
	 *
	 * @param array $form Form row.
	 * @return string
	 */
	public static function format_close_at_for_input( $form ) {
		$close_at = $form['close_at'] ?? '';
		if ( '' === $close_at || '0000-00-00 00:00:00' === $close_at ) {
			return '';
		}

		$dt = self::parse_close_at( $close_at );
		return $dt ? $dt->format( 'Y-m-d\TH:i' ) : '';
	}

	/**
	 * Current time in the site timezone.
	 *
	 * @return \DateTimeImmutable
	 */
	private static function site_now() {
		return new \DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Parse a stored close_at value in site timezone.
	 *
	 * @param string $stored Stored SQL datetime.
	 * @return \DateTimeImmutable|null
	 */
	private static function parse_close_at( $stored ) {
		$tz = wp_timezone();
		$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) $stored, $tz );

		return $dt ?: null;
	}

	/**
	 * Whether this form stores submissions in the database.
	 *
	 * @param array|int $form_or_id Form row or ID.
	 * @return bool
	 */
	public static function form_saves_submissions( $form_or_id ) {
		if ( is_numeric( $form_or_id ) ) {
			$form = self::get_by_id( absint( $form_or_id ) );
		} else {
			$form = $form_or_id;
		}

		return is_array( $form ) && ! empty( $form['save_submissions'] );
	}

	/**
	 * Whether a form has at least one valid recipient email configured.
	 *
	 * @param array|string $form_or_raw Form row or raw recipient field.
	 * @return bool
	 */
	public static function has_recipient_emails( $form_or_raw ) {
		$raw = is_array( $form_or_raw ) ? ( $form_or_raw['recipient_email'] ?? '' ) : $form_or_raw;
		$parsed = self::sanitize_recipient_emails( $raw, true );

		return is_string( $parsed ) && '' !== $parsed;
	}

	/**
	 * Whether a form has conditional recipient routing rules stored.
	 *
	 * @param array $form Hydrated form row.
	 * @return bool
	 */
	public static function has_recipient_routing( $form ) {
		if ( ! is_array( $form ) ) {
			return false;
		}

		return Sobiforms_Submission_Actions::form_has_recipient_routing( $form );
	}

	/**
	 * Whether this form sends a visitor confirmation email after submit.
	 *
	 * @param array $form Form row.
	 * @return bool
	 */
	public static function form_sends_confirmation( $form ) {
		return is_array( $form )
			&& ! empty( $form['send_confirmation_email'] )
			&& '' !== sanitize_key( $form['confirmation_email_field_id'] ?? '' );
	}

	/**
	 * Email-type fields from a form schema.
	 *
	 * @param array $form_or_fields Form row or sanitized fields array.
	 * @return array[]
	 */
	public static function get_email_fields( $form_or_fields ) {
		$fields = is_array( $form_or_fields ) && isset( $form_or_fields['fields'] )
			? $form_or_fields['fields']
			: $form_or_fields;

		if ( ! is_array( $fields ) ) {
			return array();
		}

		$email_fields = array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || 'email' !== ( $field['type'] ?? '' ) ) {
				continue;
			}
			$id = sanitize_key( $field['id'] ?? '' );
			if ( '' === $id ) {
				continue;
			}
			$email_fields[] = $field;
		}

		return $email_fields;
	}

	/**
	 * Whether the schema includes a required email field.
	 *
	 * @param array $form_or_fields Form row or sanitized fields array.
	 * @return bool
	 */
	public static function form_has_required_email_field( $form_or_fields ) {
		foreach ( self::get_email_fields( $form_or_fields ) as $field ) {
			if ( ! empty( $field['required'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a field id refers to an email field on the form schema.
	 *
	 * @param array  $fields   Sanitized fields schema.
	 * @param string $field_id Field id.
	 * @return bool
	 */
	public static function is_valid_confirmation_field_id( $fields, $field_id ) {
		$field_id = sanitize_key( $field_id );
		if ( '' === $field_id ) {
			return false;
		}

		foreach ( self::get_email_fields( $fields ) as $field ) {
			if ( ( $field['id'] ?? '' ) === $field_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether at least one delivery action is enabled (inbox, admin email, or webhook).
	 *
	 * @param array $form Form row.
	 * @return bool
	 */
	public static function form_has_delivery_action( $form ) {
		return Sobiforms_Submission_Actions::form_has_delivery_action( $form );
	}

	/**
	 * Normalize confirmation settings against the saved field schema.
	 *
	 * Clears confirmation when the stored field id is missing or not an email field.
	 *
	 * @param array $data   Form data being saved.
	 * @param array $fields Sanitized fields schema.
	 * @return array
	 */
	public static function sanitize_confirmation_settings( $data, $fields ) {
		$send     = ! empty( $data['send_confirmation_email'] );
		$field_id = sanitize_key( $data['confirmation_email_field_id'] ?? '' );

		if ( ! $send ) {
			$data['send_confirmation_email'] = 0;
			$field_id = sanitize_key( $data['confirmation_email_field_id'] ?? '' );
			if ( '' !== $field_id ) {
				$still_valid = false;
				foreach ( self::get_email_fields( $fields ) as $field ) {
					if ( ( $field['id'] ?? '' ) === $field_id ) {
						$still_valid = true;
						break;
					}
				}
				if ( ! $still_valid ) {
					$email_fields = self::get_email_fields( $fields );
					$field_id     = count( $email_fields ) === 1
						? sanitize_key( $email_fields[0]['id'] ?? '' )
						: '';
				}
			}
			$data['confirmation_email_field_id'] = $field_id;
			return $data;
		}

		$email_fields = self::get_email_fields( $fields );
		$valid        = false;

		if ( '' !== $field_id ) {
			foreach ( $email_fields as $field ) {
				if ( ( $field['id'] ?? '' ) === $field_id ) {
					$valid = true;
					break;
				}
			}
		}

		if ( ! $valid && count( $email_fields ) === 1 ) {
			$field_id = sanitize_key( $email_fields[0]['id'] ?? '' );
			$valid    = '' !== $field_id;
		}

		if ( ! $valid ) {
			$data['send_confirmation_email']     = 0;
			$data['confirmation_email_field_id'] = '';
		} else {
			$data['send_confirmation_email']     = 1;
			$data['confirmation_email_field_id'] = $field_id;
		}

		return $data;
	}

	/**
	 * Fixed visitor confirmation email subject and HTML body (no submitted field values).
	 *
	 * @param array $form Form row.
	 * @return array{subject: string, body: string}
	 */
	public static function get_confirmation_email_template( $form ) {
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$subject = sprintf(
			/* translators: %s: site name */
			__( 'Thank you — %s', 'sobi-forms' ),
			$site_name
		);

		$message = sprintf(
			/* translators: %s: site name */
			__( 'Thank you for your message. We have received it at %s.', 'sobi-forms' ),
			$site_name
		);

		$body  = '<html><body style="font-family:sans-serif;line-height:1.5">';
		$body .= '<p>' . esc_html( $message ) . '</p>';
		$body .= '</body></html>';

		return array(
			'subject' => $subject,
			'body'    => $body,
		);
	}

	/**
	 * Field types allowed in the schema for the current site.
	 *
	 * @return string[]
	 */
	public static function get_allowed_field_types() {
		/**
		 * Filter allowed field type slugs during schema sanitization.
		 *
		 * @param string[] $types Allowed type slugs.
		 */
		return apply_filters( 'sobiforms_allowed_field_types', self::ALLOWED_TYPES );
	}

	/**
	 * Remove fields whose type requires a capability that is not enabled.
	 *
	 * @param array<int, array<string, mixed>> $fields Sanitized fields.
	 * @return array<int, array<string, mixed>>
	 */
	private static function strip_capability_gated_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		return array_values(
			array_filter(
				$fields,
				static function ( $field ) {
					return is_array( $field );
				}
			)
		);
	}

	/**
	 * Sanitize a space-separated list of HTML class names.
	 *
	 * @param mixed $raw Raw class string (or anything).
	 * @return string Sanitized classes joined by a single space, or empty.
	 */
	public static function sanitize_css_class_list( $raw ) {
		if ( ! is_string( $raw ) ) {
			return '';
		}

		$parts = preg_split( '/\s+/', trim( $raw ) );
		if ( ! is_array( $parts ) || empty( $parts ) ) {
			return '';
		}

		$clean = array();
		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}
			$class = sanitize_html_class( $part );
			if ( '' !== $class ) {
				$clean[] = $class;
			}
		}

		return implode( ' ', array_unique( $clean ) );
	}

	/**
	 * Strict sanitization for field schema JSON.
	 *
	 * @param mixed $raw Raw fields array or JSON string.
	 * @return array|false
	 */
	public static function sanitize_fields_schema( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}

		if ( ! is_array( $raw ) ) {
			return false;
		}

		if ( empty( $raw ) ) {
			return array();
		}

		$clean            = array();
		$seen_ids         = array();
		$seen_prefill_keys = array();

		foreach ( $raw as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$type = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : '';
			if ( ! in_array( $type, self::get_allowed_field_types(), true ) ) {
				continue;
			}

			$id = isset( $field['id'] ) ? sanitize_key( $field['id'] ) : '';
			if ( '' === $id || isset( $seen_ids[ $id ] ) ) {
				$id = 'field_' . wp_generate_password( 8, false, false );
			}
			$seen_ids[ $id ] = true;

			if ( self::is_hidden_field( $type ) ) {
				$label = sanitize_text_field( $field['label'] ?? '' );
				if ( '' === $label ) {
					continue;
				}

				$clean_field = array(
					'id'          => $id,
					'type'        => 'hidden',
					'label'       => $label,
					'placeholder' => '',
					'required'    => false,
				);

				if ( ! empty( $field['prefillKey'] ) ) {
					$prefill_key = sanitize_key( $field['prefillKey'] );
					if ( '' !== $prefill_key && ! isset( $seen_prefill_keys[ $prefill_key ] ) ) {
						$clean_field['prefillKey'] = $prefill_key;
						$seen_prefill_keys[ $prefill_key ] = true;
					}
				}

				if ( isset( $field['defaultValue'] ) ) {
					$default_value = sanitize_text_field( $field['defaultValue'] );
					if ( '' !== $default_value ) {
						$clean_field['defaultValue'] = $default_value;
					}
				}

				$clean[] = $clean_field;
				continue;
			}

			if ( self::is_layout_field( $type ) ) {
				$clean_field = array(
					'id'          => $id,
					'type'        => $type,
					'label'       => '',
					'placeholder' => '',
					'required'    => false,
				);

				if ( 'title' === $type ) {
					$clean_field['label'] = sanitize_text_field( $field['label'] ?? '' );
				}

				if ( 'paragraph' === $type ) {
					$content = self::sanitize_linked_text( $field['content'] ?? '' );
					if ( strlen( $content ) > self::MAX_TEXTAREA_LENGTH ) {
						$content = substr( $content, 0, self::MAX_TEXTAREA_LENGTH );
					}
					$clean_field['content'] = $content;
				}

				if ( isset( $field['visibility'] ) ) {
					$clean_field['visibility'] = $field['visibility'];
				}

				$clean[] = $clean_field;
				continue;
			}

			$checkbox_has_options = false;

			$clean_field = array(
				'id'          => $id,
				'type'        => $type,
				'label'       => sanitize_text_field( $field['label'] ?? '' ),
				'placeholder' => sanitize_text_field( $field['placeholder'] ?? '' ),
				'required'    => ! empty( $field['required'] ));

			if ( in_array( $type, array( 'select', 'radio' ), true ) ) {
				$options = self::sanitize_field_options( $field['options'] ?? array() );
				if ( count( $options ) < 2 ) {
					return false;
				}
				$clean_field['options'] = $options;
			}

			if ( 'checkbox' === $type && isset( $field['options'] ) && is_array( $field['options'] ) ) {
				$options = self::sanitize_checkbox_options( $field['options'] );
				if ( count( $options ) >= 1 ) {
					$clean_field['options'] = $options;
					$checkbox_has_options   = true;
				}
			}

			if ( 'checkbox' === $type && ! $checkbox_has_options ) {
				$legacy_label = self::sanitize_linked_text( $field['label'] ?? '' );
				if ( '' !== self::strip_linked_text_plain( $legacy_label ) ) {
					$clean_field['options'] = array( $legacy_label );
				}
			}

			if ( 'checkbox' === $type && ! empty( $clean_field['options'] ) && is_array( $clean_field['options'] ) ) {
				$option_count = count( $clean_field['options'] );
				if ( $option_count >= 2 && isset( $field['optionRequired'] ) && is_array( $field['optionRequired'] ) ) {
					$option_required = self::sanitize_checkbox_option_required_input( $field['optionRequired'], $option_count );
					if ( null !== $option_required ) {
						$clean_field['optionRequired'] = $option_required;
						$clean_field['required']       = false;
					}
				} elseif ( 1 === $option_count ) {
					unset( $clean_field['optionRequired'] );
				}
			}

			if ( 'text' === $type ) {
				if ( isset( $field['minLength'] ) && is_numeric( $field['minLength'] ) ) {
					$min_length = (int) $field['minLength'];
					if ( $min_length >= 0 && $min_length <= self::MAX_TEXT_LENGTH ) {
						$clean_field['minLength'] = $min_length;
					}
				}
				if ( isset( $field['maxLength'] ) && is_numeric( $field['maxLength'] ) ) {
					$max_length = (int) $field['maxLength'];
					if ( $max_length >= 1 && $max_length <= self::MAX_TEXT_LENGTH ) {
						$clean_field['maxLength'] = $max_length;
					}
				}
			}

			if ( 'number' === $type ) {
				if ( isset( $field['min'] ) && '' !== $field['min'] && is_numeric( $field['min'] ) ) {
					$clean_field['min'] = (int) $field['min'];
				}
				if ( isset( $field['max'] ) && '' !== $field['max'] && is_numeric( $field['max'] ) ) {
					$clean_field['max'] = (int) $field['max'];
				}
			}

			if ( 'date' === $type ) {
				$min_date = null;
				$max_date = null;

				if ( ! empty( $field['minDate'] ) ) {
					$parsed_min = self::parse_iso_date( $field['minDate'] );
					if ( is_string( $parsed_min ) && '' !== $parsed_min ) {
						$min_date = $parsed_min;
					}
				}

				if ( ! empty( $field['maxDate'] ) ) {
					$parsed_max = self::parse_iso_date( $field['maxDate'] );
					if ( is_string( $parsed_max ) && '' !== $parsed_max ) {
						$max_date = $parsed_max;
					}
				}

				// Fail-safe: drop max when min > max (builder misconfiguration).
				if ( null !== $min_date && null !== $max_date && $min_date > $max_date ) {
					$max_date = null;
				}

				if ( null !== $min_date ) {
					$clean_field['minDate'] = $min_date;
				}
				if ( null !== $max_date ) {
					$clean_field['maxDate'] = $max_date;
				}
			}

			if ( 'textarea' === $type ) {
				if ( isset( $field['resizable'] ) && ! $field['resizable'] ) {
					$clean_field['resizable'] = false;
				}
				if ( isset( $field['maxLength'] ) && is_numeric( $field['maxLength'] ) ) {
					$max_length = (int) $field['maxLength'];
					if ( $max_length >= 1 && $max_length <= self::MAX_TEXTAREA_LENGTH ) {
						$clean_field['maxLength'] = $max_length;
					}
				}
			}

			if ( isset( $field['showLabel'] ) && ! $field['showLabel'] ) {
				$clean_field['showLabel'] = false;
			}

			$css_class = self::sanitize_css_class_list( $field['cssClass'] ?? '' );
			if ( '' !== $css_class ) {
				$clean_field['cssClass'] = $css_class;
			}

			if ( self::is_prefill_scalar_field( $type ) && ( ! empty( $field['urlPrefill'] ) || ! empty( $field['prefillKey'] ) ) ) {
				$clean_field['urlPrefill'] = true;
				if ( ! empty( $field['prefillKey'] ) ) {
					$prefill_key = sanitize_key( $field['prefillKey'] );
					if ( '' !== $prefill_key && ! isset( $seen_prefill_keys[ $prefill_key ] ) ) {
						$clean_field['prefillKey'] = $prefill_key;
						$seen_prefill_keys[ $prefill_key ] = true;
					}
				}
			}

			if ( 'file' === $type ) {
				$extensions = Sobiforms_File_Upload::get_field_allowed_extensions( $field );
				$clean_field['allowedExtensions'] = $extensions;

				$max_mb = isset( $field['maxSizeMb'] ) ? (int) $field['maxSizeMb'] : Sobiforms_File_Upload::DEFAULT_MAX_SIZE_MB;
				$max_mb = max( 1, min( $max_mb, Sobiforms_File_Upload::get_server_max_upload_mb() ) );
				$clean_field['maxSizeMb'] = $max_mb;
			}

			if ( self::is_row_shareable_field( $type ) ) {
				if ( ! empty( $field['row_id'] ) ) {
					$row_id = sanitize_key( $field['row_id'] );
					if ( '' !== $row_id ) {
						$clean_field['row_id'] = $row_id;
					}
				}
				if ( isset( $field['width_ratio'] ) && is_numeric( $field['width_ratio'] ) ) {
					$ratio = (float) $field['width_ratio'];
					if ( $ratio > 0 ) {
						$clean_field['width_ratio'] = $ratio;
					}
				}
			}

			if ( isset( $field['visibility'] ) ) {
				$clean_field['visibility'] = $field['visibility'];
			}

			$clean[] = $clean_field;
		}

		if ( empty( $clean ) ) {
			return false;
		}

		$clean = self::strip_capability_gated_fields( $clean );

		if ( empty( $clean ) ) {
			return false;
		}

		$clean = self::normalize_page_breaks( $clean );

		$clean = self::normalize_field_row_layout( $clean );

		$clean = Sobiforms_Conditional_Logic::sanitize_fields_visibility( $clean );

		$filtered = class_exists( 'Sobiforms_Pro_Extensions' )
			? Sobiforms_Pro_Extensions::sanitize_form_schema(
				array( 'fields' => $clean ),
				array( 'context' => 'fields' )
			)
			: array( 'fields' => $clean );

		$fields = isset( $filtered['fields'] ) && is_array( $filtered['fields'] )
			? $filtered['fields']
			: $clean;

		return empty( $fields ) ? false : $fields;
	}

	/**
	 * File upload fields require database storage.
	 *
	 * @param array $fields Sanitized fields schema.
	 * @param array $data   Raw save payload.
	 * @return int 1 or 0.
	 */
	private static function resolve_save_submissions_flag( $fields, $data ) {
		if ( Sobiforms_File_Upload::form_has_file_fields( array( 'fields' => $fields ) ) ) {
			return 1;
		}

		return ! empty( $data['save_submissions'] ) ? 1 : 0;
	}

	/**
	 * Allowed HTML for inline link copy (paragraph, consent label, checkbox options).
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function linked_text_allowed_html() {
		return array(
			'a'  => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'br' => array(),
		);
	}

	/**
	 * Sanitize admin copy that may contain inline links only.
	 *
	 * @param string $raw Raw HTML or plain text.
	 * @return string
	 */
	public static function sanitize_linked_text( $raw ) {
		$raw = is_string( $raw ) ? $raw : '';
		if ( '' === $raw ) {
			return '';
		}

		$clean = wp_kses( $raw, self::linked_text_allowed_html() );

		if ( false === strpos( $clean, '<a' ) ) {
			return $clean;
		}

		return self::normalize_linked_text_anchors( $clean );
	}

	/**
	 * Plain-text version of linked copy (values, inbox labels, emails).
	 *
	 * @param string $html Stored HTML or plain string.
	 * @return string
	 */
	public static function strip_linked_text_plain( $html ) {
		return wp_strip_all_tags( is_string( $html ) ? $html : '' );
	}

	/**
	 * Validate link hrefs and normalize target/rel on sanitized HTML.
	 *
	 * @param string $html wp_kses-cleaned fragment.
	 * @return string
	 */
	private static function normalize_linked_text_anchors( $html ) {
		if ( ! class_exists( 'DOMDocument' ) ) {
			return $html;
		}

		$document = new DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML(
			'<?xml encoding="UTF-8"?><body><div id="sobiforms-linked-root">' . $html . '</div></body>',
			LIBXML_HTML_NODEFDTD
		);
		libxml_clear_errors();

		$root = $document->getElementById( 'sobiforms-linked-root' );
		if ( ! $root ) {
			return $html;
		}

		$anchors = array();
		foreach ( $root->getElementsByTagName( 'a' ) as $anchor ) {
			$anchors[] = $anchor;
		}

		foreach ( $anchors as $anchor ) {
			$href = $anchor->getAttribute( 'href' );
			$url  = esc_url_raw( $href );

			if ( '' === $url || ! wp_http_validate_url( $url ) ) {
				self::unwrap_dom_node( $anchor );
				continue;
			}

			$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
				self::unwrap_dom_node( $anchor );
				continue;
			}

			$anchor->setAttribute( 'href', $url );
			$anchor->setAttribute( 'target', '_blank' );
			$anchor->setAttribute( 'rel', 'noopener noreferrer' );
		}

		$output = '';
		foreach ( $root->childNodes as $child ) {
			$output .= $document->saveHTML( $child );
		}

		return $output;
	}

	/**
	 * Replace an anchor with its child nodes (invalid URL).
	 *
	 * @param DOMNode $node Anchor element.
	 * @return void
	 */
	private static function unwrap_dom_node( $node ) {
		if ( ! $node->parentNode ) {
			return;
		}

		$parent = $node->parentNode;
		while ( $node->firstChild ) {
			$parent->insertBefore( $node->firstChild, $node );
		}
		$parent->removeChild( $node );
	}

	/**
	 * Sanitize multi-checkbox option labels (may include inline links).
	 *
	 * @param mixed $raw Raw options array.
	 * @return string[]
	 */
	private static function sanitize_checkbox_options( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$options = array();
		foreach ( $raw as $option ) {
			$label = self::sanitize_linked_text( (string) $option );
			if ( '' === self::strip_linked_text_plain( $label ) || count( $options ) >= self::MAX_FIELD_OPTIONS ) {
				continue;
			}
			$options[] = $label;
		}

		return $options;
	}

	/**
	 * Whether a checkbox field stores explicit per-option required flags.
	 *
	 * @param array $field Field definition.
	 * @return bool
	 */
	public static function field_has_checkbox_option_required( $field ) {
		return 'checkbox' === ( $field['type'] ?? '' )
			&& isset( $field['optionRequired'] )
			&& is_array( $field['optionRequired'] );
	}

	/**
	 * Whether one checkbox option must be checked (single-option uses field.required).
	 *
	 * @param array $field Field definition.
	 * @param int   $index Option index.
	 * @return bool
	 */
	public static function checkbox_option_is_required( $field, $index ) {
		if ( 'checkbox' !== ( $field['type'] ?? '' ) ) {
			return false;
		}

		$options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
		$count   = count( $options );

		if ( $count <= 0 ) {
			return false;
		}

		if ( 1 === $count ) {
			return ! empty( $field['required'] );
		}

		if ( ! self::field_has_checkbox_option_required( $field ) ) {
			return false;
		}

		$field    = self::normalize_checkbox_option_required( $field );
		$index    = (int) $index;

		if ( $index < 0 || $index >= $count ) {
			return false;
		}

		return ! empty( $field['optionRequired'][ $index ] );
	}

	/**
	 * Align optionRequired[] length with options[].
	 *
	 * @param array $field Field definition.
	 * @return array
	 */
	public static function normalize_checkbox_option_required( $field ) {
		if ( 'checkbox' !== ( $field['type'] ?? '' ) || ! self::field_has_checkbox_option_required( $field ) ) {
			return $field;
		}

		$options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
		$count   = count( $options );

		if ( $count <= 0 ) {
			unset( $field['optionRequired'] );
			return $field;
		}

		$flags = array();
		foreach ( $field['optionRequired'] as $i => $value ) {
			if ( (int) $i >= $count ) {
				break;
			}
			$flags[] = ! empty( $value );
		}

		while ( count( $flags ) < $count ) {
			$flags[] = false;
		}

		$field['optionRequired'] = $flags;

		return $field;
	}

	/**
	 * Sanitize per-option required flags from builder JSON.
	 *
	 * @param mixed $raw          Raw optionRequired array.
	 * @param int   $option_count Number of checkbox options.
	 * @return array|null Null when input is not a valid array.
	 */
	private static function sanitize_checkbox_option_required_input( $raw, $option_count ) {
		if ( ! is_array( $raw ) || $option_count < 1 ) {
			return null;
		}

		$flags = array();
		for ( $i = 0; $i < $option_count; $i++ ) {
			$flags[] = ! empty( $raw[ $i ] );
		}

		return $flags;
	}

	/**
	 * Sanitize select/radio option labels (label = value in v1).
	 *
	 * @param mixed $raw Raw options array.
	 * @return string[]
	 */
	private static function sanitize_field_options( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$options = array();
		foreach ( $raw as $option ) {
			$label = sanitize_text_field( $option );
			if ( '' === $label || count( $options ) >= self::MAX_FIELD_OPTIONS ) {
				continue;
			}
			$options[] = $label;
		}

		return $options;
	}

	/**
	 * Whether a field type is a non-input layout block (title, paragraph, page break).
	 *
	 * @param string $type Field type slug.
	 * @return bool
	 */
	public static function is_layout_field( $type ) {
		return in_array( $type, array( 'title', 'paragraph', 'page_break' ), true );
	}

	/**
	 * Whether a field type is a hidden metadata input (sidebar-configured).
	 *
	 * @param string $type Field type slug.
	 * @return bool
	 */
	public static function is_hidden_field( $type ) {
		return 'hidden' === $type;
	}

	/**
	 * Whether a field type is a file upload input.
	 *
	 * @param string $type Field type slug.
	 * @return bool
	 */
	public static function is_file_field( $type ) {
		return 'file' === $type;
	}

	/**
	 * Whether a field type supports URL parameter prefill (scalar inputs v1).
	 *
	 * @param string $type Field type slug.
	 * @return bool
	 */
	public static function is_prefill_scalar_field( $type ) {
		return in_array( $type, self::PREFILL_SCALAR_TYPES, true );
	}

	/**
	 * Whether a checkbox field uses the options array (always true after normalization).
	 *
	 * @param array $field Field definition.
	 * @return bool
	 */
	public static function field_has_checkbox_options( $field ) {
		return 'checkbox' === ( $field['type'] ?? '' )
			&& isset( $field['options'] )
			&& is_array( $field['options'] )
			&& count( $field['options'] ) > 0;
	}

	/**
	 * Label for submissions, inbox, and email templates — independent of front-end showLabel.
	 *
	 * Single-option checkboxes store consent copy in options[0] with an empty group label.
	 *
	 * @param array<string, mixed> $field Form field definition or stored value row.
	 * @return string Plain-text label.
	 */
	public static function submission_field_label( $field ) {
		if ( ! is_array( $field ) ) {
			return '';
		}

		$label = self::strip_linked_text_plain( (string) ( $field['label'] ?? '' ) );
		if ( '' !== $label ) {
			return $label;
		}

		if ( 'checkbox' !== ( $field['type'] ?? '' ) ) {
			return '';
		}

		$normalized = self::normalize_checkbox_fields( array( $field ) );
		$field      = $normalized[0] ?? $field;
		$options    = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();

		if ( 1 === count( $options ) ) {
			return self::strip_linked_text_plain( (string) $options[0] );
		}

		return '';
	}

	/**
	 * Find a form field definition by id.
	 *
	 * @param array<string, mixed> $form    Form row.
	 * @param string               $field_id Field id.
	 * @return array<string, mixed>|null
	 */
	public static function get_field_by_id( $form, $field_id ) {
		$fields   = is_array( $form['fields'] ?? null ) ? $form['fields'] : array();
		$field_id = sanitize_key( (string) $field_id );

		if ( '' === $field_id ) {
			return null;
		}

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			if ( sanitize_key( (string) ( $field['id'] ?? '' ) ) === $field_id ) {
				return $field;
			}
		}

		return null;
	}

	/**
	 * Migrate legacy single-consent checkboxes to label + options[].
	 *
	 * @param array $fields Form fields.
	 * @return array
	 */
	public static function normalize_checkbox_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		foreach ( $fields as $index => $field ) {
			if ( ! is_array( $field ) || 'checkbox' !== ( $field['type'] ?? '' ) ) {
				continue;
			}

			if ( ! self::field_has_checkbox_options( $field ) ) {
				$fields[ $index ]['options'] = array( (string) ( $field['label'] ?? '' ) );
			}

			if ( self::field_has_checkbox_options( $fields[ $index ] ) ) {
				$fields[ $index ] = self::normalize_checkbox_option_required( $fields[ $index ] );
			}
		}

		return $fields;
	}

	/**
	 * Parse and validate an ISO date string (Y-m-d).
	 *
	 * @param mixed $raw Raw value.
	 * @return string|false Empty string when input empty, false when invalid, Y-m-d when valid.
	 */
	public static function parse_iso_date( $raw ) {
		$raw = sanitize_text_field( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}

		$date = DateTime::createFromFormat( 'Y-m-d', $raw );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $raw ) {
			return false;
		}

		return $raw;
	}

	/**
	 * Whether an ISO date string falls within optional bounds.
	 *
	 * @param string $date_string Valid Y-m-d.
	 * @param string $min_date    Optional min Y-m-d.
	 * @param string $max_date    Optional max Y-m-d.
	 * @return bool
	 */
	public static function iso_date_within_bounds( $date_string, $min_date = '', $max_date = '' ) {
		if ( '' !== $min_date && $date_string < $min_date ) {
			return false;
		}

		if ( '' !== $max_date && $date_string > $max_date ) {
			return false;
		}

		return true;
	}

	/**
	 * Effective max character length for text fields.
	 *
	 * @param array $field Field definition.
	 * @return int
	 */
	public static function field_effective_max_length( $field ) {
		if ( 'text' !== ( $field['type'] ?? '' ) ) {
			return 0;
		}

		if ( isset( $field['maxLength'] ) && is_numeric( $field['maxLength'] ) ) {
			$max = (int) $field['maxLength'];
			if ( $max >= 1 && $max <= self::MAX_TEXT_LENGTH ) {
				return $max;
			}
		}

		return self::MAX_TEXT_LENGTH;
	}

	/**
	 * Generate a unique slug from title.
	 *
	 * @param string   $title      Form title.
	 * @param int|null $exclude_id Form ID to exclude from uniqueness check.
	 * @return string
	 */
	public static function generate_unique_slug( $title, $exclude_id = null ) {
		global $wpdb;

		$base = sanitize_title( $title );
		if ( '' === $base ) {
			$base = 'form';
		}

		$slug   = $base;
		$suffix = 2;
		$table  = Sobiforms_DB::forms_table_name();

		while ( true ) {
			if ( $exclude_id ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$exists = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$table} WHERE slug = %s AND id != %d LIMIT 1",
						$slug,
						$exclude_id
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$exists = $wpdb->get_var(
					$wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s LIMIT 1", $slug )
				);
			}

			if ( ! $exists ) {
				break;
			}

			$slug = $base . '-' . $suffix;
			++$suffix;
		}

		return $slug;
	}

	/**
	 * Default starter fields for a new form.
	 *
	 * @return array[]
	 */
	public static function default_fields() {
		return array(
			array(
				'id'          => 'field_name',
				'type'        => 'text',
				'label'       => __( 'Name', 'sobi-forms' ),
				'placeholder' => '',
				'required'    => false),
			array(
				'id'          => 'field_email',
				'type'        => 'email',
				'label'       => __( 'Email', 'sobi-forms' ),
				'placeholder' => '',
				'required'    => false),
			array(
				'id'          => 'field_message',
				'type'        => 'textarea',
				'label'       => __( 'Message', 'sobi-forms' ),
				'placeholder' => '',
				'required'    => false));
	}

	/**
	 * Merge automations JSON with legacy webhook columns and strip duplicate webhook actions.
	 *
	 * @param array $data     Raw save payload.
	 * @param array $fields   Sanitized fields schema.
	 * @param array $prepared Output from prepare_actions_and_legacy().
	 * @return array{data: array, prepared: array, automations_json: string}|false
	 */
	private static function prepare_automations_and_legacy( $data, $fields, $prepared ) {
		if ( isset( $data['automations'] ) ) {
			$sanitized = Sobiforms_Automations::sanitize_automations( $data['automations'], $fields );
			if ( false === $sanitized ) {
				return false;
			}
			$automations = $sanitized['automations'];
		} else {
			$automations = Sobiforms_Automations::resolve_automations_for_form(
				array_merge(
					$data,
					array(
						'submission_actions_raw' => $prepared['submission_actions'],
						'fields'                 => $fields,
					)
				)
			);
		}

		$legacy = Sobiforms_Automations::sync_legacy_from_automations( $automations );
		$data   = array_merge( $data, $legacy );

		if ( isset( $data['automations'] ) ) {
			$actions = array_values(
				array_filter(
					$prepared['actions'],
					static function ( $action ) {
						return Sobiforms_Submission_Actions::ACTION_WEBHOOK !== ( $action['type'] ?? '' );
					}
				)
			);

			$prepared['actions']            = $actions;
			$prepared['submission_actions'] = Sobiforms_Submission_Actions::encode_storage( $actions );
			$data                           = array_merge( $data, Sobiforms_Submission_Actions::sync_legacy_from_actions( $actions ) );
			$data['webhook_enabled']        = $legacy['webhook_enabled'];
			$data['webhook_url']            = $legacy['webhook_url'];
		}

		return array(
			'data'              => $data,
			'prepared'          => $prepared,
			'automations_json'  => Sobiforms_Automations::encode_storage( $automations ),
		);
	}

	/**
	 * Merge submission actions JSON with legacy columns for persistence.
	 *
	 * @param array $data    Raw save payload.
	 * @param array $fields  Sanitized fields schema.
	 * @param array $options Optional flags. `new_form_defaults` seeds creator defaults when JSON is absent.
	 * @return array{data: array, actions: array, submission_actions: string, save_submissions: int}|false
	 */
	private static function prepare_actions_and_legacy( $data, $fields, $options = array() ) {
		if ( isset( $data['submission_actions'] ) ) {
			$sanitized = Sobiforms_Submission_Actions::sanitize_submission_actions( $data['submission_actions'], $fields );
			if ( false === $sanitized ) {
				return false;
			}
			$actions = $sanitized['actions'];
		} elseif ( ! empty( $options['new_form_defaults'] ) ) {
			$actions = Sobiforms_Submission_Actions::default_actions_for_new_form();
		} else {
			$legacy_source = array_merge(
				$data,
				array( 'fields' => $fields )
			);
			$actions = Sobiforms_Submission_Actions::default_actions_from_legacy( $legacy_source );
		}

		$legacy = Sobiforms_Submission_Actions::sync_legacy_from_actions( $actions );
		$data   = array_merge( $data, $legacy );
		$data   = self::sanitize_confirmation_settings( $data, $fields );

		$save_submissions = self::resolve_save_submissions_flag( $fields, $data );
		if ( $save_submissions ) {
			foreach ( $actions as &$action ) {
				if ( Sobiforms_Submission_Actions::ACTION_SAVE === ( $action['type'] ?? '' ) ) {
					$action['enabled'] = true;
				}
			}
			unset( $action );

			$legacy = Sobiforms_Submission_Actions::sync_legacy_from_actions( $actions );
			$data   = array_merge( $data, $legacy );
			$data   = self::sanitize_confirmation_settings( $data, $fields );
		}

		return array(
			'data'               => $data,
			'actions'            => $actions,
			'submission_actions' => Sobiforms_Submission_Actions::encode_storage( $actions ),
			'save_submissions'   => $save_submissions,
		);
	}

	/**
	 * Decode fields JSON on a DB row.
	 *
	 * @param array $row Raw DB row.
	 * @return array
	 */
	private static function hydrate_row( $row ) {
		$row['fields'] = json_decode( $row['fields'], true );
		if ( ! is_array( $row['fields'] ) ) {
			$row['fields'] = array();
		}
		$row['fields'] = self::normalize_checkbox_fields( $row['fields'] );
		$row['id']                = (int) $row['id'];
		$row['is_default']        = (int) $row['is_default'];
		$row['redirect_page_id']  = isset( $row['redirect_page_id'] ) ? (int) $row['redirect_page_id'] : 0;
		$row['success_action']    = self::sanitize_success_action( $row['success_action'] ?? self::SUCCESS_ACTION_MSG );
		$row['save_submissions']  = (int) ( $row['save_submissions'] ?? 0 );
		$row['retention_days']    = isset( $row['retention_days'] )
			? (int) $row['retention_days']
			: self::DEFAULT_RETENTION_DAYS;
		$row['paused']            = (int) ( $row['paused'] ?? 0 );
		$row['close_enabled']     = (int) ( $row['close_enabled'] ?? 0 );
		$row['close_at']          = $row['close_at'] ?? null;
		$row['close_limit_enabled'] = (int) ( $row['close_limit_enabled'] ?? 0 );
		$row['close_limit']       = isset( $row['close_limit'] ) ? (int) $row['close_limit'] : 0;
		$row['submission_count']  = (int) ( $row['submission_count'] ?? 0 );
		$row['unavailable_message'] = $row['unavailable_message'] ?? '';
		$row['require_login']          = (int) ( $row['require_login'] ?? 0 );
		$row['login_required_message'] = $row['login_required_message'] ?? '';
		$row['send_confirmation_email'] = (int) ( $row['send_confirmation_email'] ?? 0 );
		$row['confirmation_email_field_id'] = sanitize_key( $row['confirmation_email_field_id'] ?? '' );
		$row['webhook_enabled'] = (int) ( $row['webhook_enabled'] ?? 0 );
		$row['webhook_url']     = isset( $row['webhook_url'] ) ? (string) $row['webhook_url'] : '';
		$row['automations_raw'] = isset( $row['automations'] ) ? (string) $row['automations'] : '';
		$row['automations']     = Sobiforms_Automations::resolve_automations_for_form( $row );
		$row['submission_actions_raw'] = isset( $row['submission_actions'] ) ? (string) $row['submission_actions'] : '';
		$row['submission_actions']     = Sobiforms_Submission_Actions::resolve_actions_for_form( $row );
		return $row;
	}

	/**
	 * Field types that may share a multi-column row.
	 *
	 * @param string $type Field type slug.
	 * @return bool
	 */
	public static function is_row_shareable_field( $type ) {
		return in_array(
			$type,
			array( 'text', 'email', 'phone', 'url', 'number', 'date', 'select', 'radio', 'checkbox' ),
			true
		);
	}

	/**
	 * Normalize page_break placement on save (non-blocking).
	 *
	 * @param array<int, array<string, mixed>> $fields Sanitized fields.
	 * @return array<int, array<string, mixed>>
	 */
	public static function normalize_page_breaks( $fields ) {
		if ( ! is_array( $fields ) || empty( $fields ) ) {
			return is_array( $fields ) ? $fields : array();
		}

		while ( ! empty( $fields ) && 'page_break' === sanitize_key( (string) ( $fields[0]['type'] ?? '' ) ) ) {
			array_shift( $fields );
		}

		while ( ! empty( $fields ) && 'page_break' === sanitize_key( (string) ( $fields[ count( $fields ) - 1 ]['type'] ?? '' ) ) ) {
			array_pop( $fields );
		}

		$normalized  = array();
		$break_count = 0;
		$prev_break  = false;

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$type = sanitize_key( (string) ( $field['type'] ?? '' ) );

			if ( 'page_break' === $type ) {
				if ( $prev_break || $break_count >= 9 ) {
					continue;
				}
				++$break_count;
				$prev_break  = true;
				$normalized[] = $field;
				continue;
			}

			$prev_break   = false;
			$normalized[] = $field;
		}

		while ( ! empty( $normalized ) && 'page_break' === sanitize_key( (string) ( $normalized[ count( $normalized ) - 1 ]['type'] ?? '' ) ) ) {
			array_pop( $normalized );
		}

		return array_values( $normalized );
	}

	/**
	 * Split visible fields into step groups derived from page_break order.
	 *
	 * Hidden fields are excluded (rendered globally). page_break blocks are structural only.
	 *
	 * @param array<int, array<string, mixed>> $fields Sanitized fields schema.
	 * @return array<int, array{fields: array<int, array<string, mixed>>}>
	 */
	public static function split_schema_into_steps( $fields ) {
		if ( ! is_array( $fields ) ) {
			return array(
				array( 'fields' => array() ),
			);
		}

		$steps   = array();
		$current = array();

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$type = sanitize_key( (string) ( $field['type'] ?? '' ) );

			if ( self::is_hidden_field( $type ) ) {
				continue;
			}

			if ( 'page_break' === $type ) {
				if ( ! empty( $current ) ) {
					$steps[] = array( 'fields' => $current );
					$current = array();
				}
				continue;
			}

			$current[] = $field;
		}

		if ( ! empty( $current ) ) {
			$steps[] = array( 'fields' => $current );
		}

		if ( empty( $steps ) ) {
			return array(
				array( 'fields' => array() ),
			);
		}

		return $steps;
	}

	/**
	 * Whether the schema produces multiple visitor-facing steps.
	 *
	 * @param array<int, array<string, mixed>> $fields Sanitized fields schema.
	 * @return bool
	 */
	public static function form_has_multiple_steps( $fields ) {
		return count( self::split_schema_into_steps( $fields ) ) > 1;
	}

	/**
	 * Group consecutive fields with the same row_id into visual rows.
	 *
	 * @param array<int, array<string, mixed>> $fields Sanitized fields schema.
	 * @return array<int, array{fields: array<int, array<string, mixed>>}>
	 */
	public static function group_fields_into_rows( $fields ) {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		$rows    = array();
		$current = null;

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			if ( self::is_hidden_field( $field['type'] ?? '' ) ) {
				continue;
			}

			$type   = $field['type'] ?? '';
			$row_id = isset( $field['row_id'] ) ? sanitize_key( $field['row_id'] ) : '';

			if ( '' === $row_id || ! self::is_row_shareable_field( $type ) || self::is_layout_field( $type ) ) {
				if ( null !== $current ) {
					$rows[]  = $current;
					$current = null;
				}
				$rows[] = array( 'fields' => array( $field ) );
				continue;
			}

			if ( null !== $current && ( $current['row_id'] ?? '' ) === $row_id ) {
				$current['fields'][] = $field;
				continue;
			}

			if ( null !== $current ) {
				$rows[] = $current;
			}

			$current = array(
				'row_id' => $row_id,
				'fields' => array( $field ),
			);
		}

		if ( null !== $current ) {
			$rows[] = $current;
		}

		return $rows;
	}

	/**
	 * Repair multi-column layout metadata on save.
	 *
	 * @param array<int, array<string, mixed>> $fields Sanitized fields.
	 * @return array<int, array<string, mixed>>
	 */
	public static function normalize_field_row_layout( $fields ) {
		if ( ! is_array( $fields ) || empty( $fields ) ) {
			return is_array( $fields ) ? $fields : array();
		}

		$normalized = array();
		$count      = count( $fields );
		$index      = 0;

		while ( $index < $count ) {
			$field = $fields[ $index ];
			$type  = $field['type'] ?? '';

			if (
				empty( $field['row_id'] ) ||
				! self::is_row_shareable_field( $type ) ||
				self::is_layout_field( $type )
			) {
				unset( $field['row_id'], $field['width_ratio'] );
				$normalized[] = $field;
				++$index;
				continue;
			}

			$row_id = sanitize_key( $field['row_id'] );
			$group  = array();

			while ( $index < $count ) {
				$candidate = $fields[ $index ];
				$c_type    = $candidate['type'] ?? '';
				$c_row_id  = isset( $candidate['row_id'] ) ? sanitize_key( $candidate['row_id'] ) : '';

				if ( $c_row_id !== $row_id || ! self::is_row_shareable_field( $c_type ) || self::is_layout_field( $c_type ) ) {
					break;
				}

				$group[] = $candidate;
				++$index;

				if ( count( $group ) >= 3 ) {
					break;
				}
			}

			if ( count( $group ) <= 1 ) {
				$single = $group[0];
				unset( $single['row_id'], $single['width_ratio'] );
				$normalized[] = $single;
				continue;
			}

			$ratios = array();
			foreach ( $group as $member ) {
				$ratios[] = isset( $member['width_ratio'] ) && is_numeric( $member['width_ratio'] )
					? (float) $member['width_ratio']
					: 0.0;
			}

			$ratios = self::normalize_row_width_ratios( $ratios, count( $group ) );

			foreach ( $group as $member_index => $member ) {
				$member['row_id']       = $row_id;
				$member['width_ratio']  = $ratios[ $member_index ];
				$normalized[]           = $member;
			}
		}

		return $normalized;
	}

	/**
	 * Normalize width ratios to sum to 1.0.
	 *
	 * @param array<int, float> $ratios Raw ratios.
	 * @param int               $count  Field count in row.
	 * @return array<int, float>
	 */
	private static function normalize_row_width_ratios( $ratios, $count ) {
		$count = max( 1, (int) $count );
		$sum   = 0.0;

		foreach ( $ratios as $ratio ) {
			if ( $ratio > 0 ) {
				$sum += $ratio;
			}
		}

		if ( $sum <= 0 ) {
			$equal = 1.0 / $count;
			return array_fill( 0, $count, $equal );
		}

		$normalized = array();
		foreach ( $ratios as $ratio ) {
			$value        = $ratio > 0 ? $ratio : 0.0;
			$normalized[] = $value / $sum;
		}

		return $normalized;
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
