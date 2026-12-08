<?php
/**
 * Webhooks delivery engine (light app).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Queue and send fixed JSON webhooks per form configuration.
 */
class Sobiforms_Webhooks {

	const CRON_HOOK                 = 'sobiforms_webhook_dispatch';
	const OPTION_SETTINGS           = 'sobiforms_webhook_settings';
	const PAYLOAD_VERSION       = 1;
	const SIGNATURE_HEADER      = 'X-Sobi-Signature';
	const DEDUP_TTL             = 5;
	const EPHEMERAL_PAYLOAD_TTL = 300;

	/**
	 * Register cron handler.
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_dispatch' ), 10, 1 );
		add_action( 'wp_ajax_sobiforms_webhook_test', array( __CLASS__, 'ajax_test' ) );
		self::maybe_migrate_site_settings();
	}

	/**
	 * One-time migration: copy former site-level URL onto enabled forms, then drop the option.
	 */
	private static function maybe_migrate_site_settings() {
		$stored = get_option( self::OPTION_SETTINGS, null );
		if ( ! is_array( $stored ) ) {
			return;
		}

		$url = isset( $stored['url'] ) ? Sobiforms_Form_Repository::sanitize_webhook_url( (string) $stored['url'], false ) : '';
		if ( is_string( $url ) && '' !== $url ) {
			global $wpdb;

			$table = Sobiforms_DB::forms_table_name();
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET webhook_url = %s WHERE webhook_enabled = 1 AND ( webhook_url = '' OR webhook_url IS NULL )",
					$url
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}

		delete_option( self::OPTION_SETTINGS );
	}

	/**
	 * Per-form webhook destination URL.
	 *
	 * @param array $form Form row.
	 * @return string
	 */
	public static function get_form_destination_url( $form ) {
		return isset( $form['webhook_url'] ) ? (string) $form['webhook_url'] : '';
	}

	/**
	 * Whether the webhooks app and form configuration allow delivery.
	 *
	 * @param array $form Form row.
	 * @return bool
	 */
	public static function is_form_webhook_active( $form ) {
		if ( empty( $form['webhook_enabled'] ) ) {
			return false;
		}

		$url = self::get_form_destination_url( $form );

		return '' !== $url && false !== Sobiforms_Form_Repository::sanitize_webhook_url( $url, true );
	}

	/**
	 * Dispatch for a stored submission when eligible.
	 *
	 * @param int $submission_id Submission row ID.
	 */
	public static function maybe_dispatch_for_submission( $submission_id ) {
		$submission_id = absint( $submission_id );
		if ( ! $submission_id ) {
			return;
		}

		$row = Sobiforms_Submission_Store::get_by_id( $submission_id );
		if ( ! $row || Sobiforms_Submission_Store::is_spam( $row ) ) {
			return;
		}

		if ( ! empty( $row['webhook_dispatched_at'] ) ) {
			return;
		}

		$form = Sobiforms_Form_Repository::get_by_id( (int) $row['form_id'] );
		if ( ! $form || ! self::is_form_webhook_active( $form ) ) {
			return;
		}

		self::queue_dispatch_for_submission( $submission_id );
	}

	/**
	 * Dispatch for forms without DB storage (transient dedup).
	 *
	 * @param array  $form              Form definition.
	 * @param array  $validated         Validated submission from Form_Handler.
	 * @param array  $source_meta       source_title, source_path.
	 * @param string $client_submit_token Per-render client token.
	 */
	public static function maybe_dispatch_ephemeral( $form, $validated, $source_meta, $client_submit_token ) {
		if ( ! self::is_form_webhook_active( $form ) ) {
			return;
		}

		$form_id = (int) ( $form['id'] ?? 0 );
		if ( ! $form_id ) {
			return;
		}

		$token = sanitize_text_field( (string) $client_submit_token );
		if ( '' === $token ) {
			$token = wp_generate_uuid4();
		}

		if ( ! self::claim_ephemeral_dedup( $form_id, $token ) ) {
			return;
		}

		$payload = self::build_ephemeral_payload( $form, $validated, $source_meta );
		$url     = self::get_form_destination_url( $form );

		if ( self::should_dispatch_ephemeral_async( $form, $validated, $source_meta ) ) {
			$key = 'sobiforms_webhook_ephemeral_' . wp_hash( $form_id . '|' . $token . '|' . microtime( true ) );

			set_transient(
				$key,
				array(
					'url'     => $url,
					'payload' => $payload,
				),
				self::EPHEMERAL_PAYLOAD_TTL
			);

			wp_schedule_single_event( time(), self::CRON_HOOK, array( $key ) );
			return;
		}

		self::send_json_post(
			$url,
			$payload,
			array(
				'form_id'       => $form_id,
				'submission_id' => 0,
			)
		);
	}

