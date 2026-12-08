<?php
/**
 * WhatsApp Notification Module for Authyo OTP for Contact Form 7
 *
 * After a successful verified CF7 form submission, sends a WhatsApp
 * notification to the admin-configured phone number using the Authyo API.
 *
 * --- DEVELOPER NOTES ---
 * Template  : wp_form_submission (set in TEMPLATE_NAME constant below).
 *
 * Variables : A single "formData" key whose value is a comma-separated
 *             string of all submitted text fields, e.g.:
 *             "Name: John Doe, Email: test@abc.com, Message: Hello"
 *
 *             This is built automatically from the CF7 form tags — no
 *             manual field mapping required. File uploads, submit buttons,
 *             and internal plugin fields are excluded automatically.
 *
 * Phone     : Admin enters number with country code (e.g. +91XXXXXXXXXX).
 *             The + is stripped before sending so the API receives pure
 *             digits: 91XXXXXXXXXX.
 *
 * Everything else (credentials, admin phone, per-form enable/disable)
 * is managed from the plugin admin panel — no code changes needed.
 * -----------------------
 *
 * @package Authyo_OTP_CF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CF7_Authyo_WhatsApp_Notify
 */
class CF7_Authyo_WhatsApp_Notify {

	/**
	 * Authyo notification API endpoint.
	 */
	const API_ENDPOINT = 'https://app.authyo.io/api/v1/notifications/order';

	/**
	 * Maximum characters allowed for the admin phone number field.
	 * Kept here so the admin class can reference it without a magic number.
	 */
	const MAX_PHONE_CHARS = 20;

	/**
	 * Maximum characters allowed for the formData variable sent in the
	 * WhatsApp message. WhatsApp template variables have a platform limit;
	 * we enforce 1000 characters to stay safely within that boundary.
	 */
	const MAX_FORM_DATA_CHARS = 1000;

	/**
	 * Maximum characters allowed for a single textarea field value.
	 * Textarea fields are the most common source of long content; trimming
	 * them individually keeps the overall message clean and well-formed.
	 */
	const MAX_TEXTAREA_CHARS = 500;

	/**
	 * WhatsApp template name confirmed by Authyo.
	 */
	const TEMPLATE_NAME = 'wp_form_submission';

	/**
	 * CF7 field base types that produce no text output and must be
	 * excluded from the WhatsApp notification automatically.
	 *
	 * 'file'       — file upload fields (paths must never be sent)
	 * 'submit'     — submit buttons
	 * 'captcha'    — reCAPTCHA fields
	 * 'hidden'     — hidden fields (OTP tokens, etc.)
	 * 'quiz'       — quiz/anti-spam fields
	 */
	const NON_TEXT_FIELD_TYPES = [ 'file', 'submit', 'captcha', 'hidden', 'quiz' ];

	/**
	 * Constructor — registers the post-submission hook.
	 */
	public function __construct() {
		// Priority 25 — after OTP guard (9) and leads capture (20).
		add_action( 'wpcf7_before_send_mail', [ $this, 'send_notification' ], 25, 1 );
	}

	/**
	 * Triggered after a CF7 form passes OTP verification and leads are saved.
	 * Sends a WhatsApp notification to the admin-configured phone number.
	 *
	 * @param WPCF7_ContactForm $contact_form The current CF7 form object.
	 */
	public function send_notification( $contact_form ) {

		// 1. Load settings.
		$settings = function_exists( 'authyo_cf7_get_settings' )
			? authyo_cf7_get_settings()
			: [];

		$wn = $settings['whatsapp_notify'] ?? [];

		// 2. Global module toggle.
		if ( empty( $wn['enabled'] ) ) {
			return;
		}

		// 3. Admin phone number — strip everything except digits before sending.
		$raw_phone   = sanitize_text_field( $wn['admin_phone'] ?? '' );
		$admin_phone = preg_replace( '/[^0-9]/', '', $raw_phone );

		if ( empty( $admin_phone ) ) {
			$this->log( 'Skipped: admin phone number is not configured or contains no digits.' );
			return;
		}

		// 4. Per-form toggle.
		$form_id     = (int) $contact_form->id();
		$form_config = $wn['forms'][ $form_id ] ?? [];
		if ( empty( $form_config['enabled'] ) ) {
			return;
		}

		// 5. Get CF7 submitted data.
		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission ) {
			return;
		}
		$posted_data = $submission->get_posted_data();

		// 6. Build the formData string from all submitted text fields.
		$variables = $this->build_variables( $posted_data, $contact_form );

