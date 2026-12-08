<?php
/**
 * AJAX submission handler — validation, email, optional DB storage.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Processes dynamic form submissions.
 */
class Sobiforms_Form_Handler {

	/** @var int|null Cached rate limit for this request. */
	private static $rate_limit_cache = null;

	/**
	 * Register AJAX hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_sobiforms_submit', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_nopriv_sobiforms_submit', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_sobiforms_nonce', array( __CLASS__, 'handle_nonce' ) );
		add_action( 'wp_ajax_nopriv_sobiforms_nonce', array( __CLASS__, 'handle_nonce' ) );
	}

	/**
	 * Return a fresh submit nonce (cache-safe; not embedded in cached HTML).
	 */
	public static function handle_nonce() {
		wp_send_json_success(
			array(
				'nonce' => wp_create_nonce( 'sobiforms_submit' ),
			)
		);
	}

	/**
	 * Handle AJAX form submission.
	 */
	public static function handle() {
		if ( self::is_post_max_size_exceeded() ) {
			wp_send_json_error(
				array( 'message' => __( 'The uploaded file exceeds the server maximum upload limit.', 'sobi-forms' ) ),
				413
			);
		}

		check_ajax_referer( 'sobiforms_submit', 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$client_submit_token = isset( $_POST['sobiforms_client_submit_token'] ) ? sanitize_text_field( wp_unslash( $_POST['sobiforms_client_submit_token'] ) ) : '';

		// Honeypot — bots only; nonce verified above.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public AJAX form submission.
		$honeypot = isset( $_POST['sobiforms_website'] )
			? sanitize_text_field( wp_unslash( $_POST['sobiforms_website'] ) )
			: '';
		if ( '' !== $honeypot ) {
			wp_send_json_error( array( 'message' => __( 'Something went wrong.', 'sobi-forms' ) ), 400 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public AJAX form submission.
		$form_id = isset( $_POST['sobiforms_form_id'] ) ? absint( wp_unslash( $_POST['sobiforms_form_id'] ) ) : 0;
		$form    = Sobiforms_Form_Repository::get_by_id( $form_id );

		if ( ! $form ) {
			wp_send_json_error( array( 'message' => __( 'Invalid form.', 'sobi-forms' ) ), 400 );
		}

		if ( ! Sobiforms_Form_Repository::is_accepting_submissions( $form ) ) {
			wp_send_json_error(
				array( 'message' => Sobiforms_Form_Repository::get_unavailable_message( $form ) ),
				403
			);
		}

		if ( Sobiforms_Form_Repository::is_login_required_blocked( $form ) ) {
			wp_send_json_error(
				array( 'message' => Sobiforms_Form_Repository::get_login_required_message( $form ) ),
				403
			);
		}

		if ( Sobiforms_Turnstile::is_active() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public AJAX form submission.
			$turnstile_token = isset( $_POST['cf-turnstile-response'] )
				? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) )
				: '';
			$turnstile_result = Sobiforms_Turnstile::verify_token( $turnstile_token );
			if ( Sobiforms_Turnstile::RESULT_INVALID === $turnstile_result ) {
				wp_send_json_success( self::resolve_success_response( $form ) );
			}
		}

		$ip_hash = self::hash_ip();
		if ( self::is_rate_limited( $ip_hash ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Too many requests. Please try again later.', 'sobi-forms' ) ),
				429
			);
		}

		$validated = self::validate_submission( $form );
		if ( is_wp_error( $validated ) ) {
			wp_send_json_error( array( 'message' => $form['error_message'] ), 400 );
		}

		$source_meta = self::parse_submission_source_from_post();

		/**
		 * Filter source page metadata after parse (Pro may attach a frozen page_meta snapshot).
		 *
		 * @param array<string, mixed> $source_meta Parsed source metadata.
		 * @param array<string, mixed> $form        Form definition.
		 * @param array<string, mixed> $validated   Validated submission.
		 */
		$source_meta = apply_filters( 'sobiforms_submission_source_meta', $source_meta, $form, $validated );
		if ( ! is_array( $source_meta ) ) {
			$source_meta = array();
		}

		$pending_uploads = $validated['pending_uploads'] ?? array();
		if ( ! empty( $pending_uploads ) && ! Sobiforms_Form_Repository::form_saves_submissions( $form ) ) {
			wp_send_json_error( array( 'message' => $form['error_message'] ), 400 );
		}

		if ( self::get_rate_limit_per_hour() > 0 ) {
			self::increment_rate_limit( $ip_hash );
		}

		$has_delivery     = Sobiforms_Form_Repository::form_has_delivery_action( $form );
		$storage_enabled  = Sobiforms_Form_Repository::form_saves_submissions( $form );
		$is_spam          = Sobiforms_Akismet::is_submission_spam( $form, $validated );

		if ( ! $has_delivery && ! $is_spam ) {
			wp_send_json_error(
				array(
					'message' => __(
						'This form cannot accept submissions. Enable saving to the inbox, an admin notification email, or a webhook in After submit settings.',
						'sobi-forms'
					),
				),
				500
			);
		}

		if ( $is_spam ) {
			if ( $storage_enabled ) {
				$spam_values = self::build_spam_file_values( $validated );
				$submission_id = Sobiforms_Submission_Store::insert(
					array_merge(
						array(
							'form_id'     => $form_id,
							'values'      => $spam_values,
							'name'        => $validated['name'],
							'email'       => $validated['email'],
							'message'     => $validated['message'],
							'ip_hash'     => $ip_hash,
							'spam_status' => Sobiforms_Submission_Store::SPAM_SPAM,
						),
						$source_meta
					),
					$form
				);
				if ( $submission_id ) {
					Sobiforms_Submission_Store::update_mail_status( $submission_id, 'skipped' );
				}
			}

			wp_send_json_success( self::resolve_success_response( $form ) );
		}

		if ( ! empty( $form['close_limit_enabled'] ) ) {
			$reserved = Sobiforms_Form_Repository::try_reserve_submission_slot( $form_id );
			if ( null === $reserved ) {
				wp_send_json_error( array( 'message' => $form['error_message'] ), 500 );
			}
			if ( ! $reserved ) {
				wp_send_json_error(
					array( 'message' => Sobiforms_Form_Repository::get_unavailable_message( $form ) ),
					403
				);
			}
		}

		$submission_id = 0;
		$admin_ran     = false;
		$enabled_types = Sobiforms_Submission_Actions::get_enabled_types_in_order( $form );

		foreach ( $enabled_types as $type ) {
			switch ( $type ) {
				case Sobiforms_Submission_Actions::ACTION_SAVE:
					$submission_id = self::persist_submission( $form_id, $form, $validated, $ip_hash, $source_meta, $pending_uploads );
					if ( is_wp_error( $submission_id ) ) {
						wp_send_json_error( array( 'message' => $form['error_message'] ), 500 );
					}
					break;

				case Sobiforms_Submission_Actions::ACTION_ADMIN:
					$admin_ran = true;
					$sent      = self::send_email( $form, $validated, $submission_id, $source_meta );
					if ( $submission_id ) {
						Sobiforms_Submission_Store::update_mail_status( $submission_id, $sent ? 'sent' : 'failed' );
					}
					break;

				case Sobiforms_Submission_Actions::ACTION_CONFIRMATION:
					self::maybe_send_confirmation_email( $form, $validated, $submission_id, $source_meta );
					break;

				case Sobiforms_Submission_Actions::ACTION_WEBHOOK:
					self::maybe_dispatch_webhook( $form, $validated, $submission_id, $source_meta, $client_submit_token );
					break;
			}
		}

		if ( $submission_id && ! $admin_ran ) {
			Sobiforms_Submission_Store::update_mail_status( $submission_id, 'skipped' );
		}

		if ( class_exists( 'Sobiforms_Automations' ) && Sobiforms_Automations::form_has_active_automation( $form ) ) {
			Sobiforms_Automations::dispatch_for_submit( $form, $validated, $submission_id, $source_meta, $client_submit_token );
		}

		wp_send_json_success( self::resolve_success_response( $form ) );
	}

	/**
	 * Insert submission row and persist uploaded files when save action is enabled.
	 *
	 * @param int   $form_id         Form ID.
	 * @param array $form            Form definition.
	 * @param array  $validated       Validated submission (updated when files are stored).
	 * @param string $ip_hash         Hashed submitter IP.
	 * @param array  $source_meta     Source page metadata.
	 * @param array  $pending_uploads Pending file uploads keyed by field id.
	 * @return int|WP_Error Submission ID, or 0 when save action is off.
	 */
	private static function persist_submission( $form_id, $form, &$validated, $ip_hash, $source_meta, $pending_uploads ) {
		if ( ! Sobiforms_Form_Repository::form_saves_submissions( $form ) ) {
			return 0;
		}

		$values = is_array( $validated['values'] ?? null ) ? $validated['values'] : array();
		// Freeze page/ACF meta snapshot for audit and later token resolve (#086).
		if ( ! empty( $source_meta['page_meta'] ) && is_array( $source_meta['page_meta'] ) ) {
			$values['_page_meta'] = $source_meta['page_meta'];
		}

		$submission_id = Sobiforms_Submission_Store::insert(
			array_merge(
				array(
					'form_id' => $form_id,
					'values'  => $values,
					'name'    => $validated['name'],
					'email'   => $validated['email'],
					'message' => $validated['message'],
					'ip_hash' => $ip_hash,
				),
				$source_meta
			),
			$form
		);

		if ( ! $submission_id ) {
			return new WP_Error( 'save', 'insert_failed' );
		}

		if ( ! empty( $pending_uploads ) ) {
			$stored_values = self::persist_submission_files( $form_id, $submission_id, $validated );
			if ( is_wp_error( $stored_values ) ) {
				return $stored_values;
			}
			$validated['values'] = $stored_values;
		}

		return (int) $submission_id;
	}

	/**
	 * Queue webhook delivery after a successful ham submission.
	 *
	 * @param array  $form                Form definition.
	 * @param array  $validated           Validated submission.
	 * @param int    $submission_id       Stored submission ID, or 0.
	 * @param array  $source_meta         Source page metadata.
	 * @param string $client_submit_token Client dedup token from the verified submit request.
	 */
	private static function maybe_dispatch_webhook( $form, $validated, $submission_id, $source_meta, $client_submit_token = '' ) {
		if ( class_exists( 'Sobiforms_Automations' ) && Sobiforms_Automations::form_has_active_automation( $form ) ) {
			Sobiforms_Automations::dispatch_for_submit( $form, $validated, $submission_id, $source_meta, $client_submit_token );
			return;
		}

		if ( ! class_exists( 'Sobiforms_Webhooks' ) ) {
			return;
		}

		if ( $submission_id ) {
			Sobiforms_Webhooks::maybe_dispatch_for_submission( $submission_id );
			return;
		}

		Sobiforms_Webhooks::maybe_dispatch_ephemeral( $form, $validated, $source_meta, $client_submit_token );
	}

	/**
	 * Build AJAX success payload — inline message and/or server-side redirect URL.
	 *
	 * Falls back to inline message when redirect page is missing or unpublished.
	 *
	 * @param array $form Form definition.
	 * @return array{message: string, redirect_url?: string}
	 */
	private static function resolve_success_response( $form ) {
		$message = ! empty( $form['success_message'] )
			? $form['success_message']
			: __( 'Thank you! Your message has been sent.', 'sobi-forms' );

		if ( Sobiforms_Form_Repository::SUCCESS_ACTION_REDIRECT !== ( $form['success_action'] ?? Sobiforms_Form_Repository::SUCCESS_ACTION_MSG ) ) {
			return array( 'message' => $message );
		}

		$page_id = (int) ( $form['redirect_page_id'] ?? 0 );
		if ( $page_id <= 0 ) {
			return array( 'message' => $message );
		}

		$permalink = get_permalink( $page_id );
		if ( ! $permalink || is_wp_error( $permalink ) ) {
			return array( 'message' => $message );
		}

		$post = get_post( $page_id );
		if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status ) {
			return array( 'message' => $message );
		}

		return array(
			'message'      => $message,
			'redirect_url' => $permalink);
	}