	/**
	 * Whether legacy webhook ephemeral dispatch should use WP-Cron instead of inline POST.
	 *
	 * @param array $form        Form row.
	 * @param array $validated   Validated submission.
	 * @param array $source_meta Source metadata.
	 * @return bool
	 */
	private static function should_dispatch_ephemeral_async( $form, $validated, $source_meta ) {
		/**
		 * Filter whether legacy webhook ephemeral dispatch is queued on WP-Cron.
		 *
		 * @param bool  $async       Default false (POST in the submit request).
		 * @param array $form        Form row.
		 * @param array $validated   Validated submission.
		 * @param array $source_meta Source metadata.
		 */
		return (bool) apply_filters( 'sobiforms_webhook_dispatch_async', false, $form, $validated, $source_meta );
	}

	/**
	 * Cron entry: submission ID (int) or ephemeral transient key (string).
	 *
	 * @param int|string $arg Submission ID or transient key.
	 */
	public static function run_scheduled_dispatch( $arg ) {
		if ( is_numeric( $arg ) ) {
			self::dispatch_for_submission( (int) $arg );
			return;
		}

		$key = sanitize_text_field( (string) $arg );
		$job = get_transient( $key );

		if ( ! is_array( $job ) || empty( $job['url'] ) || empty( $job['payload'] ) ) {
			delete_transient( $key );
			return;
		}

		$form_id = (int) ( $job['payload']['form']['id'] ?? 0 );

		self::send_json_post(
			(string) $job['url'],
			$job['payload'],
			array(
				'form_id'       => $form_id,
				'submission_id' => null,
			)
		);

		delete_transient( $key );
	}

	/**
	 * Mark dispatched and schedule cron for a submission row.
	 *
	 * @param int $submission_id Submission ID.
	 */
	private static function queue_dispatch_for_submission( $submission_id ) {
		if ( ! Sobiforms_Submission_Store::mark_webhook_dispatched( $submission_id ) ) {
			return;
		}

		wp_schedule_single_event( time(), self::CRON_HOOK, array( $submission_id ) );
	}

	/**
	 * Load submission + form and POST webhook JSON.
	 *
	 * @param int $submission_id Submission ID.
	 */
	private static function dispatch_for_submission( $submission_id ) {
		$row = Sobiforms_Submission_Store::get_by_id( $submission_id );
		if ( ! $row ) {
			return;
		}

		$form = Sobiforms_Form_Repository::get_by_id( (int) $row['form_id'] );
		if ( ! $form || ! self::is_form_webhook_active( $form ) ) {
			return;
		}

		if ( Sobiforms_Submission_Store::is_spam( $row ) ) {
			return;
		}

		$payload = self::build_submission_payload( $form, $row );
		self::send_json_post(
			self::get_form_destination_url( $form ),
			$payload,
			array(
				'form_id'       => (int) ( $form['id'] ?? 0 ),
				'submission_id' => $submission_id,
			)
		);
	}

	/**
	 * @param array $form Form row.
	 * @param array $row  Submission row (hydrated).
	 * @return array<string, mixed>
	 */
	private static function build_submission_payload( $form, $row ) {
		$submission = array(
			'id'         => (int) $row['id'],
			'created_at' => self::format_iso8601( $row['created_at'] ?? '' ),
			'values'     => self::map_values_for_payload( $row['values'] ?? array() ),
		);

		$source = self::build_source_page( $row );
		if ( null !== $source ) {
			$submission['source_page'] = $source;
		}

		return self::wrap_payload( $form, $submission );
	}

