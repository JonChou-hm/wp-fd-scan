<?php
/**
 * Email notification settings validation.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Email_Settings_Validator
 */
class NXTAF_Email_Settings_Validator {


	/**
	 * Sanitize email settings and merge into the plugin settings array.
	 *
	 * @param  array                       $raw_settings      Raw settings payload.
	 * @param  array                       $existing_settings Existing stored settings.
	 * @param  NXTAF_Notification_Registry $registry          Notification registry.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $raw_settings, $existing_settings, $registry ) {
		$settings      = $registry instanceof NXTAF_Notification_Registry ? $registry->merge_email_settings( $existing_settings ) : array();
		$raw_settings  = is_array( $raw_settings ) ? $raw_settings : array();
		$email_payload = isset( $raw_settings['notifications']['email'] ) && is_array( $raw_settings['notifications']['email'] )
		? $raw_settings['notifications']['email']
		: array();

		if ( isset( $email_payload['global'] ) && is_array( $email_payload['global'] ) ) {
			$settings['notifications']['email']['global'] = $this->sanitize_global_settings(
				$email_payload['global'],
				$settings['notifications']['email']['global']
			);
		}

		if ( isset( $email_payload['events'] ) && is_array( $email_payload['events'] ) ) {
			foreach ( $registry->get_email_event_definitions() as $event_key => $definition ) {
				if ( ! array_key_exists( $event_key, $email_payload['events'] ) || ! is_array( $email_payload['events'][ $event_key ] ) ) {
					continue;
				}

				$settings['notifications']['email']['events'][ $event_key ] = $this->sanitize_event_settings(
					$email_payload['events'][ $event_key ],
					isset( $settings['notifications']['email']['events'][ $event_key ] ) ? $settings['notifications']['email']['events'][ $event_key ] : array(),
					$definition
				);
			}
		}

		return $settings;
	}

	/**
	 * Sanitize one event key for settings routes.
	 *
	 * @param  string                      $event_key Event key.
	 * @param  NXTAF_Notification_Registry $registry  Notification registry.
	 * @return string
	 */
	public function sanitize_event_key( $event_key, $registry ) {
		$event_key = sanitize_key( (string) $event_key );

		return $registry instanceof NXTAF_Notification_Registry && $registry->get_definition( $event_key ) ? $event_key : '';
	}

	/**
	 * Validate a test email request.
	 *
	 * @param  string                      $event_key Event key.
	 * @param  string                      $recipient Recipient email.
	 * @param  NXTAF_Notification_Registry $registry  Notification registry.
	 * @return array<string, mixed>
	 */
	public function validate_test_request( $event_key, $recipient, $registry ) {
		$event_key = $this->sanitize_event_key( $event_key, $registry );
		$recipient = sanitize_email( (string) $recipient );

		if ( '' === $event_key ) {
			return NXTAF_Response::error( __( 'Notification event not found.', 'nxt-affiliate' ) );
		}

		if ( '' === $recipient ) {
			return NXTAF_Response::error( __( 'Enter a valid email address for the test email.', 'nxt-affiliate' ) );
		}

		return NXTAF_Response::success(
			'',
			array(
				'event_key' => $event_key,
				'recipient' => $recipient,
			)
		);
	}

