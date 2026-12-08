<?php
/**
 * Input validation and sanitization.
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

namespace WPSPStockReturnAlert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitizes settings input and validates visitor-submitted email addresses.
 *
 * @since 1.0.0
 */
class Validator {

	/**
	 * Sanitizes the settings array as submitted by the settings form.
	 *
	 * @since  1.0.0
	 * @param  mixed $input Raw input.
	 * @return array<string, mixed> Sanitized settings.
	 */
	public static function sanitize_settings( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = Config::get_defaults();

		// A field the settings form does not show is not in the submission; it keeps what is saved instead of snapping back to the default.
		$stored   = get_option( Config::OPTION_SETTINGS, array() );
		$defaults = array_merge( $defaults, is_array( $stored ) ? array_intersect_key( $stored, $defaults ) : array() );

		$sanitized                               = array();
		$sanitized['enabled']                    = ! empty( $input['enabled'] );
		$sanitized['form_heading']               = sanitize_text_field( $input['form_heading'] ?? $defaults['form_heading'] );
		$sanitized['form_message']               = sanitize_textarea_field( $input['form_message'] ?? $defaults['form_message'] );
		$sanitized['email_placeholder']          = sanitize_text_field( $input['email_placeholder'] ?? $defaults['email_placeholder'] );
		$sanitized['button_label']               = sanitize_text_field( $input['button_label'] ?? $defaults['button_label'] );
		$sanitized['success_message']            = sanitize_text_field( $input['success_message'] ?? $defaults['success_message'] );
		$sanitized['already_subscribed_message'] = sanitize_text_field( $input['already_subscribed_message'] ?? $defaults['already_subscribed_message'] );
		$sanitized['double_optin']               = array_key_exists( 'double_optin', $input ) ? ! empty( $input['double_optin'] ) : (bool) $defaults['double_optin'];
		$sanitized['confirm_message']            = sanitize_text_field( $input['confirm_message'] ?? $defaults['confirm_message'] );
		$sanitized['confirm_subject']            = sanitize_text_field( $input['confirm_subject'] ?? $defaults['confirm_subject'] );
		$sanitized['confirm_body']               = sanitize_textarea_field( $input['confirm_body'] ?? $defaults['confirm_body'] );
		$sanitized['email_subject']              = sanitize_text_field( $input['email_subject'] ?? $defaults['email_subject'] );
		$sanitized['email_body']                 = sanitize_textarea_field( $input['email_body'] ?? $defaults['email_body'] );

		return $sanitized;
	}

	/**
	 * Validates a visitor-submitted email address.
	 *
	 * @since  1.0.0
	 * @param  string $email Raw email address.
	 * @return string        The sanitized email, or an empty string if invalid.
	 */
	public static function validate_email( string $email ): string {
		$email = sanitize_email( $email );

		return is_email( $email ) ? $email : '';
	}
}