	/**
	 * Validate POST data against form schema.
	 *
	 * @param array $form Form definition.
	 * @return array|WP_Error
	 */
	private static function validate_submission( $form ) {
		$values          = array();
		$pending_uploads = array();
		$name            = '';
		$email           = '';
		$message         = '';

		$flat_snapshot = Sobiforms_Conditional_Logic::extract_post_field_values( $form );
		$flat_snapshot = Sobiforms_Conditional_Logic::merge_post_file_field_values( $form, $flat_snapshot );
		$visibility_map = Sobiforms_Conditional_Logic::compute_visibility_map( $form['fields'], $flat_snapshot );

		foreach ( $form['fields'] as $field ) {
			$type = $field['type'];

			if ( Sobiforms_Form_Repository::is_layout_field( $type ) ) {
				continue;
			}

			$field_id = sanitize_key( (string) ( $field['id'] ?? '' ) );
			if ( '' === $field_id ) {
				continue;
			}

			if ( ! Sobiforms_Form_Repository::is_hidden_field( $type ) ) {
				if ( isset( $visibility_map[ $field_id ] ) && ! $visibility_map[ $field_id ] ) {
					continue;
				}
			}

			$key = 'sobiforms_field_' . $field['id'];

			if ( Sobiforms_Form_Repository::is_file_field( $type ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX form submission; validated in validate_uploaded_file().
				$file = isset( $_FILES[ $key ] ) ? $_FILES[ $key ] : array( 'error' => UPLOAD_ERR_NO_FILE );
				$upload_valid = Sobiforms_File_Upload::validate_uploaded_file( $file, $field );
				if ( is_wp_error( $upload_valid ) ) {
					return $upload_valid;
				}
				if ( ! empty( $upload_valid['empty'] ) ) {
					continue;
				}

				$pending_uploads[ $field['id'] ] = array(
					'field'     => $field,
					'validated' => $upload_valid,
				);

				$values[ $field['id'] ] = array(
					'label'         => Sobiforms_Form_Repository::submission_field_label( $field ),
					'type'          => 'file',
					'original_name' => $upload_valid['original_name'],
				);
				continue;
			}

			// Nonce verified via check_ajax_referer() in handle(); values sanitized below per field type.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX form submission.
			$raw = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';

			if ( 'checkbox' === $type ) {
				$field = Sobiforms_Form_Repository::normalize_checkbox_fields( array( $field ) )[0];
				$raw = is_array( $raw ) ? $raw : array();
				$allowed = array_map(
					array( 'Sobiforms_Form_Repository', 'strip_linked_text_plain' ),
					$field['options'] ?? array()
				);
				$selected = array();

				foreach ( $raw as $part ) {
					$part = sanitize_text_field( (string) $part );
					if ( '' === $part || ! in_array( $part, $allowed, true ) ) {
						continue;
					}
					if ( ! in_array( $part, $selected, true ) ) {
						$selected[] = $part;
					}
				}

				$value = $selected;

				if ( Sobiforms_Form_Repository::field_has_checkbox_option_required( $field ) ) {
					foreach ( $field['options'] as $option_index => $option_label ) {
						if ( ! Sobiforms_Form_Repository::checkbox_option_is_required( $field, $option_index ) ) {
							continue;
						}
						$plain_required = Sobiforms_Form_Repository::strip_linked_text_plain( $option_label );
						if ( ! in_array( $plain_required, $selected, true ) ) {
							return new WP_Error( 'required', 'missing' );
						}
					}
				} elseif ( ! empty( $field['required'] ) && empty( $selected ) ) {
					return new WP_Error( 'required', 'missing' );
				}
			} elseif ( 'textarea' === $type ) {
				$value = sanitize_textarea_field( $raw );
			} elseif ( 'email' === $type ) {
				$value = sanitize_email( $raw );
			} elseif ( 'phone' === $type ) {
				$value = self::sanitize_phone( $raw );
			} elseif ( 'url' === $type ) {
				$value = self::sanitize_url_field( $raw );
				if ( false === $value ) {
					return new WP_Error( 'url', 'invalid' );
				}
			} elseif ( 'number' === $type ) {
				$value = is_numeric( $raw ) ? (string) $raw : sanitize_text_field( $raw );
			} elseif ( 'date' === $type ) {
				$value = self::sanitize_date_field( $raw, $field );
				if ( false === $value ) {
					return new WP_Error( 'date', 'invalid' );
				}
			} elseif ( Sobiforms_Form_Repository::is_hidden_field( $type ) ) {
				$value = sanitize_text_field( $raw );
			} else {
				$value = sanitize_text_field( $raw );
			}

			if ( ! empty( $field['required'] ) && 'checkbox' !== $type && '' === $value ) {
				return new WP_Error( 'required', 'missing' );
			}

			if ( 'email' === $type && ! empty( $field['required'] ) && ! is_email( $value ) ) {
				return new WP_Error( 'email', 'invalid' );
			}

			if ( 'number' === $type && '' !== $value && ! is_numeric( $value ) ) {
				return new WP_Error( 'number', 'invalid' );
			}

			if ( 'number' === $type && '' !== $value && is_numeric( $value ) ) {
				$num = (float) $value;
				if ( isset( $field['min'] ) && $num < (float) $field['min'] ) {
					return new WP_Error( 'number', 'invalid' );
				}
				if ( isset( $field['max'] ) && $num > (float) $field['max'] ) {
					return new WP_Error( 'number', 'invalid' );
				}
			}

			if ( 'textarea' === $type && '' !== $value && isset( $field['maxLength'] ) ) {
				$max_length = (int) $field['maxLength'];
				if ( $max_length > 0 && mb_strlen( $value ) > $max_length ) {
					return new WP_Error( 'maxlength', 'invalid' );
				}
			}

			if ( 'text' === $type && '' !== $value ) {
				$len = mb_strlen( $value );
				if ( isset( $field['minLength'] ) && $len < (int) $field['minLength'] ) {
					return new WP_Error( 'minlength', 'invalid' );
				}
				$max_length = Sobiforms_Form_Repository::field_effective_max_length( $field );
				if ( $max_length > 0 && $len > $max_length ) {
					return new WP_Error( 'maxlength', 'invalid' );
				}
			}

			if ( in_array( $type, array( 'select', 'radio' ), true ) ) {
				$allowed = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
				if ( '' !== $value && ! in_array( $value, $allowed, true ) ) {
					return new WP_Error( 'option', 'invalid' );
				}
			}

			$values[ $field['id'] ] = array(
				'label' => Sobiforms_Form_Repository::submission_field_label( $field ),
				'type'  => $type,
				'value' => $value,
			);

			if ( 'text' === $type && '' === $name && $value ) {
				$name = $value;
			}
			if ( 'email' === $type && is_email( $value ) ) {
				$email = $value;
			}
			if ( 'textarea' === $type && $value ) {
				$message = $value;
			}
		}

		return array(
			'values'          => $values,
			'pending_uploads' => $pending_uploads,
			'name'            => $name,
			'email'           => $email,
			'message'         => $message,
		);
	}

	/**
	 * Whether PHP dropped POST/FILES due to post_max_size.
	 *
	 * @return bool
	 */
	private static function is_post_max_size_exceeded() {
		$method = isset( $_SERVER['REQUEST_METHOD'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
			: '';
		if ( 'POST' !== $method ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked before nonce is available.
		if ( ! empty( $_POST ) || ! empty( $_FILES ) ) {
			return false;
		}

		$content_length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		if ( $content_length <= 0 ) {
			return false;
		}

		$post_max = wp_convert_hr_to_bytes( ini_get( 'post_max_size' ) );
		if ( $post_max > 0 ) {
			return $content_length > $post_max;
		}

		return true;
	}

	/**
	 * Replace pending file placeholders with spam-safe metadata (no disk write).
	 *
	 * @param array $validated Validated submission.
	 * @return array
	 */
	private static function build_spam_file_values( $validated ) {
		$values  = $validated['values'];
		$pending = $validated['pending_uploads'] ?? array();

		foreach ( $pending as $field_id => $item ) {
			$values[ $field_id ] = Sobiforms_File_Upload::build_spam_value_entry(
				$item['field'],
				$item['validated']
			);
		}

		return $values;
	}

	/**
	 * Move validated uploads to storage and update submission values.
	 *
	 * @param int   $form_id       Form ID.
	 * @param int   $submission_id Submission ID.
	 * @param array $validated     Validated submission.
	 * @return array|WP_Error
	 */
	private static function persist_submission_files( $form_id, $submission_id, $validated ) {
		$values        = $validated['values'];
		$pending       = $validated['pending_uploads'] ?? array();
		$moved_paths   = array();

		foreach ( $pending as $field_id => $item ) {
			$stored = Sobiforms_File_Upload::store_submission_file(
				$item['validated'],
				$form_id,
				$submission_id
			);

			if ( is_wp_error( $stored ) ) {
				Sobiforms_File_Upload::rollback_submission_files( $submission_id, $moved_paths );
				return $stored;
			}

			if ( ! empty( $stored['absolute_path'] ) ) {
				$moved_paths[] = $stored['absolute_path'];
			}

			$values[ $field_id ] = Sobiforms_File_Upload::build_value_entry( $item['field'], $stored );
		}

		if ( ! Sobiforms_Submission_Store::update_values( $submission_id, $values ) ) {
			Sobiforms_File_Upload::rollback_submission_files( $submission_id, $moved_paths );
			return new WP_Error( 'file', 'persist_failed' );
		}

		return $values;
	}

	/**
	 * Send notification email.
	 *
	 * @param array $form          Form definition.
	 * @param array $validated     Validated submission.
	 * @param int   $submission_id Stored submission ID, or 0.
	 * @param array $source_meta   Source page metadata.
	 * @return bool
	 */
	private static function send_email( $form, $validated, $submission_id = 0, $source_meta = array() ) {
		$source_meta = is_array( $source_meta ) ? $source_meta : array();
		$raw         = (string) ( $form['recipient_email'] ?? '' );

		// Resolve {{acf.*}} / {{meta.post.*}} / field tokens in Recipients (#086).
		if ( '' !== $raw && class_exists( 'Sobiforms_Template_Resolver' ) && false !== strpos( $raw, '{{' ) ) {
			$raw = Sobiforms_Template_Resolver::resolve(
				$raw,
				Sobiforms_Template_Resolver::build_resolver_context(
					'admin',
					$form,
					$validated,
					absint( $submission_id ),
					$source_meta
				),
				Sobiforms_Template_Resolver::FORMAT_PLAIN_TEXT
			);
		}

		// After token resolve, only real emails remain (empty tokens drop out).
		$defaults_raw = Sobiforms_Form_Repository::sanitize_recipient_emails( $raw, false );
		if ( false === $defaults_raw ) {
			// e.g. only whitespace/commas left after empty tokens → no recipients.
			if ( '' === trim( preg_replace( '/[;,\s]+/', '', (string) $raw ) ) ) {
				$defaults_raw = '';
			} else {
				return false;
			}
		}

		$default_emails = '' === $defaults_raw
			? array()
			: array_map( 'trim', explode( ',', $defaults_raw ) );

		/**
		 * Filter admin notification recipient emails before send.
		 *
		 * Pro conditional workflows may replace the list when routing rules match.
		 * Return an empty array to skip sending.
		 *
		 * @param string[] $emails        Default recipient emails (may be empty).
		 * @param array    $form          Form definition.
		 * @param array    $validated     Validated submission.
		 * @param int      $submission_id Stored submission ID, or 0.
		 * @param array    $source_meta   Source page metadata.
		 */
		$emails = apply_filters(
			'sobiforms_admin_notification_recipients',
			$default_emails,
			$form,
			$validated,
			absint( $submission_id ),
			is_array( $source_meta ) ? $source_meta : array()
		);

		if ( ! is_array( $emails ) ) {
			$emails = $default_emails;
		}

		// Validate/dedupe filtered list without the per-stored-list max of 10
		// (matched routing rules may union to more addresses).
		$clean = array();
		$seen  = array();
		foreach ( $emails as $email ) {
			$email = sanitize_email( is_string( $email ) ? trim( $email ) : '' );
			if ( ! is_email( $email ) ) {
				continue;
			}
			$key = strtolower( $email );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$clean[]      = $email;
		}

		if ( empty( $clean ) ) {
			return false;
		}

		$to = implode( ', ', $clean );

		$template = Sobiforms_Email_Templates::resolve_admin_notification(
			$form,
			$validated,
			$submission_id,
			is_array( $source_meta ) ? $source_meta : array()
		);

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$reply_to = sanitize_email( $validated['email'] ?? '' );
		if ( $reply_to ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		return self::send_html_mail(
			$to,
			$template['subject'],
			$template['body'],
			$headers,
			array(
				'form_id'       => absint( $form['id'] ?? 0 ),
				'submission_id' => absint( $submission_id ),
				'mail_type'     => 'notification',
			)
		);
	}

	/**
	 * Send HTML mail with site name as sender (not default "WordPress").
	 *
	 * @param string|string[]   $to          Recipient(s).
	 * @param string            $subject     Subject line.
	 * @param string            $body        HTML body.
	 * @param string[]          $headers     Optional extra headers.
	 * @param array|null        $log_context Optional failure log context (form_id, submission_id, mail_type).
	 * @return bool
	 */
	private static function send_html_mail( $to, $subject, $body, $headers = array(), $log_context = null ) {
		if ( empty( $headers ) ) {
			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		}

		$sent = Sobiforms_Mail::send( $to, $subject, $body, $headers );

		if ( ! $sent && is_array( $log_context ) && ! empty( $log_context['form_id'] ) ) {
			$recipient = is_array( $to ) ? implode( ', ', $to ) : (string) $to;
			Sobiforms_Mail_Log::insert_failure(
				array_merge(
					$log_context,
					array(
						'recipient' => $recipient,
						'subject'   => $subject,
						'body'      => $body,
						'headers'   => $headers,
					)
				)
			);
		}

		return $sent;
	}

	/**
	 * Send visitor confirmation email when enabled.
	 *
	 * @param array $form          Form definition.
	 * @param array $validated     Validated submission.
	 * @param int   $submission_id Stored submission ID, or 0.
	 * @param array $source_meta   Source page metadata.
	 */
	private static function maybe_send_confirmation_email( $form, $validated, $submission_id = 0, $source_meta = array() ) {
		if ( ! Sobiforms_Form_Repository::form_sends_confirmation( $form ) ) {
			return;
		}

		self::send_confirmation_email( $form, $validated, $submission_id, $source_meta );
	}

	/**
	 * Send a simple confirmation email to the visitor (no submitted field values).
	 *
	 * @param array $form          Form definition.
	 * @param array $validated     Validated submission.
	 * @param int   $submission_id Stored submission ID, or 0.
	 * @param array $source_meta   Source page metadata.
	 * @return bool
	 */
	private static function send_confirmation_email( $form, $validated, $submission_id = 0, $source_meta = array() ) {
		$field_id = sanitize_key( $form['confirmation_email_field_id'] ?? '' );
		if ( '' === $field_id ) {
			return false;
		}

		$values = $validated['values'] ?? array();
		if ( ! isset( $values[ $field_id ] ) ) {
			return false;
		}

		$raw = $values[ $field_id ]['value'] ?? '';
		$to  = sanitize_email( is_string( $raw ) ? $raw : '' );
		if ( ! is_email( $to ) ) {
			return false;
		}

		$template = Sobiforms_Email_Templates::resolve_visitor_confirmation(
			$form,
			$validated,
			$submission_id,
			is_array( $source_meta ) ? $source_meta : array()
		);

		return self::send_html_mail(
			$to,
			$template['subject'],
			$template['body'],
			array(),
			array(
				'form_id'       => absint( $form['id'] ?? 0 ),
				'submission_id' => absint( $submission_id ),
				'mail_type'     => 'confirmation',
			)
		);
	}

	/**
	 * @return string
	 */
	public static function filter_mail_from_name_site() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * @return string
	 */
	public static function filter_mail_content_type_html() {
		return 'text/html';
	}

	/**
	 * Sanitize date field to Y-m-d or empty string.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field definition.
	 * @return string|false Normalized date, empty string, or false when invalid.
	 */
	private static function sanitize_date_field( $raw, $field ) {
		$parsed = Sobiforms_Form_Repository::parse_iso_date( $raw );
		if ( false === $parsed ) {
			return false;
		}

		if ( '' === $parsed ) {
			return '';
		}

		$min_date = ! empty( $field['minDate'] ) ? (string) $field['minDate'] : '';
		$max_date = ! empty( $field['maxDate'] ) ? (string) $field['maxDate'] : '';

		if ( ! Sobiforms_Form_Repository::iso_date_within_bounds( $parsed, $min_date, $max_date ) ) {
			return false;
		}

		return $parsed;
	}

	/**
	 * Permissive phone sanitization (digits, plus, spaces, dashes).
	 *
	 * @param string $raw Raw POST value.
	 * @return string
	 */
	private static function sanitize_phone( $raw ) {
		$raw = sanitize_text_field( $raw );
		return preg_replace( '/[^\d+\s\-]/', '', $raw );
	}

	/**
	 * Sanitize a visitor URL field (http/https only). Empty input returns ''.
	 *
	 * @param mixed $raw Raw POST value.
	 * @return string|false Sanitized URL, empty string, or false when non-empty but invalid.
	 */
	private static function sanitize_url_field( $raw ) {
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( '' === $raw ) {
			return '';
		}

		if ( mb_strlen( $raw ) > Sobiforms_Form_Repository::MAX_URL_LENGTH ) {
			return false;
		}

		$url = esc_url_raw( $raw );
		if ( ! self::is_allowed_http_url( $url ) ) {
			return false;
		}

		return $url;
	}

	/**
	 * Whether a URL is valid and uses http or https.
	 *
	 * @param string $url Sanitized URL.
	 * @return bool
	 */
	private static function is_allowed_http_url( $url ) {
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return false;
		}

		$parsed = wp_parse_url( $url );
		if ( empty( $parsed['scheme'] ) ) {
			return false;
		}

		return in_array( strtolower( $parsed['scheme'] ), array( 'http', 'https' ), true );
	}

	/**
	 * Frozen page title, path, and verified source post ID from the browser at submit.
	 *
	 * @return array{source_title: string, source_path: string, source_post_id: int}
	 */
	private static function parse_submission_source_from_post() {
		if ( ! apply_filters( 'sobiforms_capture_submission_source', true ) ) {
			return array(
				'source_title'   => '',
				'source_path'    => '',
				'source_post_id' => 0,
			);
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX; nonce verified in handle() before storage.
		$title = isset( $_POST['source_title'] )
			? Sobiforms_Submission_Store::sanitize_source_title( wp_unslash( $_POST['source_title'] ) )
			: '';
		$path = isset( $_POST['source_path'] )
			? Sobiforms_Submission_Store::sanitize_source_path( wp_unslash( $_POST['source_path'] ) )
			: '';
		$post_id = isset( $_POST['source_post_id'] ) ? absint( wp_unslash( $_POST['source_post_id'] ) ) : 0;
		$sig     = isset( $_POST['source_post_sig'] )
			? sanitize_text_field( wp_unslash( $_POST['source_post_sig'] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// Forged or missing signature → silent skip (no trusted post context).
		if ( $post_id > 0 && ! Sobiforms_Submission_Store::verify_source_post_id( $post_id, $sig ) ) {
			$post_id = 0;
		}

		return array(
			'source_title'   => $title,
			'source_path'    => $path,
			'source_post_id' => $post_id,
		);
	}

	/**
	 * Hash visitor IP.
	 *
	 * @return string
	 */
	private static function hash_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}

	/**
	 * Max submissions per hashed IP per hour (0 = disabled).
	 *
	 * @return int
	 */
	public static function get_rate_limit_per_hour() {
		if ( null !== self::$rate_limit_cache ) {
			return self::$rate_limit_cache;
		}

		self::$rate_limit_cache = Sobiforms_Apps_Antispam::get_rate_limit_per_hour();

		return self::$rate_limit_cache;
	}

	/**
	 * @param string $ip_hash Hashed IP.
	 * @return bool
	 */
	private static function is_rate_limited( $ip_hash ) {
		$limit = self::get_rate_limit_per_hour();
		if ( $limit <= 0 ) {
			return false;
		}

		$key   = 'sobiforms_rate_' . substr( $ip_hash, 0, 32 );
		$count = (int) get_transient( $key );
		return $count >= $limit;
	}

	/**
	 * @param string $ip_hash Hashed IP.
	 */
	private static function increment_rate_limit( $ip_hash ) {
		$key   = 'sobiforms_rate_' . substr( $ip_hash, 0, 32 );
		$count = (int) get_transient( $key );
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
	}
}
