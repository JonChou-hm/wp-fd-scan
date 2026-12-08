<?php
/**
 * Admin notification and visitor confirmation email template assembly.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves per-form email subject/body with legacy fallbacks.
 */
class Sobiforms_Email_Templates {

	const SUBJECT_MAX = 200;
	const BODY_MAX    = 50000;

	/**
	 * Resolve admin notification email content.
	 *
	 * @param array<string, mixed>      $form          Form row.
	 * @param array<string, mixed>      $validated     Validated submission.
	 * @param int                       $submission_id Stored submission ID.
	 * @param array<string, mixed>      $source_meta   Source metadata.
	 * @param array<string, mixed>|null $action        Optional admin action row.
	 * @return array{subject: string, body: string}
	 */
	public static function resolve_admin_notification( $form, $validated, $submission_id, $source_meta, $action = null ) {
		$legacy  = self::legacy_admin_notification( $form, $validated, $submission_id, $source_meta );
		$action  = is_array( $action ) ? $action : self::get_action_row( $form, Sobiforms_Submission_Actions::ACTION_ADMIN );
		$context = Sobiforms_Template_Resolver::build_resolver_context(
			'admin',
			$form,
			$validated,
			$submission_id,
			$source_meta
		);

		$custom_subject = trim( (string) ( $action['email_subject'] ?? '' ) );
		$custom_body    = trim( (string) ( $action['email_body'] ?? '' ) );

		if ( '' === $custom_subject && '' === $custom_body ) {
			return $legacy;
		}

		$subject = '' !== $custom_subject
			? Sobiforms_Template_Resolver::resolve(
				$custom_subject,
				$context,
				Sobiforms_Template_Resolver::FORMAT_PLAIN_TEXT
			)
			: $legacy['subject'];

		$body = '' !== $custom_body
			? self::wrap_html_document(
				Sobiforms_Template_Resolver::resolve(
					$custom_body,
					$context,
					Sobiforms_Template_Resolver::FORMAT_HTML_BODY
				)
			)
			: $legacy['body'];

		return array(
			'subject' => $subject,
			'body'    => $body,
		);
	}

	/**
	 * Resolve visitor confirmation email content.
	 *
	 * @param array<string, mixed>      $form          Form row.
	 * @param array<string, mixed>      $validated     Validated submission.
	 * @param int                       $submission_id Stored submission ID.
	 * @param array<string, mixed>      $source_meta   Source metadata.
	 * @param array<string, mixed>|null $action        Optional confirmation action row.
	 * @return array{subject: string, body: string}
	 */
	public static function resolve_visitor_confirmation( $form, $validated, $submission_id, $source_meta, $action = null ) {
		$legacy  = self::legacy_visitor_confirmation( $form );
		$action  = is_array( $action ) ? $action : self::get_action_row( $form, Sobiforms_Submission_Actions::ACTION_CONFIRMATION );
		$context = Sobiforms_Template_Resolver::build_resolver_context(
			'visitor',
			$form,
			$validated,
			$submission_id,
			$source_meta
		);

		$custom_subject = trim( (string) ( $action['email_subject'] ?? '' ) );
		$custom_body    = trim( (string) ( $action['email_body'] ?? '' ) );

		if ( '' === $custom_subject && '' === $custom_body ) {
			return $legacy;
		}

		$subject = '' !== $custom_subject
			? Sobiforms_Template_Resolver::resolve(
				$custom_subject,
				$context,
				Sobiforms_Template_Resolver::FORMAT_PLAIN_TEXT
			)
			: $legacy['subject'];

		$body = '' !== $custom_body
			? self::wrap_html_document(
				Sobiforms_Template_Resolver::resolve(
					$custom_body,
					$context,
					Sobiforms_Template_Resolver::FORMAT_HTML_BODY
				)
			)
			: $legacy['body'];

		return array(
			'subject' => $subject,
			'body'    => $body,
		);
	}

