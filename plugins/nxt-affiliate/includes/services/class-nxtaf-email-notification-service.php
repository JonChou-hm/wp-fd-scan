<?php
/**
 * Email notification delivery service.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Email_Notification_Service
 */
class NXTAF_Email_Notification_Service {


	/**
	 * Deliver a stored notification through wp_mail().
	 *
	 * @param  array $notification    Notification row.
	 * @param  array $global_settings Email global settings.
	 * @return array<string, mixed>
	 */
	public function deliver_notification( $notification, $global_settings ) {
		$notification    = is_array( $notification ) ? $notification : array();
		$global_settings = is_array( $global_settings ) ? $global_settings : array();
		$content_type    = isset( $notification['content_type'] ) ? sanitize_text_field( (string) $notification['content_type'] ) : 'text/html';
		$recipient       = isset( $notification['recipient_target'] ) ? sanitize_text_field( (string) $notification['recipient_target'] ) : '';
		$subject         = isset( $notification['subject_snapshot'] ) ? sanitize_text_field( (string) $notification['subject_snapshot'] ) : '';
		$message_html    = isset( $notification['message_html_snapshot'] ) ? (string) $notification['message_html_snapshot'] : '';
		$message_text    = isset( $notification['message_text_snapshot'] ) ? (string) $notification['message_text_snapshot'] : '';

		return $this->send_email(
			$recipient,
			$subject,
			'text/plain' === $content_type ? $message_text : $message_html,
			$global_settings,
			$content_type
		);
	}

	/**
	 * Send a test email directly.
	 *
	 * @param  string $recipient       Email address.
	 * @param  string $subject         Subject line.
	 * @param  string $message         Message body.
	 * @param  array  $global_settings Email global settings.
	 * @param  string $content_type    Content type.
	 * @return array<string, mixed>
	 */
	public function send_test_email( $recipient, $subject, $message, $global_settings, $content_type = 'text/html' ) {
		return $this->send_email( $recipient, $subject, $message, $global_settings, $content_type );
	}

	/**
	 * Send one email with normalized headers and error capture.
	 *
	 * @param  string $recipient       Recipient list.
	 * @param  string $subject         Subject line.
	 * @param  string $message         Message body.
	 * @param  array  $global_settings Email global settings.
	 * @param  string $content_type    Content type.
	 * @return array<string, mixed>
	 */
	protected function send_email( $recipient, $subject, $message, $global_settings, $content_type = 'text/html' ) {
		$recipient       = sanitize_text_field( (string) $recipient );
		$subject         = sanitize_text_field( (string) $subject );
		$message         = (string) $message;
		$global_settings = is_array( $global_settings ) ? $global_settings : array();
		$content_type    = 'text/plain' === $content_type ? 'text/plain' : 'text/html';
		$headers         = array();
		$error_message   = '';
		$to_addresses    = $this->sanitize_recipient_list( $recipient );

		if ( empty( $to_addresses ) ) {
			return NXTAF_Response::error( __( 'No valid email recipients were resolved for this notification.', 'nxt-affiliate' ) );
		}

		$from_name = sanitize_text_field( (string) ( isset( $global_settings['from_name'] ) ? $global_settings['from_name'] : '' ) );
		$from      = sanitize_email( (string) ( isset( $global_settings['from_address'] ) ? $global_settings['from_address'] : '' ) );
		$reply_to  = sanitize_email( (string) ( isset( $global_settings['reply_to_address'] ) ? $global_settings['reply_to_address'] : '' ) );

		if ( '' !== $from ) {
			$headers[] = sprintf( 'From: %s <%s>', '' !== $from_name ? $from_name : get_bloginfo( 'name' ), $from );
		}

		if ( '' !== $reply_to ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		$headers[] = 'Content-Type: ' . $content_type . '; charset=UTF-8';

		$failed_listener = function ( $wp_error ) use ( &$error_message ) {
			if ( $wp_error instanceof WP_Error ) {
				$error_message = $wp_error->get_error_message();
			}
		};

		add_action( 'wp_mail_failed', $failed_listener );
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_mail_wp_mail -- Transactional plugin notifications are sent one message at a time through core mail delivery.
		$result = wp_mail( $to_addresses, $subject, $message, $headers );
		remove_action( 'wp_mail_failed', $failed_listener );

		if ( ! $result ) {
			return NXTAF_Response::error(
				'' !== $error_message ? $error_message : __( 'wp_mail() could not send the email.', 'nxt-affiliate' )
			);
		}

		return NXTAF_Response::success( __( 'Email sent.', 'nxt-affiliate' ) );
	}

	/**
	 * Normalize a comma-separated list of recipient emails.
	 *
	 * @param  string $recipient_list Recipient list.
	 * @return string[]
	 */
	protected function sanitize_recipient_list( $recipient_list ) {
		$parts      = preg_split( '/[\r\n,;]+/', (string) $recipient_list );
		$recipients = array();

		foreach ( (array) $parts as $part ) {
			$email = sanitize_email( trim( (string) $part ) );

			if ( '' !== $email ) {
				$recipients[] = $email;
			}
		}

		return array_values( array_unique( $recipients ) );
	}
}
