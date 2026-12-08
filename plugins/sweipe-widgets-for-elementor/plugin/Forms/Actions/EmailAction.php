<?php
/**
 * Email Action
 *
 * Sends email notification on form submission.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Actions;

use MobiusStudio\SweipeWidgets\Forms\Classes\FormRecord;
use MobiusStudio\SweipeWidgets\Forms\Classes\AjaxHandler;

/**
 * Class EmailAction
 *
 * Handles email sending action.
 */
class EmailAction extends AbstractAction {

	/**
	 * Get action identifier.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'email';
	}

	/**
	 * Get action display label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'Email', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Run the email action.
	 *
	 * @param FormRecord  $record  Form submission record.
	 * @param AjaxHandler $handler AJAX handler instance.
	 * @return void
	 */
	public function run( FormRecord $record, AjaxHandler $handler ): void {
		$settings = $record->get_form_settings();

		// Get email settings with defaults.
		$to           = $settings['email_to'] ?? get_option( 'admin_email' );
		$subject      = $settings['email_subject'] ?? __( 'New Form Submission', 'sweipe-widgets-for-elementor' );
		$message      = $settings['email_message'] ?? '[all-fields]';
		$from         = $settings['email_from'] ?? '';
		$from_name    = $settings['email_from_name'] ?? '';
		$reply_to     = $settings['email_reply_to'] ?? '';
		$cc           = $settings['email_cc'] ?? '';
		$bcc          = $settings['email_bcc'] ?? '';
		$content_type = $settings['email_content_type'] ?? 'html';

		// Who may be sent this mail: see recipients(). From and From Name are used exactly as
		// the author typed them — no shortcode is expanded in either.
		$may_route  = $this->author_may_route_mail( $record );
		$to_emails  = $this->recipients( (string) $to, $record, $may_route, $handler );
		$cc_emails  = $this->recipients( (string) $cc, $record, $may_route, $handler );
		$bcc_emails = $this->recipients( (string) $bcc, $record, $may_route, $handler );

		// Replace shortcodes.
		$subject  = $this->replace_shortcodes( $subject, $record );
		$message  = $this->replace_shortcodes( $message, $record );
		$reply_to = $this->replace_shortcodes( $reply_to, $record );

		// Build headers.
		$headers = array();

		if ( 'html' === $content_type ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
			$message   = $this->format_html_message( $message );
		} else {
			$headers[] = 'Content-Type: text/plain; charset=UTF-8';
			// Convert HTML to plain text.
			$message = wp_strip_all_tags( $message );
		}

		if ( ! empty( $from ) ) {
			if ( ! empty( $from_name ) ) {
				$headers[] = 'From: ' . $from_name . ' <' . $from . '>';
			} else {
				$headers[] = 'From: ' . $from;
			}
		}

		if ( ! empty( $reply_to ) && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		foreach ( $cc_emails as $cc_email ) {
			$headers[] = 'Cc: ' . $cc_email;
		}

		foreach ( $bcc_emails as $bcc_email ) {
			$headers[] = 'Bcc: ' . $bcc_email;
		}

		// Get attachments from uploaded files.
		$attachments = array();
		$files       = $record->get_files();
		foreach ( $files as $file ) {
			// One file per field, or a list of them when the field takes several.
			foreach ( isset( $file['file'] ) ? array( $file ) : (array) $file as $one ) {
				if ( is_array( $one ) && isset( $one['file'] ) ) {
					$attachments[] = $one['file'];
				}
			}
		}

		// Send to multiple recipients.
		foreach ( $to_emails as $to_email ) {
			$sent = wp_mail( $to_email, $subject, $message, $headers, $attachments );

			if ( ! $sent ) {
				$handler->add_admin_error(
					sprintf(
						/* translators: %s: email address */
						__( 'Failed to send email to %s', 'sweipe-widgets-for-elementor' ),
						$to_email
					)
				);
			}
		}
	}

	/**
	 * The valid addresses a To / Cc / Bcc setting resolves to.
	 *
	 * `[field id="…"]` in a recipient setting hands the choice of recipient to whoever fills
	 * the form in: an open relay that sends the site's mail, with the visitor's text in it, to
	 * any address — or to a list of them, as one field value can hold several. That is the
	 * form author's call only when the author could already publish unfiltered HTML (see
	 * author_may_route_mail()). For anyone else a recipient the author did not type in
	 * literally must be the site's admin email or an address on the site's own domain, so a
	 * "send to the branch the visitor picks" form keeps working and nothing else does.
	 * Reply-To is not a recipient and is not restricted.
	 *
	 * @param string      $setting   The setting as saved in the widget.
	 * @param FormRecord  $record    Form record.
	 * @param bool        $may_route Whether the author may route mail to submitted addresses.
	 * @param AjaxHandler $handler   AJAX handler, for the admin-only log.
	 * @return string[]
	 */
	private function recipients( string $setting, FormRecord $record, bool $may_route, AjaxHandler $handler ): array {
		if ( '' === trim( $setting ) ) {
			return array();
		}

		$typed    = array_map( 'strtolower', self::split_addresses( $setting ) );
		$resolved = self::split_addresses( $this->replace_shortcodes( $setting, $record ) );
		$allowed  = array();

		foreach ( $resolved as $address ) {
			if ( ! is_email( $address ) ) {
				continue;
			}

			if ( $may_route || in_array( strtolower( $address ), $typed, true ) || self::is_site_address( $address ) ) {
				$allowed[ strtolower( $address ) ] = $address;
				continue;
			}

			$handler->add_admin_error(
				sprintf(
					/* translators: %s: email address */
					__( 'Skipped recipient %s: an address taken from the submitted fields must be on this site\'s domain.', 'sweipe-widgets-for-elementor' ),
					$address
				)
			);
		}

		return array_values( $allowed );
	}

	/**
	 * Comma-separated addresses, trimmed, empties dropped.
	 *
	 * @param string $addresses Address list.
	 * @return string[]
	 */
	private static function split_addresses( string $addresses ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', $addresses ) ), 'strlen' ) );
	}

	/**
	 * Whether an address is the site's admin email or on the site's own domain (or a
	 * subdomain of it).
	 *
	 * @param string $address Email address.
	 * @return bool
	 */
	private static function is_site_address( string $address ): bool {
		if ( 0 === strcasecmp( $address, (string) get_option( 'admin_email' ) ) ) {
			return true;
		}

		$host   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host   = (string) preg_replace( '/^www\./', '', $host );
		$at     = strrpos( $address, '@' );
		$domain = false === $at ? '' : strtolower( substr( $address, $at + 1 ) );

		if ( '' === $host || '' === $domain ) {
			return false;
		}

		return $domain === $host || str_ends_with( $domain, '.' . $host );
	}

	/**
	 * Whether the people who wrote this form may send its mail to addresses the visitor
	 * supplies: the post's author and, when core recorded one, its last editor must both hold
	 * `unfiltered_html` (administrators and editors on a single site; super admins only on a
	 * multisite network). Elementor records no editor of its own, so the post author is what
	 * decides for a page only ever edited in Elementor.
	 *
	 * @param FormRecord $record Form record.
	 * @return bool
	 */
	private function author_may_route_mail( FormRecord $record ): bool {
		$post = get_post( $record->get_post_id() );

		if ( ! $post ) {
			return false;
		}

		$people = array_filter(
			array(
				(int) $post->post_author,
				(int) get_post_meta( $post->ID, '_edit_last', true ),
			)
		);

		if ( ! $people ) {
			return false;
		}

		foreach ( $people as $user_id ) {
			if ( ! user_can( $user_id, 'unfiltered_html' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Format message as HTML.
	 *
	 * @param string $message Plain message.
	 * @return string HTML formatted message.
	 */
	private function format_html_message( string $message ): string {
		// Convert newlines to <br> if not already HTML.
		if ( strpos( $message, '<' ) === false ) {
			$message = nl2br( esc_html( $message ) );
		}

		// Wrap in basic HTML template.
		$html = '<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<style>
body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif; line-height: 1.6; color: #333; }
.container { max-width: 600px; margin: 0 auto; padding: 20px; }
strong { color: #111; }
</style>
</head>
<body>
<div class="container">
' . $message . '
</div>
</body>
</html>';

		return $html;
	}
}