	/**
	 * @param array $form        Form row.
	 * @param array $validated   Validated handler output.
	 * @param array $source_meta Source metadata.
	 * @return array<string, mixed>
	 */
	private static function build_ephemeral_payload( $form, $validated, $source_meta ) {
		$submission = array(
			'id'         => null,
			'created_at' => self::format_iso8601( current_time( 'mysql' ) ),
			'values'     => self::map_values_for_payload( $validated['values'] ?? array() ),
		);

		$source = self::build_source_page( $source_meta );
		if ( null !== $source ) {
			$submission['source_page'] = $source;
		}

		return self::wrap_payload( $form, $submission );
	}

	/**
	 * @param array $form       Form row.
	 * @param array $submission Submission fragment.
	 * @return array<string, mixed>
	 */
	private static function wrap_payload( $form, $submission ) {
		return array(
			'sobiforms_webhook_version' => self::PAYLOAD_VERSION,
			'event'                     => 'form.submission.created',
			'form'                      => array(
				'id'    => (int) ( $form['id'] ?? 0 ),
				'title' => (string) ( $form['title'] ?? '' ),
				'slug'  => (string) ( $form['slug'] ?? '' ),
			),
			'submission'                => $submission,
		);
	}

	/**
	 * Map stored field values to webhook payload shape.
	 *
	 * @param array<string, array<string, mixed>> $values Field id => entry.
	 * @return array<string, mixed>
	 */
	private static function map_values_for_payload( $values ) {
		$out = array();

		foreach ( $values as $field_id => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$field_id = sanitize_key( (string) $field_id );
			if ( '' === $field_id ) {
				continue;
			}

			$type = $item['type'] ?? 'text';
			if ( 'file' === $type ) {
				$file_value = Sobiforms_File_Upload::build_webhook_file_value( $item );
				if ( ! empty( $file_value['url'] ) || ! empty( $file_value['name'] ) ) {
					$out[ $field_id ] = $file_value;
				}
				continue;
			}

			if ( array_key_exists( 'value', $item ) ) {
				$out[ $field_id ] = $item['value'];
			}
		}

		return $out;
	}

	/**
	 * @param array $row Row with source_title / source_path keys.
	 * @return array{title: string, path: string}|null
	 */
	private static function build_source_page( $row ) {
		$title = isset( $row['source_title'] ) ? (string) $row['source_title'] : '';
		$path  = isset( $row['source_path'] ) ? (string) $row['source_path'] : '';

		if ( '' === $title && '' === $path ) {
			return null;
		}

		return array(
			'title' => $title,
			'path'  => $path,
		);
	}

	/**
	 * @param string $mysql_datetime MySQL datetime string.
	 * @return string ISO-8601 or empty.
	 */
	private static function format_iso8601( $mysql_datetime ) {
		$mysql_datetime = (string) $mysql_datetime;
		if ( '' === $mysql_datetime || '0000-00-00 00:00:00' === $mysql_datetime ) {
			return gmdate( 'c' );
		}

		$timestamp = strtotime( $mysql_datetime );
		if ( false === $timestamp ) {
			return gmdate( 'c' );
		}

		return gmdate( 'c', $timestamp );
	}

