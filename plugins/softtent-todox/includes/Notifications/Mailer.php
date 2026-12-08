<?php

namespace SoftTent\TodoX\Notifications;

defined( 'ABSPATH' ) || exit;

use SoftTent\TodoX\Helpers\Keys;

/**
 * Plugin mailer.
 *
 * Sends HTML emails through wp_mail(). When SMTP is enabled in the plugin
 * settings, PHPMailer is reconfigured via the `phpmailer_init` hook — the
 * hook is attached only for the duration of Mailer::send() so the SMTP
 * settings never affect emails sent by WordPress core or other plugins.
 *
 * @since 0.2.0
 */
class Mailer {

	/**
	 * Last wp_mail failure message, if any.
	 *
	 * @var string|null
	 */
	private ?string $last_error = null;

	/**
	 * Plugin settings snapshot for the current send.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings = [];

	/**
	 * Send an HTML email.
	 *
	 * @since 0.2.0
	 *
	 * @param string $to      Recipient email address.
	 * @param string $subject Email subject.
	 * @param string $body    Inner HTML body (wrapped in the plugin template).
	 */
	public function send( string $to, string $subject, string $body ): bool {
		if ( ! is_email( $to ) ) {
			$this->last_error = esc_html__( 'Invalid recipient email address.', 'softtent-todox' );
			return false;
		}

		$this->last_error = null;
		$this->settings   = (array) get_option( Keys::SETTINGS, [] );

		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];

		$from_email = sanitize_email( (string) ( $this->settings['smtp_from_email'] ?? '' ) );
		$from_name  = sanitize_text_field( (string) ( $this->settings['smtp_from_name'] ?? '' ) );

		if ( $from_email && is_email( $from_email ) ) {
			$headers[] = $from_name
				? sprintf( 'From: %s <%s>', $from_name, $from_email )
				: sprintf( 'From: %s', $from_email );
		}

		// Scope SMTP configuration and error capture to this send only.
		add_action( 'phpmailer_init', [ $this, 'configure_smtp' ] );
		add_action( 'wp_mail_failed', [ $this, 'capture_error' ] );

		$sent = wp_mail( $to, $subject, $this->wrap_template( $subject, $body ), $headers );

		remove_action( 'phpmailer_init', [ $this, 'configure_smtp' ] );
		remove_action( 'wp_mail_failed', [ $this, 'capture_error' ] );

		return (bool) $sent;
	}

	/**
	 * Last failure message from the most recent send() call.
	 *
	 * @since 0.2.0
	 */
	public function last_error(): ?string {
		return $this->last_error;
	}

	/**
	 * Apply SMTP settings to PHPMailer when enabled.
	 *
	 * Attached to `phpmailer_init` only while send() runs.
	 *
	 * @since 0.2.0
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
	 */
	public function configure_smtp( $phpmailer ): void {
		if ( empty( $this->settings['smtp_enabled'] ) ) {
			return;
		}

		$host = sanitize_text_field( (string) ( $this->settings['smtp_host'] ?? '' ) );

		if ( '' === $host ) {
			return;
		}

		$port       = (int) ( $this->settings['smtp_port'] ?? 587 );
		$encryption = (string) ( $this->settings['smtp_encryption'] ?? 'tls' );
		$username   = (string) ( $this->settings['smtp_username'] ?? '' );
		$password   = (string) ( $this->settings['smtp_password'] ?? '' );

		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer API.
		$phpmailer->isSMTP();
		$phpmailer->Host    = $host;
		$phpmailer->Port    = $port > 0 && $port <= 65535 ? $port : 587;
		$phpmailer->Timeout = 15;

		if ( in_array( $encryption, [ 'ssl', 'tls' ], true ) ) {
			$phpmailer->SMTPSecure = $encryption;
		} else {
			$phpmailer->SMTPSecure = '';
			$phpmailer->SMTPAutoTLS = false;
		}

		if ( '' !== $username ) {
			$phpmailer->SMTPAuth = true;
			$phpmailer->Username = $username;
			$phpmailer->Password = $password;
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}

	/**
	 * Capture the wp_mail failure reason.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_Error $error Mail error.
	 */
	public function capture_error( \WP_Error $error ): void {
		$this->last_error = $error->get_error_message();
	}

	/**
	 * Wrap the inner body in a simple branded HTML template.
	 *
	 * @since 0.2.0
	 *
	 * @param string $subject Email subject (used as heading).
	 * @param string $body    Inner HTML.
	 */
	private function wrap_template( string $subject, string $body ): string {
		// Table-based layout for broad email client support: spacing via td
		// padding (not margins), colors via bgcolor attributes (not the
		// `background` shorthand), bold via <strong>, no overflow/height CSS.
		$font = 'font-family:Helvetica,Arial,sans-serif;';

		$html  = '<!DOCTYPE html><html><body style="margin:0;padding:0;" bgcolor="#f4f5f7">';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f5f7"><tr><td align="center" style="padding:24px 12px;">';
		$html .= '<table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="border-radius:8px;">';
		$html .= '<tr><td bgcolor="#4f46e5" style="padding:16px 24px;border-radius:8px 8px 0 0;' . $font . 'font-size:16px;color:#ffffff;"><strong>TodoX</strong></td></tr>';
		$html .= '<tr><td style="padding:24px;">';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">';
		$html .= '<tr><td style="padding:0 0 12px;' . $font . 'font-size:16px;color:#111827;"><strong>' . esc_html( $subject ) . '</strong></td></tr>';
		$html .= '<tr><td style="' . $font . 'font-size:14px;line-height:22px;color:#111827;">' . $body . '</td></tr>';
		$html .= '</table>';
		$html .= '</td></tr></table></td></tr></table></body></html>';

		return $html;
	}
}