	/**
	 * Sanitize global Email settings.
	 *
	 * @param  array $raw_global      Raw global settings.
	 * @param  array $existing_global Existing global settings.
	 * @return array<string, mixed>
	 */
	protected function sanitize_global_settings( $raw_global, $existing_global ) {
		$raw_global       = is_array( $raw_global ) ? $raw_global : array();
		$existing_global  = is_array( $existing_global ) ? $existing_global : array();
		$content_types    = NXTAF_Config::get_notification_email_content_types();
		$alignments       = NXTAF_Config::get_notification_email_header_alignments();
		$font_families    = NXTAF_Config::get_notification_email_font_families();
		$content_type     = sanitize_text_field( (string) ( isset( $raw_global['content_type'] ) ? $raw_global['content_type'] : '' ) );
		$header_alignment = sanitize_key( (string) ( isset( $raw_global['header_alignment'] ) ? $raw_global['header_alignment'] : '' ) );
		$font_family      = sanitize_key( (string) ( isset( $raw_global['font_family'] ) ? $raw_global['font_family'] : '' ) );

		if ( ! isset( $content_types[ $content_type ] ) ) {
			$content_type = isset( $existing_global['content_type'] ) ? $existing_global['content_type'] : 'text/html';
		}

		if ( ! isset( $alignments[ $header_alignment ] ) ) {
			$header_alignment = isset( $existing_global['header_alignment'] ) ? sanitize_key( (string) $existing_global['header_alignment'] ) : 'left';
		}

		if ( ! isset( $alignments[ $header_alignment ] ) ) {
			$header_alignment = 'left';
		}

		if ( ! isset( $font_families[ $font_family ] ) ) {
			$font_family = isset( $existing_global['font_family'] ) ? sanitize_key( (string) $existing_global['font_family'] ) : 'helvetica';
		}

		if ( ! isset( $font_families[ $font_family ] ) ) {
			$font_family = 'helvetica';
		}

		return array(
			'enabled'               => ! empty( $raw_global['enabled'] ) ? 1 : 0,
			'from_name'             => NXTAF_Sanitizer::clean_text( isset( $raw_global['from_name'] ) ? $raw_global['from_name'] : '' ),
			'from_address'          => $this->sanitize_fallback_email( isset( $raw_global['from_address'] ) ? $raw_global['from_address'] : '', isset( $existing_global['from_address'] ) ? $existing_global['from_address'] : '' ),
			'reply_to_address'      => sanitize_email( (string) ( isset( $raw_global['reply_to_address'] ) ? $raw_global['reply_to_address'] : '' ) ),
			'content_type'          => $content_type,
			'logo_url'              => NXTAF_Sanitizer::clean_url( isset( $raw_global['logo_url'] ) ? $raw_global['logo_url'] : '' ),
			'logo_width'            => $this->sanitize_logo_width( isset( $raw_global['logo_width'] ) ? $raw_global['logo_width'] : 180 ),
			'header_alignment'      => $header_alignment,
			'font_family'           => $font_family,
			'footer_text'           => wp_kses_post( wp_unslash( (string) ( isset( $raw_global['footer_text'] ) ? $raw_global['footer_text'] : '' ) ) ),
			'accent_color'          => $this->sanitize_hex_color( isset( $raw_global['accent_color'] ) ? $raw_global['accent_color'] : '', isset( $existing_global['accent_color'] ) ? $existing_global['accent_color'] : '#2271b1' ),
			'background_color'      => $this->sanitize_hex_color( isset( $raw_global['background_color'] ) ? $raw_global['background_color'] : '', isset( $existing_global['background_color'] ) ? $existing_global['background_color'] : '#f6f7f7' ),
			'body_background_color' => $this->sanitize_hex_color( isset( $raw_global['body_background_color'] ) ? $raw_global['body_background_color'] : '', isset( $existing_global['body_background_color'] ) ? $existing_global['body_background_color'] : '#ffffff' ),
			'text_color'            => $this->sanitize_hex_color( isset( $raw_global['text_color'] ) ? $raw_global['text_color'] : '', isset( $existing_global['text_color'] ) ? $existing_global['text_color'] : '#1d2327' ),
		);
	}

