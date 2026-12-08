<?php
/**
 * Handles front-end submissions.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_Submission
 */
class Fillnova_Submission {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_fillnova_submit', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_nopriv_fillnova_submit', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Generic error.
	 *
	 * @param string $message Message.
	 * @param array  $errors  Field errors.
	 */
	protected static function fail( $message, $errors = array() ) {
		wp_send_json_error(
			array(
				'message' => $message,
				'errors'  => (object) $errors,
			)
		);
	}

	/**
	 * Handle the AJAX submission.
	 */
	public static function handle() {
		// Public forms intentionally don't use nonces (they break with page caching).
		// Spam is handled by honeypot, time trap, rate limiting and optional captcha.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$form_id = isset( $_POST['fillnova_form_id'] ) ? absint( $_POST['fillnova_form_id'] ) : 0;
		$form    = Fillnova_Forms::get( $form_id );
		if ( ! $form || 'publish' !== $form['status'] ) {
			self::fail( __( 'This form is not available.', 'fillnova' ) );
		}
		$s = $form['settings'];

		// Honeypot – pretend success so bots don't retry.
		if ( ! empty( $s['honeypot'] ) && fillnova_get_setting( 'honeypot_enabled', 1 ) && ! empty( $_POST['fillnova_hp'] ) ) {
			wp_send_json_success( array( 'message' => wp_kses_post( $s['success_message'] ) ) );
		}

		// Time trap: humans need more than 2 seconds.
		$ts = isset( $_POST['fillnova_ts'] ) ? absint( $_POST['fillnova_ts'] ) : 0;
		if ( apply_filters( 'fillnova_time_trap', (bool) fillnova_get_setting( 'time_trap', 1 ), $form ) && $ts && ( time() - $ts ) < 2 ) {
			self::fail( __( 'You submitted too quickly. Please try again.', 'fillnova' ) );
		}

		// Rate limit per IP + form.
		$ip  = fillnova_client_ip();
		$key = 'fillnova_rl_' . md5( $ip . '|' . $form_id );
		$hit = (int) get_transient( $key );
		$limit = (int) fillnova_get_setting( 'rate_limit', 10 );
		if ( $limit > 0 && $hit >= (int) apply_filters( 'fillnova_rate_limit', $limit, $form ) ) {
			self::fail( __( 'Too many submissions. Please wait a few minutes and try again.', 'fillnova' ) );
		}

		if ( ! empty( $s['require_login'] ) && ! is_user_logged_in() ) {
			self::fail( __( 'Please log in to submit this form.', 'fillnova' ) );
		}
		if ( ! empty( $s['entry_limit'] ) && Fillnova_Entries::count( $form_id ) >= (int) $s['entry_limit'] ) {
			self::fail( $s['limit_message'] );
		}

		if ( ! Fillnova_Captcha::verify( $s['captcha'], $_POST ) ) {
			self::fail( __( 'Captcha verification failed. Please try again.', 'fillnova' ) );
		}

		$raw_all = isset( $_POST['fillnova'] ) && is_array( $_POST['fillnova'] ) ? map_deep( wp_unslash( $_POST['fillnova'] ), 'sanitize_textarea_field' ) : array();
		// phpcs:enable

		$result = self::process_values( $form, $raw_all );
		$values = $result['values'];
		$errors = $result['errors'];
		$hidden = $result['hidden'];

		// File uploads.
		$files_meta = array();
		foreach ( $form['fields'] as $field ) {
			if ( 'file' !== $field['type'] || in_array( $field['id'], $hidden, true ) ) {
				continue;
			}
			$check = self::validate_files( $field );
			if ( is_wp_error( $check ) ) {
				$errors[ $field['id'] ] = $check->get_error_message();
			}
		}

		$errors = apply_filters( 'fillnova_validate_submission', $errors, $form, $values, $raw_all );

		if ( ! empty( $errors ) ) {
			self::fail( __( 'Please correct the highlighted fields.', 'fillnova' ), $errors );
		}

		foreach ( $form['fields'] as $field ) {
			if ( 'file' !== $field['type'] || in_array( $field['id'], $hidden, true ) ) {
				continue;
			}
			$uploaded = self::store_files( $field );
			if ( is_wp_error( $uploaded ) ) {
				self::fail( $uploaded->get_error_message(), array( $field['id'] => $uploaded->get_error_message() ) );
			}
			$values[ $field['id'] ] = wp_list_pluck( $uploaded, 'url' );
			$files_meta             = array_merge( $files_meta, wp_list_pluck( $uploaded, 'file' ) );
		}

		$source = isset( $_POST['fillnova_source'] ) ? esc_url_raw( wp_unslash( $_POST['fillnova_source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$meta   = array(
			'source_url' => $source,
			'files'      => $files_meta,
		);

		$values = apply_filters( 'fillnova_entry_data', $values, $form, $raw_all );
		$meta   = apply_filters( 'fillnova_entry_meta', $meta, $form, $values );

		$entry_id = 0;
		if ( ! empty( $s['store_entries'] ) ) {
			$entry_id = (int) apply_filters( 'fillnova_pre_insert_entry', 0, $form, $values, $meta );
			if ( ! $entry_id ) {
				$entry_id = Fillnova_Entries::insert( $form_id, $values, $meta );
			}
		}

		set_transient( $key, $hit + 1, 10 * MINUTE_IN_SECONDS );

		Fillnova_Notifications::send( $form, $values, $entry_id );

		do_action( 'fillnova_after_submission', $entry_id, $form, $values, $meta );

		$response = array(
			'entryId' => $entry_id,
			'message' => Fillnova_Notifications::autop_outside_tables( wp_kses_post( Fillnova_Notifications::merge_tags( $s['success_message'], $form, $values, $entry_id ) ) ),
		);
		if ( 'redirect' === $s['success_type'] && $s['redirect_url'] ) {
			$response['redirect'] = esc_url_raw( Fillnova_Notifications::merge_tags( $s['redirect_url'], $form, $values, $entry_id, true ) );
		}

		wp_send_json_success( apply_filters( 'fillnova_submission_response', $response, $form, $values, $entry_id ) );
	}

	/**
	 * Sanitize + validate values, honouring conditional logic.
	 *
	 * @param array $form    Form.
	 * @param array $raw_all Raw values.
	 * @return array { values, errors, hidden }
	 */
	public static function process_values( $form, $raw_all ) {
		$values = array();
		foreach ( $form['fields'] as $field ) {
			if ( ! Fillnova_Fields::is_input( $field ) || 'file' === $field['type'] ) {
				continue;
			}
			$raw                    = isset( $raw_all[ $field['id'] ] ) ? $raw_all[ $field['id'] ] : '';
			$values[ $field['id'] ] = Fillnova_Fields::sanitize_value( $field, $raw );
		}

		// Resolve visibility iteratively (conditions may depend on other conditional fields).
		$hidden = array();
		for ( $pass = 0; $pass < 3; $pass++ ) {
			$visible_values = array_diff_key( $values, array_flip( $hidden ) );
			$hidden         = array();
			foreach ( $form['fields'] as $field ) {
				if ( ! Fillnova_Logic::is_visible( $field, $visible_values ) ) {
					$hidden[] = $field['id'];
				}
			}
		}

		// Fields inside a hidden step (page break with conditions) are hidden too.
		$step_hidden = false;
		foreach ( $form['fields'] as $field ) {
			if ( 'pagebreak' === $field['type'] ) {
				$step_hidden = in_array( $field['id'], $hidden, true );
				continue;
			}
			if ( $step_hidden && ! in_array( $field['id'], $hidden, true ) ) {
				$hidden[] = $field['id'];
			}
		}

		$errors = array();
		foreach ( $form['fields'] as $field ) {
			if ( ! Fillnova_Fields::is_input( $field ) || 'file' === $field['type'] ) {
				continue;
			}
			if ( in_array( $field['id'], $hidden, true ) ) {
				unset( $values[ $field['id'] ] );
				continue;
			}
			$raw = isset( $raw_all[ $field['id'] ] ) ? $raw_all[ $field['id'] ] : '';
			$err = Fillnova_Fields::validate( $field, $values[ $field['id'] ], $raw );
			if ( ! $err && ! empty( $field['unique'] ) && ! Fillnova_Fields::is_empty( $values[ $field['id'] ] ) && Fillnova_Entries::value_exists( $form['id'], $field['id'], fillnova_value_to_string( $values[ $field['id'] ] ) ) ) {
				$err = fillnova_message( 'unique', array( 'label' => isset( $field['label'] ) ? $field['label'] : '' ) );
			}
			if ( $err ) {
				$errors[ $field['id'] ] = $err;
			}
		}

		return array(
			'values' => $values,
			'errors' => $errors,
			'hidden' => $hidden,
		);
	}

	/**
	 * Normalise $_FILES for a field.
	 *
	 * @param array $field Field.
	 * @return array List of single-file arrays.
	 */
	protected static function files_for( $field ) {
		$key = 'fillnova_files_' . $field['id'];
		// Public form submission: no nonce by design, to stay compatible with full-page caching (spam is blocked by honeypot, time-trap, rate limiting and optional CAPTCHA, as in Contact Form 7). Uploaded files are fully validated and stored via WordPress upload APIs in validate_files()/store_files().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		if ( empty( $_FILES[ $key ] ) || ! is_array( $_FILES[ $key ]['name'] ) ) {
			return array();
		}
		$f   = $_FILES[ $key ]; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		$out = array();
		foreach ( $f['name'] as $i => $name ) {
			if ( '' === $name || UPLOAD_ERR_NO_FILE === (int) $f['error'][ $i ] ) {
				continue;
			}
			$out[] = array(
				'name'     => sanitize_file_name( $name ),
				'type'     => $f['type'][ $i ],
				'tmp_name' => $f['tmp_name'][ $i ],
				'error'    => (int) $f['error'][ $i ],
				'size'     => (int) $f['size'][ $i ],
			);
		}
		return $out;
	}

	/**
	 * Allowed extensions for a field (intersection with WP allowed mimes).
	 *
	 * @param array $field Field.
	 * @return array ext => mime
	 */
	protected static function allowed_mimes( $field ) {
		$wp_mimes = get_allowed_mime_types();
		$exts     = array_filter( array_map( 'strtolower', array_map( 'trim', explode( ',', (string) fillnova_arr( $field, 'accept', '' ) ) ) ) );
		$blocked  = array( 'php', 'phtml', 'php3', 'php4', 'php5', 'phar', 'exe', 'js', 'html', 'htm', 'svg', 'sh', 'bat' );
		$out      = array();
		foreach ( $wp_mimes as $pattern => $mime ) {
			foreach ( explode( '|', $pattern ) as $ext ) {
				if ( in_array( $ext, $blocked, true ) ) {
					continue;
				}
				if ( empty( $exts ) || in_array( $ext, $exts, true ) ) {
					$out[ $ext ] = $mime;
				}
			}
		}
		return $out;
	}

	/**
	 * Validate uploaded files.
	 *
	 * @param array $field Field.
	 * @return true|WP_Error
	 */
	protected static function validate_files( $field ) {
		$files = self::files_for( $field );
		if ( empty( $files ) ) {
			if ( ! empty( $field['required'] ) ) {
				return new WP_Error( 'required', ! empty( $field['error_message'] ) ? $field['error_message'] : fillnova_message( 'required', array( 'label' => $field['label'] ) ) );
			}
			return true;
		}
		$max_files = max( 1, (int) fillnova_arr( $field, 'max_files', 1 ) );
		if ( count( $files ) > $max_files ) {
			/* translators: %d: number of files */
			return new WP_Error( 'too_many', sprintf( __( 'You can upload up to %d files.', 'fillnova' ), $max_files ) );
		}
		$max_bytes = (float) fillnova_arr( $field, 'max_size', 5 ) * MB_IN_BYTES;
		$max_bytes = min( $max_bytes, wp_max_upload_size() );
		$mimes     = self::allowed_mimes( $field );
		foreach ( $files as $file ) {
			if ( UPLOAD_ERR_OK !== $file['error'] ) {
				return new WP_Error( 'upload', __( 'The file could not be uploaded.', 'fillnova' ) );
			}
			if ( $file['size'] > $max_bytes ) {
				return new WP_Error( 'size', fillnova_message( 'file_size', array( 'file' => $file['name'], 'label' => $field['label'] ) ) );
			}
			$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $mimes );
			if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
				return new WP_Error( 'type', fillnova_message( 'file_type', array( 'file' => $file['name'], 'label' => $field['label'] ) ) );
			}
		}
		return true;
	}

	/**
	 * Move files into uploads/fillnova/YYYY/MM with random names.
	 *
	 * @param array $field Field.
	 * @return array|WP_Error List of [url, file].
	 */
	protected static function store_files( $field ) {
		$files = self::files_for( $field );
		if ( empty( $files ) ) {
			return array();
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		Fillnova_Install::create_upload_dir();

		$dir_filter = function ( $dirs ) {
			$sub            = '/fillnova' . $dirs['subdir'];
			$dirs['path']   = $dirs['basedir'] . $sub;
			$dirs['url']    = $dirs['baseurl'] . $sub;
			$dirs['subdir'] = $sub;
			return $dirs;
		};
		add_filter( 'upload_dir', $dir_filter );

		$mimes = self::allowed_mimes( $field );
		$out   = array();
		foreach ( $files as $file ) {
			$ext          = pathinfo( $file['name'], PATHINFO_EXTENSION );
			$base         = sanitize_file_name( pathinfo( $file['name'], PATHINFO_FILENAME ) );
			$file['name'] = substr( $base, 0, 40 ) . '-' . wp_generate_password( 10, false ) . '.' . strtolower( $ext );
			$moved        = wp_handle_upload(
				$file,
				array(
					'test_form' => false,
					'mimes'     => $mimes,
				)
			);
			if ( isset( $moved['error'] ) ) {
				remove_filter( 'upload_dir', $dir_filter );
				return new WP_Error( 'upload', $moved['error'] );
			}
			$out[] = array(
				'url'  => $moved['url'],
				'file' => $moved['file'],
			);
		}
		remove_filter( 'upload_dir', $dir_filter );
		return $out;
	}
}