		// 7. Build API payload.
		$payload = [
			'to'           => $admin_phone,
			'authWay'      => 'whatsapp',
			'templateType' => self::TEMPLATE_NAME,
			'variables'    => $variables,
		];

		// 8. Fire and record status in the lead row saved at priority 20.
		$sent    = $this->call_api( $payload );
		$lead_id = CF7_Authyo_Leads_Manager::$last_lead_id;

		if ( $lead_id > 0 ) {
			$leads_manager = new CF7_Authyo_Leads_Manager();
			$leads_manager->update_whatsapp_status( $lead_id, $sent ? 'sent' : 'failed' );
		}
	}

	/**
	 * Builds the "formData" variable string from all submitted CF7 text fields.
	 *
	 * Iterates through the form tags in their original order, skips
	 * file uploads, submit buttons, internal/hidden fields, and empty
	 * values, then produces a single comma-separated string:
	 *
	 *   "Name: John Doe, Email: test@abc.com, Message: Hello"
	 *
	 * This string is sent as the sole variable to the Authyo template.
	 * Works automatically for any CF7 form — no manual field mapping needed.
	 *
	 * @param array             $posted_data  CF7 submitted field values.
	 * @param WPCF7_ContactForm $contact_form The current CF7 form object.
	 * @return array                          [ 'formData' => string ]
	 */
	private function build_variables( array $posted_data, $contact_form ): array {
		if ( ! method_exists( $contact_form, 'scan_form_tags' ) ) {
			return [ 'formData' => '' ];
		}

		$file_fields = $this->get_file_field_names( $contact_form );
		$parts       = [];

		foreach ( $contact_form->scan_form_tags() as $tag ) {

			// Skip tags that have no name (e.g. static HTML tags in form).
			if ( empty( $tag->name ) ) {
				continue;
			}

			// Skip non-text field types (file, submit, captcha, hidden, quiz).
			if ( in_array( $tag->basetype, self::NON_TEXT_FIELD_TYPES, true ) ) {
				continue;
			}

			// Skip internal CF7 and Authyo fields (OTP tokens, nonces, etc.).
			if ( $this->is_internal_field( $tag->name ) ) {
				continue;
			}

			// Get the submitted value and format it safely.
			$raw_value = $posted_data[ $tag->name ] ?? '';
			$value     = $this->format_field_value( $raw_value, $tag->name, $file_fields );

			// Skip fields that have no value — no point sending "Name: ".
			if ( '' === $value ) {
				continue;
			}

			// Trim textarea values at field level so a long message field
			// never consumes the entire message budget on its own.
			if ( 'textarea' === $tag->basetype && mb_strlen( $value ) > self::MAX_TEXTAREA_CHARS ) {
				$value = mb_substr( $value, 0, self::MAX_TEXTAREA_CHARS ) . '...';
			}

			// Get a human-readable label for this field.
			$label = $this->get_field_label( $tag );

			$parts[] = $label . ': ' . $value;
		}

		$form_data = implode( ' | ', $parts );

		// Safety net: if the total still exceeds MAX_FORM_DATA_CHARS (e.g. many
		// fields), trim at the last complete field boundary before the limit.
		if ( mb_strlen( $form_data ) > self::MAX_FORM_DATA_CHARS ) {
			$trimmed   = mb_substr( $form_data, 0, self::MAX_FORM_DATA_CHARS );
			$last_pipe = mb_strrpos( $trimmed, ' | ' );
			$form_data = ( false !== $last_pipe )
				? mb_substr( $trimmed, 0, $last_pipe ) . '...'
				: $trimmed . '...';
		}

		return [
			'formData' => $form_data,
		];
	}

	/**
	 * Returns the display label for a CF7 form tag.
	 *
	 * CF7 stores label text in $tag->labels (set from the form HTML).
	 * If no label is found, falls back to formatting the field name:
	 *   "your-name"    → "Your Name"
	 *   "client_email" → "Client Email"
	 *
	 * @param WPCF7_FormTag $tag The CF7 form tag object.
	 * @return string            Human-readable label.
	 */
	private function get_field_label( $tag ): string {
		if ( ! empty( $tag->labels ) && is_array( $tag->labels ) ) {
			$label = trim( wp_strip_all_tags( $tag->labels[0] ) );
			if ( '' !== $label ) {
				return $label;
			}
		}

		// Fallback: convert "your-field_name" → "Your Field Name".
		return ucwords( str_replace( [ '-', '_' ], ' ', $tag->name ) );
	}

	/**
	 * Checks whether a field name belongs to CF7 or Authyo internals
	 * and should be excluded from the WhatsApp notification.
	 *
	 * Excluded prefixes:
	 *   _wpcf7          — CF7 internal meta fields
	 *   cf7_authyo_     — Authyo OTP verification tokens
	 *   cf7-authyo-     — Authyo OTP tokens (hyphenated variant)
	 *   _authyo         — Any other Authyo internal field
	 *
	 * @param string $field_name The CF7 field name to check.
	 * @return bool              True if the field should be skipped.
	 */
	private function is_internal_field( string $field_name ): bool {
		$internal_prefixes = [
			'_wpcf7',
			'cf7_authyo_',
			'cf7-authyo-',
			'_authyo',
		];

		foreach ( $internal_prefixes as $prefix ) {
			if ( 0 === strpos( $field_name, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the field names of all file-upload and non-text fields
	 * in the given form.
	 *
	 * @param WPCF7_ContactForm $contact_form The CF7 form object.
	 * @return string[]                        Field names to skip.
	 */
	private function get_file_field_names( $contact_form ): array {
		if ( ! method_exists( $contact_form, 'scan_form_tags' ) ) {
			return [];
		}

		$skip = [];
		foreach ( $contact_form->scan_form_tags() as $tag ) {
			if ( empty( $tag->name ) ) {
				continue;
			}
			// basetype strips trailing * from required fields (e.g. "file*" → "file").
			if ( in_array( $tag->basetype, self::NON_TEXT_FIELD_TYPES, true ) ) {
				$skip[] = $tag->name;
			}
		}

		return $skip;
	}

	/**
	 * Safely formats a single CF7 field value for inclusion in a WhatsApp message.
	 *
	 * Rules:
	 *  1. File fields         → always return '' (never send file paths).
	 *  2. Array values        → join non-empty items as "Option A, Option B"
	 *                           (handles checkbox groups and multi-select).
	 *  3. Everything else     → sanitize_text_field() on the string value.
	 *
	 * @param mixed    $value       Raw value from CF7 posted_data.
	 * @param string   $field_name  CF7 field name (used for file-field check).
	 * @param string[] $file_fields Known file-field names from get_file_field_names().
	 * @return string               Clean, safe plain-text value.
	 */
	private function format_field_value( $value, string $field_name, array $file_fields ): string {
		// 1. Never send file paths.
		if ( in_array( $field_name, $file_fields, true ) ) {
			return '';
		}

		// 2. Arrays — checkbox groups, multi-select.
		if ( is_array( $value ) ) {
			$items = array_filter(
				array_map( 'sanitize_text_field', $value ),
				static function ( $item ) {
					return '' !== $item;
				}
			);
			return implode( ', ', $items );
		}

		// 3. Plain scalar value.
		return sanitize_text_field( (string) $value );
	}

	/**
	 * Sends the payload to the Authyo notification API.
	 *
	 * Uses the same Client ID and Client Secret stored in the plugin's
	 * General settings (already decrypted by authyo_cf7_get_settings()).
	 *
	 * Failures never interrupt the CF7 form flow — they are logged silently.
	 *
	 * @param array $payload Request body.
	 * @return bool True if the API accepted the request (2xx), false otherwise.
	 */
	private function call_api( array $payload ): bool {
		$settings      = function_exists( 'authyo_cf7_get_settings' ) ? authyo_cf7_get_settings() : [];
		$client_id     = $settings['client_id'] ?? '';
		$client_secret = $settings['client_secret'] ?? '';

		if ( empty( $client_id ) || empty( $client_secret ) ) {
			$this->log( 'Skipped: API credentials (Client ID / Client Secret) are not configured in the General tab.' );
			return false;
		}

		$response = wp_remote_post(
			self::API_ENDPOINT,
			[
				'timeout'     => 15,
				'redirection' => 2,
				'headers'     => [
					'Content-Type'  => 'application/json',
					'clientId'      => $client_id,
					'clientSecret'  => $client_secret,
				],
				'body'        => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE ),
				'data_format' => 'body',
			]
		);

		if ( is_wp_error( $response ) ) {
			$this->log( 'API request failed: ' . $response->get_error_message() );
			return false;
		}

		$http_code = wp_remote_retrieve_response_code( $response );
		if ( $http_code < 200 || $http_code >= 300 ) {
			$this->log( 'API returned HTTP ' . $http_code . '. Body: ' . wp_remote_retrieve_body( $response ) );
			return false;
		}

		return true;
	}

	/**
	 * Logs a debug message only when WP_DEBUG is true.
	 * Sensitive data (credentials, phone numbers) is never logged.
	 *
	 * @param string $message The message to log.
	 */
	private function log( string $message ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[Authyo CF7 WA Notify] ' . $message );
		}
	}
}