	/**
	 * Sanitize one event settings block.
	 *
	 * @param  array $raw_event      Raw event settings.
	 * @param  array $existing_event Existing event settings.
	 * @param  array $definition     Event definition.
	 * @return array<string, mixed>
	 */
	protected function sanitize_event_settings( $raw_event, $existing_event, $definition ) {
		$raw_event         = is_array( $raw_event ) ? $raw_event : array();
		$existing_event    = is_array( $existing_event ) ? $existing_event : array();
		$definition        = is_array( $definition ) ? $definition : array();
		$allowed_modes     = isset( $definition['recipient_modes'] ) && is_array( $definition['recipient_modes'] ) ? $definition['recipient_modes'] : array();
		$recipient_mode    = sanitize_key( (string) ( isset( $raw_event['recipient_mode'] ) ? $raw_event['recipient_mode'] : '' ) );
		$custom_recipients = array_key_exists( 'custom_recipients', $raw_event )
		? $raw_event['custom_recipients']
		: ( isset( $existing_event['custom_recipients'] ) ? $existing_event['custom_recipients'] : '' );

		if ( ! in_array( $recipient_mode, $allowed_modes, true ) ) {
			$recipient_mode = isset( $existing_event['recipient_mode'] ) ? sanitize_key( (string) $existing_event['recipient_mode'] ) : '';
		}

		if ( ! in_array( $recipient_mode, $allowed_modes, true ) ) {
			$recipient_mode = isset( $definition['default_recipient_mode'] ) ? $definition['default_recipient_mode'] : 'custom';
		}

		return array(
			'enabled'            => ! empty( $raw_event['enabled'] ) ? 1 : 0,
			'recipient_mode'     => $recipient_mode,
			'custom_recipients'  => $this->sanitize_email_list( $custom_recipients ),
			'subject_template'   => NXTAF_Sanitizer::clean_textarea( isset( $raw_event['subject_template'] ) ? $raw_event['subject_template'] : '' ),
			'heading_template'   => NXTAF_Sanitizer::clean_text( isset( $raw_event['heading_template'] ) ? $raw_event['heading_template'] : '' ),
			'body_template'      => wp_kses_post( wp_unslash( (string) ( isset( $raw_event['body_template'] ) ? $raw_event['body_template'] : '' ) ) ),
			'additional_content' => wp_kses_post( wp_unslash( (string) ( isset( $raw_event['additional_content'] ) ? $raw_event['additional_content'] : '' ) ) ),
		);
	}

	/**
	 * Sanitize a fallback email setting.
	 *
	 * @param  mixed  $value    Raw email.
	 * @param  string $fallback Fallback email.
	 * @return string
	 */
	protected function sanitize_fallback_email( $value, $fallback = '' ) {
		$email = sanitize_email( (string) $value );

		if ( '' !== $email ) {
			return $email;
		}

		$fallback = sanitize_email( (string) $fallback );

		return '' !== $fallback ? $fallback : sanitize_email( (string) get_option( 'admin_email', '' ) );
	}

	/**
	 * Sanitize a comma-separated list of custom recipient emails.
	 *
	 * @param  mixed $emails Raw email list.
	 * @return string
	 */
	protected function sanitize_email_list( $emails ) {
		$parts     = preg_split( '/[\r\n,;]+/', (string) wp_unslash( $emails ) );
		$sanitized = array();

		foreach ( (array) $parts as $part ) {
			$email = sanitize_email( trim( (string) $part ) );

			if ( '' !== $email ) {
				$sanitized[] = $email;
			}
		}

		return implode( ', ', array_values( array_unique( $sanitized ) ) );
	}

	/**
	 * Sanitize one hex color.
	 *
	 * @param  mixed  $color    Raw color.
	 * @param  string $fallback Fallback value.
	 * @return string
	 */
	protected function sanitize_hex_color( $color, $fallback ) {
		$color = sanitize_hex_color( (string) $color );

		if ( '' !== $color && null !== $color ) {
			return $color;
		}

		return sanitize_hex_color( (string) $fallback ) ? sanitize_hex_color( (string) $fallback ) : '#000000';
	}

	/**
	 * Sanitize the email logo width.
	 *
	 * @param  mixed $width Raw width.
	 * @return int
	 */
	protected function sanitize_logo_width( $width ) {
		$width = absint( $width );

		if ( $width < 40 ) {
			return 180;
		}

		return min( 600, $width );
	}
}
