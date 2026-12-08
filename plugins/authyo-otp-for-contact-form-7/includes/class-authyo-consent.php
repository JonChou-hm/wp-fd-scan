<?php
/**
 * Consent Checkbox Module for Authyo OTP for Contact Form 7
 *
 * Automatically injects a consent notice (with optional checkbox) before the
 * submit button of enabled CF7 forms. The admin configures their Privacy Policy
 * and Terms of Use URLs in the plugin's Consent tab. The consent text is
 * customisable and supports {terms_link} and {privacy_link} placeholders.
 *
 * The checkbox is non-blocking — form submission is not prevented if unchecked.
 *
 * @package Authyo_OTP_CF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CF7_Authyo_Consent
 */
class CF7_Authyo_Consent {

	/**
	 * Default consent text shown when the admin has not customised it.
	 * Placeholders {terms_link} and {privacy_link} are replaced at render time.
	 */
	const DEFAULT_TEXT = 'By submitting this form, I agree to the {terms_link} and {privacy_link}.';

	/**
	 * Constructor — registers the CF7 form elements filter.
	 */
	public function __construct() {
		add_filter( 'wpcf7_form_elements', [ $this, 'inject_consent_checkbox' ], 10, 1 );
	}

	/**
	 * Injects the consent checkbox HTML before the submit button of the current CF7 form.
	 *
	 * Runs via the wpcf7_form_elements filter which provides the fully-rendered
	 * form HTML string. We use a single regex replacement to insert before the
	 * first <input type="submit"> so placement stays correct regardless of form layout.
	 *
	 * @param string $content Rendered CF7 form HTML.
	 * @return string         Modified HTML with consent block inserted, or original if not applicable.
	 */
	public function inject_consent_checkbox( string $content ): string {
		if ( ! function_exists( 'authyo_cf7_get_settings' ) ) {
			return $content;
		}

		// Get the contact form currently being rendered.
		$contact_form = function_exists( 'wpcf7_get_current_contact_form' )
			? wpcf7_get_current_contact_form()
			: null;

		if ( ! $contact_form ) {
			return $content;
		}

		$settings = authyo_cf7_get_settings();
		$consent  = $settings['consent'] ?? [];

		// 1. Global toggle.
		if ( empty( $consent['enabled'] ) ) {
			return $content;
		}

		// 2. Per-form toggle.
		$form_id     = (int) $contact_form->id();
		$form_config = $consent['forms'][ $form_id ] ?? [];
		if ( empty( $form_config['enabled'] ) ) {
			return $content;
		}

		// 3. Build and inject.
		$consent_html = $this->build_consent_html( $consent );

		// Insert once, before the first submit input.
		$content = preg_replace(
			'/(<input[^>]+type=["\']submit["\'][^>]*(?:\s*\/?>))/i',
			$consent_html . '$1',
			$content,
			1
		);

		return $content;
	}

	/**
	 * Builds the consent checkbox HTML block.
	 *
	 * The consent text is taken from admin settings (or default), HTML-escaped,
	 * and then the {terms_link} / {privacy_link} placeholders are replaced with
	 * safe anchor tags constructed from the admin-supplied URLs.
	 *
	 * @param array $consent Consent settings array from plugin options.
	 * @return string        Safe HTML string ready for direct output.
	 */
	private function build_consent_html( array $consent ): string {
		$privacy_url = esc_url( $consent['privacy_url'] ?? '' );
		$terms_url   = esc_url( $consent['terms_url'] ?? '' );
		$raw_text    = sanitize_textarea_field( $consent['consent_text'] ?? self::DEFAULT_TEXT );

		if ( '' === trim( $raw_text ) ) {
			$raw_text = self::DEFAULT_TEXT;
		}

		// Build link HTML — graceful fallback to plain text when URL is not set.
		$terms_link = $terms_url
			? '<a href="' . $terms_url . '" target="_blank" rel="noopener noreferrer">'
				. esc_html__( 'Terms of Use', 'authyo-otp-for-contact-form-7' )
				. '</a>'
			: esc_html__( 'Terms of Use', 'authyo-otp-for-contact-form-7' );

		$privacy_link = $privacy_url
			? '<a href="' . $privacy_url . '" target="_blank" rel="noopener noreferrer">'
				. esc_html__( 'Privacy Policy', 'authyo-otp-for-contact-form-7' )
				. '</a>'
			: esc_html__( 'Privacy Policy', 'authyo-otp-for-contact-form-7' );

		// Escape the admin text first, then substitute placeholders with safe link HTML.
		// The placeholders contain no HTML special chars, so they survive esc_html().
		$display_text = esc_html( $raw_text );
		$display_text = str_replace( '{terms_link}', $terms_link, $display_text );
		$display_text = str_replace( '{privacy_link}', $privacy_link, $display_text );

		return '<div class="authyo-consent-wrapper" style="margin-bottom:12px;">'
			. '<label class="authyo-consent-label" style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;font-size:13px;line-height:1.5;">'
			. '<input type="checkbox" name="authyo_consent" class="authyo-consent-checkbox" style="margin-top:3px;flex-shrink:0;">'
			. '<span class="authyo-consent-text">' . $display_text . '</span>'
			. '</label>'
			. '</div>';
	}
}