	/**
	 * Resolve templates for builder test sends (may use unsaved subject/body).
	 *
	 * @param string               $action_type Action slug.
	 * @param array<string, mixed> $form        Form row.
	 * @param array<string, mixed> $validated     Validated submission (often dummy).
	 * @param array<string, mixed> $source_meta   Source metadata.
	 * @param int                  $submission_id Submission ID for tokens.
	 * @param array<string, mixed> $overrides   Optional email_subject/email_body overrides.
	 * @return array{subject: string, body: string}|null
	 */
	public static function resolve_for_test( $action_type, $form, $validated, $source_meta, $submission_id, $overrides = array() ) {
		$action_type = sanitize_key( $action_type );
		$action      = self::get_action_row( $form, $action_type );
		$action      = is_array( $action ) ? $action : array( 'type' => $action_type, 'enabled' => true );

		if ( isset( $overrides['email_subject'] ) ) {
			$action['email_subject'] = Sobiforms_Submission_Actions::sanitize_email_subject( $overrides['email_subject'] );
		}

		if ( isset( $overrides['email_body'] ) ) {
			$action['email_body'] = Sobiforms_Submission_Actions::sanitize_email_body( $overrides['email_body'] );
		}

		$source_meta   = is_array( $source_meta ) ? $source_meta : array();
		$submission_id = absint( $submission_id );

		if ( Sobiforms_Submission_Actions::ACTION_ADMIN === $action_type ) {
			return self::resolve_admin_notification( $form, $validated, $submission_id, $source_meta, $action );
		}

		if ( Sobiforms_Submission_Actions::ACTION_CONFIRMATION === $action_type ) {
			return self::resolve_visitor_confirmation( $form, $validated, $submission_id, $source_meta, $action );
		}

		return null;
	}

	/**
	 * Legacy admin notification subject + HTML body (pre-1.8 default).
	 *
	 * @param array<string, mixed> $form          Form row.
	 * @param array<string, mixed> $validated     Validated submission.
	 * @param int                  $submission_id Submission ID.
	 * @param array<string, mixed> $source_meta   Source metadata.
	 * @return array{subject: string, body: string}
	 */
	public static function legacy_admin_notification( $form, $validated, $submission_id, $source_meta ) {

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject   = sprintf(
			/* translators: 1: site name, 2: form title */
			__( '[%1$s] New submission — %2$s', 'sobi-forms' ),
			$site_name,
			$form['title'] ?? ''
		);

		$context = Sobiforms_Template_Resolver::build_resolver_context(
			'admin',
			$form,
			$validated,
			absint( $submission_id ),
			$source_meta
		);

		$body  = '<html><body style="font-family:sans-serif;line-height:1.5">';
		$body .= '<h2>' . esc_html( (string) ( $form['title'] ?? '' ) ) . '</h2>';
		$body .= Sobiforms_Template_Resolver::resolve(
			'{{all_fields}}',
			$context,
			Sobiforms_Template_Resolver::FORMAT_HTML_BODY
		);
		$body .= '</body></html>';

		return array(
			'subject' => $subject,
			'body'    => $body,
		);
	}

	/**
	 * Legacy visitor confirmation defaults.
	 *
	 * @param array<string, mixed> $form Form row.
	 * @return array{subject: string, body: string}
	 */
	public static function legacy_visitor_confirmation( $form ) {
		return Sobiforms_Form_Repository::get_confirmation_email_template( $form );
	}

	/**
	 * Wrap custom HTML fragments in a minimal document shell when needed.
	 *
	 * @param string $html Resolved body HTML.
	 * @return string
	 */
	public static function wrap_html_document( $html ) {
		$html = (string) $html;
		if ( '' === $html ) {
			return $html;
		}

		if ( false !== stripos( $html, '<html' ) ) {
			return $html;
		}

		return '<html><body style="font-family:sans-serif;line-height:1.5">' . $html . '</body></html>';
	}

	/**
	 * @param array<string, mixed> $form Form row.
	 * @param string               $type Action slug.
	 * @return array<string, mixed>|null
	 */
	private static function get_action_row( $form, $type ) {
		foreach ( Sobiforms_Submission_Actions::resolve_actions_for_form( $form ) as $action ) {
			if ( ( $action['type'] ?? '' ) === $type ) {
				return $action;
			}
		}

		return null;
	}
}