	/**
	 * Admin AJAX: send a test ping to a webhook URL (builder; no submission stored).
	 */
	public static function ajax_test() {
		check_ajax_referer( 'sobiforms_webhook_test', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'sobi-forms' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; URL sanitized via sanitize_webhook_url().
		$raw_url = isset( $_POST['webhook_url'] ) ? wp_unslash( $_POST['webhook_url'] ) : '';
		$url     = Sobiforms_Form_Repository::sanitize_webhook_url( $raw_url, true );
		if ( false === $url ) {
			wp_send_json_error(
				array( 'message' => __( 'Enter a valid webhook URL (http or https).', 'sobi-forms' ) ),
				400
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$title = isset( $_POST['form_title'] ) ? sanitize_text_field( wp_unslash( $_POST['form_title'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$slug = isset( $_POST['form_slug'] ) ? sanitize_title( wp_unslash( $_POST['form_slug'] ) ) : '';

		$form = null;
		if ( $form_id ) {
			$form = Sobiforms_Form_Repository::get_by_id( $form_id );
			if ( $form ) {
				if ( '' === $title ) {
					$title = (string) ( $form['title'] ?? '' );
				}
				if ( '' === $slug ) {
					$slug = (string) ( $form['slug'] ?? '' );
				}
			}
		}

		if ( ! is_array( $form ) ) {
			$form = array(
				'id'     => $form_id,
				'title'  => $title,
				'slug'   => $slug,
				'fields' => array(),
			);
		}

		$result = self::send_automation_payload(
			$url,
			self::build_test_payload_for_form( $form ),
			array(),
			null,
			self::parse_signing_from_request()
		);

		if ( ! $result['ok'] ) {
			wp_send_json_error( array( 'message' => $result['error_message'] ), 400 );
		}

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %d: HTTP status code */
					__( 'Test run successful (HTTP %d).', 'sobi-forms' ),
					(int) $result['http_status']
				),
			)
		);
	}

	/**
	 * Fixed JSON payload for builder test pings (fallback when form has no fields).
	 *
	 * @param int    $form_id Form ID (0 for unsaved).
	 * @param string $title   Form title.
	 * @param string $slug    Form slug.
	 * @return array<string, mixed>
	 */
	public static function build_test_payload( $form_id, $title, $slug ) {
		return array(
			'sobiforms_webhook_version' => self::PAYLOAD_VERSION,
			'event'                     => 'form.webhook.test',
			'form'                      => array(
				'id'    => absint( $form_id ),
				'title' => (string) $title,
				'slug'  => (string) $slug,
			),
		);
	}

	/**
	 * Builder Run test payload: dummy submission when the form has fields, else minimal ping.
	 *
	 * @param array<string, mixed> $form Form row (id, title, slug, fields).
	 * @return array<string, mixed>
	 */
	public static function build_test_payload_for_form( $form ) {
		$form_id = is_array( $form ) ? (int) ( $form['id'] ?? 0 ) : 0;
		$title   = is_array( $form ) ? (string) ( $form['title'] ?? '' ) : '';
		$slug    = is_array( $form ) ? (string) ( $form['slug'] ?? '' ) : '';
		$fields  = is_array( $form ) && is_array( $form['fields'] ?? null ) ? $form['fields'] : array();

		if ( empty( $fields ) || ! class_exists( 'Sobiforms_Automations' ) ) {
			return self::build_test_payload( $form_id, $title, $slug );
		}

		$context = Sobiforms_Automations::build_test_context( $fields );

		return self::build_ephemeral_payload_public(
			array(
				'id'    => $form_id,
				'title' => $title,
				'slug'  => $slug,
			),
			is_array( $context['validated'] ?? null ) ? $context['validated'] : array(),
			is_array( $context['source_meta'] ?? null ) ? $context['source_meta'] : array()
		);
	}

	/**
	 * POST JSON to webhook URL; optionally log failures.
	 *
	 * @param string               $url         Destination URL.
	 * @param array<string, mixed> $payload     Payload array.
	 * @param array<string, mixed> $log_context Optional form_id, submission_id for failure logging.
	 * @return array{ok:bool,http_status:int|null,error_code:string,error_message:string}
	 */
	private static function send_json_post( $url, $payload, $log_context = null ) {
		$result = self::post_json( $url, $payload );

		if ( $result['ok'] || ! is_array( $log_context ) ) {
			return $result;
		}

		Sobiforms_Webhook_Log::insert_failure(
			array(
				'form_id'         => absint( $log_context['form_id'] ?? 0 ),
				'submission_id'   => isset( $log_context['submission_id'] ) ? absint( $log_context['submission_id'] ) : 0,
				'destination_url' => $url,
				'payload'         => $payload,
				'http_status'     => $result['http_status'],
				'error_message'   => $result['error_message'],
			)
		);

		if ( ! empty( $log_context['submission_id'] ) ) {
			Sobiforms_Submission_Store::clear_webhook_dispatched( (int) $log_context['submission_id'] );
		}

		return $result;
	}

	/**
	 * POST JSON for automation engine (with optional headers and failure logging).
	 *
	 * @param string               $url         Destination URL.
	 * @param array<string, mixed> $payload     Payload array.
	 * @param array<string, string> $headers    Optional HTTP headers.
	 * @param array<string, mixed> $log_context Optional form_id, submission_id, automation_id.
	 * @return array{ok:bool,http_status:int|null,error_code:string,error_message:string}
	 */
	public static function send_automation_payload( $url, $payload, $headers = array(), $log_context = null, $signing = null ) {
		$request_headers = array_merge(
			array(
				'Content-Type' => 'application/json; charset=utf-8',
				'User-Agent'   => 'SobiForms/' . SOBIFORMS_VERSION,
			),
			is_array( $headers ) ? $headers : array()
		);

		$result = self::post_json_with_headers( $url, $payload, $request_headers, $signing );

		if ( $result['ok'] || ! is_array( $log_context ) ) {
			return $result;
		}

		Sobiforms_Webhook_Log::insert_failure(
			array(
				'form_id'         => absint( $log_context['form_id'] ?? 0 ),
				'submission_id'   => isset( $log_context['submission_id'] ) ? absint( $log_context['submission_id'] ) : 0,
				'destination_url' => $url,
				'payload'         => $payload,
				'http_status'     => $result['http_status'],
				'error_message'   => $result['error_message'],
				'request_meta'    => self::build_automation_log_meta( $request_headers, $log_context ),
			)
		);

		return $result;
	}

	/**
	 * Build optional log metadata for automation Retry (headers + automation id).
	 *
	 * @param array<string, string> $headers     Outbound headers.
	 * @param array<string, mixed>    $log_context Logging context.
	 * @return array<string, mixed>
	 */
	private static function build_automation_log_meta( $headers, $log_context ) {
		$automation_id = sanitize_key( (string) ( $log_context['automation_id'] ?? '' ) );
		if ( '' === $automation_id && empty( $headers ) ) {
			return array();
		}

		$meta = array();
		if ( '' !== $automation_id ) {
			$meta['automation_id'] = $automation_id;
		}

		if ( is_array( $headers ) && ! empty( $headers ) ) {
			$meta['headers'] = $headers;
		}

		return $meta;
	}

	/**
	 * Build submission webhook payload (public facade for automations engine).
	 *
	 * @param array $form Form row.
	 * @param array $row  Submission row (hydrated).
	 * @return array<string, mixed>
	 */
	public static function build_submission_payload_public( $form, $row ) {
		return self::build_submission_payload( $form, $row );
	}

	/**
	 * Build ephemeral webhook payload (public facade for automations engine).
	 *
	 * @param array $form        Form row.
	 * @param array $validated   Validated handler output.
	 * @param array $source_meta Source metadata.
	 * @return array<string, mixed>
	 */
	public static function build_ephemeral_payload_public( $form, $validated, $source_meta ) {
		return self::build_ephemeral_payload( $form, $validated, $source_meta );
	}

	/**
	 * POST JSON for admin Retry (no automatic failure logging).
	 *
	 * @param string               $url     Destination URL.
	 * @param array<string, mixed> $payload Payload array.
	 * @return array{ok:bool,http_status:int|null,error_code:string,error_message:string}
	 */
	public static function dispatch_payload( $url, $payload ) {
		return self::post_json( $url, $payload );
	}

	/**
	 * POST JSON and return structured delivery result.
	 *
	 * @param string               $url     Destination URL.
	 * @param array<string, mixed> $payload Payload array.
	 * @return array{ok:bool,http_status:int|null,error_code:string,error_message:string}
	 */
	private static function post_json( $url, $payload, $signing = null ) {
		return self::post_json_with_headers(
			$url,
			$payload,
			array(
				'Content-Type' => 'application/json; charset=utf-8',
				'User-Agent'   => 'SobiForms/' . SOBIFORMS_VERSION,
			),
			$signing
		);
	}

	/**
	 * Build Stripe-style webhook signature header for a raw JSON body.
	 *
	 * @param string $body   Raw JSON request body.
	 * @param string $secret Shared signing secret.
	 * @return string
	 */
	public static function build_signature_header( $body, $secret ) {
		$timestamp = time();
		$signed    = hash_hmac( 'sha256', $timestamp . '.' . $body, (string) $secret );

		return 't=' . $timestamp . ',v1=' . $signed;
	}

	/**
	 * Parse optional signing config from builder test AJAX (Free tier).
	 *
	 * @return array{enabled:bool,secret:string}|null
	 */
	private static function parse_signing_from_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in ajax_test(); secret sanitized below.
		$secret = isset( $_POST['signing_secret'] ) ? (string) wp_unslash( $_POST['signing_secret'] ) : '';
		$secret = class_exists( 'Sobiforms_Automations' )
			? Sobiforms_Automations::sanitize_signing_secret( $secret )
			: preg_replace( '/[^a-zA-Z0-9]/', '', $secret );

		if ( '' === $secret ) {
			if ( class_exists( 'Sobiforms_Automations' ) ) {
				$secret = Sobiforms_Automations::generate_signing_secret();
			} else {
				return null;
			}
		}

		return array(
			'enabled' => true,
			'secret'  => $secret,
		);
	}

	/**
	 * POST JSON with explicit headers and return structured delivery result.
	 *
	 * @param string               $url     Destination URL.
	 * @param array<string, mixed> $payload Payload array.
	 * @param array<string, string> $headers HTTP headers.
	 * @param array{enabled?:bool,secret?:string}|null $signing Optional signing config.
	 * @return array{ok:bool,http_status:int|null,error_code:string,error_message:string}
	 */
	private static function post_json_with_headers( $url, $payload, $headers, $signing = null ) {
		$url = esc_url_raw( $url );
		if ( '' === $url || false === Sobiforms_Form_Repository::sanitize_webhook_url( $url, true ) ) {
			return array(
				'ok'            => false,
				'http_status'   => null,
				'error_code'    => 'invalid_url',
				'error_message' => __( 'Enter a valid webhook URL (http or https).', 'sobi-forms' ),
			);
		}

		$body = wp_json_encode( $payload );
		if ( ! is_string( $body ) ) {
			return array(
				'ok'            => false,
				'http_status'   => null,
				'error_code'    => 'unknown',
				'error_message' => __( 'Could not encode webhook payload.', 'sobi-forms' ),
			);
		}

		if ( is_array( $signing ) && ! empty( $signing['enabled'] ) && ! empty( $signing['secret'] ) ) {
			$headers[ self::SIGNATURE_HEADER ] = self::build_signature_header( $body, (string) $signing['secret'] );
		}

		/**
		 * Filter HTTP timeout (seconds) for outbound webhook POSTs.
		 *
		 * @param int $timeout Timeout in seconds.
		 */
		$timeout = (int) apply_filters( 'sobiforms_webhook_http_timeout', 5 );
		if ( $timeout < 1 ) {
			$timeout = 1;
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'headers' => $headers,
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			$message = $response->get_error_message();
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'Sobi Forms webhook failed: ' . $message );
			}

			return array(
				'ok'            => false,
				'http_status'   => null,
				'error_code'    => Sobiforms_Webhook_Log::derive_error_code( $message, null ),
				'error_message' => $message,
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			$message = sprintf(
				/* translators: %d: HTTP status code */
				__( 'Webhook returned HTTP %d.', 'sobi-forms' ),
				$code
			);

			return array(
				'ok'            => false,
				'http_status'   => $code,
				'error_code'    => Sobiforms_Webhook_Log::derive_error_code( $message, $code ),
				'error_message' => $message,
			);
		}

		return array(
			'ok'            => true,
			'http_status'   => $code,
			'error_code'    => '',
			'error_message' => '',
		);
	}

	/**
	 * Claim a short-lived dedup slot for no-storage submissions.
	 *
	 * @param int    $form_id Form ID.
	 * @param string $token   Client submit token.
	 * @return bool True when this request may dispatch.
	 */
	private static function claim_ephemeral_dedup( $form_id, $token ) {
		$key = 'sobiforms_webhook_dedup_' . md5( $form_id . '|' . $token );

		if ( get_transient( $key ) ) {
			return false;
		}

		set_transient( $key, 1, self::DEDUP_TTL );

		return true;
	}
}
