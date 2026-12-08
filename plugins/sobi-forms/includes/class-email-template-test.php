<?php
/**
 * Builder AJAX: send test notification / confirmation emails.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends resolved email templates to the logged-in admin only.
 */
class Sobiforms_Email_Template_Test {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_sobiforms_email_template_test', array( __CLASS__, 'ajax_test' ) );
	}

	/**
	 * Send a test email with dummy submission values.
	 */
	public static function ajax_test() {
		check_ajax_referer( 'sobiforms_email_template_test', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Permission denied.', 'sobi-forms' ) ),
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$action_type = isset( $_POST['action_type'] ) ? sanitize_key( wp_unslash( $_POST['action_type'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; resolved via Sobiforms_Email_Templates::resolve_for_test().
		$email_subject = isset( $_POST['email_subject'] ) ? wp_unslash( $_POST['email_subject'] ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; HTML resolved via template resolver.
		$email_body = isset( $_POST['email_body'] ) ? wp_unslash( $_POST['email_body'] ) : '';

		$allowed_types = array(
			Sobiforms_Submission_Actions::ACTION_ADMIN,
			Sobiforms_Submission_Actions::ACTION_CONFIRMATION,
		);

		if ( ! in_array( $action_type, $allowed_types, true ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid email action.', 'sobi-forms' ) ),
				400
			);
		}

		$form = $form_id ? Sobiforms_Form_Repository::get_by_id( $form_id ) : null;
		if ( ! is_array( $form ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Form not found.', 'sobi-forms' ) ),
				404
			);
		}

		$user = wp_get_current_user();
		$to   = sanitize_email( (string) ( $user->user_email ?? '' ) );
		if ( ! is_email( $to ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Your account has no valid email address.', 'sobi-forms' ) ),
				400
			);
		}

		$fields  = is_array( $form['fields'] ?? null ) ? $form['fields'] : array();
		$runtime = Sobiforms_Automations::build_test_context( $fields );
		$validated = is_array( $runtime['validated'] ?? null ) ? $runtime['validated'] : array( 'values' => array() );
		$source_meta = is_array( $runtime['source_meta'] ?? null ) ? $runtime['source_meta'] : array();
		$submission_id = absint( $runtime['submission_id'] ?? 0 );

		$resolved = Sobiforms_Email_Templates::resolve_for_test(
			$action_type,
			$form,
			$validated,
			$source_meta,
			$submission_id,
			array(
				'email_subject' => $email_subject,
				'email_body'    => $email_body,
			)
		);

		if ( ! is_array( $resolved ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Could not resolve the email template.', 'sobi-forms' ) ),
				400
			);
		}

		$subject = '[TEST] ' . $resolved['subject'];
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		$sent = Sobiforms_Mail::send( $to, $subject, $resolved['body'], $headers );

		if ( ! $sent ) {
			wp_send_json_error(
				array( 'message' => __( 'Test email could not be sent. Check your mail settings.', 'sobi-forms' ) ),
				500
			);
		}

		wp_send_json_success(
			array(
				'sent_to' => $to,
				/* translators: %s: recipient email address */
				'message' => sprintf( __( 'Test email sent to your address (%s)', 'sobi-forms' ), $to ),
			)
		);
	}
}
