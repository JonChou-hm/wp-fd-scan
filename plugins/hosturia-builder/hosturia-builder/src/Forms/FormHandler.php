<?php
/**
 * Form submissions.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Forms;

use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Http\PublicNodeAccess;
use Hosturia\Builder\Http\ClientAddress;

defined( 'ABSPATH' ) || exit;

/**
 * Handles a Form widget submission, from the REST route (with JavaScript)
 * or from admin-post.php (without JavaScript).
 *
 * The form's settings (fields, recipients, subject) are always read from
 * the saved, published document, never from the request. There is no
 * nonce: pages are cached for visitors and would carry stale nonces.
 * Spam is kept out by a honeypot field, a minimum fill time and a rate
 * limit per visitor; bots get a normal "sent" answer so they learn nothing.
 */
final class FormHandler {

	public const ACTION      = 'hosturia_builder_form';
	public const HONEYPOT    = 'hb_form_website';
	public const RATE_LIMIT  = 5;
	private const MIN_MILLIS = 3000;

	/**
	 * Constructor.
	 *
	 * @param DocumentRepository $documents Documents.
	 * @param LoggerInterface    $logger    Logger.
	 */
	public function __construct(
		private readonly DocumentRepository $documents,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Register the no-JavaScript entry point.
	 */
	public function register(): void {
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'without_script' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'without_script' ) );
	}

	/**
	 * Handle one submission.
	 *
	 * @param int                  $document Document id the form is in.
	 * @param string               $node     Form node id.
	 * @param array<string, mixed> $input    Submitted values (unslashed).
	 * @param int|null             $elapsed  Milliseconds between page load and sending (null without JavaScript).
	 * @return array{status: int, message: string, errors: array<string, string>}
	 */
	public function handle( int $document, string $node, array $input, ?int $elapsed ): array {
		if ( ! ClientAddress::within_limit( 'form', self::RATE_LIMIT ) ) {
			return $this->result( 429, __( 'Too many messages were sent. Please try again in a minute.', 'hosturia-builder' ) );
		}

		$settings = $this->form( $document, $node );
		if ( null === $settings ) {
			return $this->result( 404, __( 'This form is not available.', 'hosturia-builder' ) );
		}

		$success = '' !== trim( (string) ( $settings['success_message'] ?? '' ) ) ? (string) $settings['success_message'] : __( 'Thank you! Your message was sent.', 'hosturia-builder' );
		$failure = '' !== trim( (string) ( $settings['error_message'] ?? '' ) ) ? (string) $settings['error_message'] : __( 'Please check the highlighted fields.', 'hosturia-builder' );

		// Bots: same answer as a real success, nothing sent or saved.
		if ( '' !== (string) ( $input[ self::HONEYPOT ] ?? '' ) || ( null !== $elapsed && $elapsed < self::MIN_MILLIS ) ) {
			return $this->result( 200, $success );
		}

		$fields  = FormFields::normalize( (array) ( $settings['fields'] ?? array() ), $node );
		$checked = FormFields::check( $fields, $input );

		/**
		 * Add or remove field errors of a submission.
		 *
		 * @param array<string, string> $errors   Field name => message.
		 * @param array<int, array>     $values   Checked values.
		 * @param array<string, mixed>  $settings Form settings.
		 */
		$errors = (array) apply_filters( 'hosturia_builder/form/validate', $checked['errors'], $checked['values'], $settings );
		if ( array() !== $errors ) {
			return $this->result( 422, $failure, $errors );
		}

		$name = '' !== trim( (string) ( $settings['form_name'] ?? '' ) ) ? (string) $settings['form_name'] : __( 'Contact form', 'hosturia-builder' );
		$sent = $this->mail( $settings, $name, $checked['values'] );
		$id   = ! array_key_exists( 'save_submissions', $settings ) || ! empty( $settings['save_submissions'] ) ? SubmissionPostType::create( $document, $name, $checked['values'] ) : 0;

		if ( ! $sent && 0 === $id ) {
			$this->logger->error( 'Form: the message could not be sent or saved.', array( 'document' => $document ) );
			return $this->result( 500, __( 'Your message could not be sent. Please try again later.', 'hosturia-builder' ) );
		}
		if ( ! $sent ) {
			$this->logger->warning( 'Form: email failed, the submission was saved.', array( 'submission' => $id ) );
		}

		/**
		 * After a valid submission was sent and/or saved.
		 *
		 * @param array<int, array>    $values     Checked values.
		 * @param array<string, mixed> $settings   Form settings.
		 * @param int                  $document   Document id.
		 * @param int                  $submission Saved submission id (0 when not saved).
		 */
		do_action( 'hosturia_builder/form/submitted', $checked['values'], $settings, $document, $id );

		return $this->result( 200, $success );
	}

	/**
	 * Without JavaScript: handle the post, then go back to the page with the result.
	 */
	public function without_script(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Public form on cached pages (a nonce would be stale); protected by the honeypot and the rate limit.
		$document = isset( $_POST['hb_form_document'] ) ? absint( $_POST['hb_form_document'] ) : 0;
		$node     = isset( $_POST['hb_form_node'] ) ? sanitize_key( wp_unslash( $_POST['hb_form_node'] ) ) : '';
		$input    = $this->read_fields(
			$document,
			$node,
			static fn( string $key ): string => isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST[ $key ] ) ) : ''
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$result = $this->handle( $document, $node, $input, null );
		$back   = wp_validate_redirect( (string) wp_get_referer(), home_url( '/' ) );

		wp_safe_redirect(
			add_query_arg(
				array(
					'hb-form'        => $node,
					'hb-form-status' => 200 === $result['status'] ? 'sent' : 'error',
				),
				$back
			) . '#' . rawurlencode( 'hbf-' . $node )
		);
		exit;
	}

	/**
	 * Read only the values this form expects (its fields and the honeypot),
	 * each through the reader, which sanitizes it. Nothing else of the request is used.
	 *
	 * @param int                      $document Document id.
	 * @param string                   $node     Form node id.
	 * @param callable(string): string $reader   Returns the sanitized value of one request key.
	 * @return array<string, string> Field name => value.
	 */
	public function read_fields( int $document, string $node, callable $reader ): array {
		$settings = $this->form( $document, $node );
		if ( null === $settings ) {
			return array();
		}
		$names   = array_column( FormFields::normalize( (array) ( $settings['fields'] ?? array() ), $node ), 'name' );
		$names[] = self::HONEYPOT;
		$input   = array();
		foreach ( $names as $name ) {
			$input[ $name ] = $reader( (string) $name );
		}

		return $input;
	}

	/**
	 * Settings of a Form widget in a published document, or null.
	 *
	 * @param int    $document Document id.
	 * @param string $node     Node id.
	 * @return array<string, mixed>|null
	 */
	private function form( int $document, string $node ): ?array {
		if ( $document < 1 || 1 !== preg_match( '/^[a-z0-9]{1,32}$/', $node ) || 'publish' !== get_post_status( $document ) || post_password_required( $document ) ) {
			return null;
		}

		$record = $this->documents->find( $document );
		$path   = null === $record ? null : PublicNodeAccess::path( $record->document->nodes(), $node );
		$found  = null === $path ? null : end( $path );
		if ( ! is_array( $found ) || 'form' !== ( $found['type'] ?? '' ) ) {
			return null;
		}

		// Display conditions (on the form and the sections around it) and a
		// template's visitor conditions apply here too, as on the page.
		return $this->access()->allows( $document, $path ) ? (array) ( $found['settings'] ?? array() ) : null;
	}

	/**
	 * Access rules shared with the other public routes.
	 */
	private function access(): PublicNodeAccess {
		return PublicNodeAccess::create();
	}

	/**
	 * Send the submission by email.
	 *
	 * @param array<string, mixed> $settings Form settings.
	 * @param string               $name     Form name.
	 * @param array<int, array>    $values   Checked values.
	 */
	private function mail( array $settings, string $name, array $values ): bool {
		$to = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $settings['email_to'] ?? '' ) ) ), 'is_email' ) );
		$to = array() === $to ? array( (string) get_option( 'admin_email' ) ) : array_slice( $to, 0, 5 );

		$site    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = '' !== trim( (string) ( $settings['email_subject'] ?? '' ) ) ? (string) $settings['email_subject'] : $name;
		$subject = sanitize_text_field( str_replace( '{site}', $site, $subject ) );

		$body = '';
		foreach ( $values as $value ) {
			$body .= $value['label'] . ":\n" . ( '' === $value['value'] ? '—' : $value['value'] ) . "\n\n";
		}
		$page = (string) wp_get_referer();
		/* translators: %s: page address. */
		$body .= sprintf( __( 'Sent from %s', 'hosturia-builder' ), '' === $page ? home_url( '/' ) : $page ) . "\n";

		// Values went through sanitize_text_field (no line breaks), so no header injection is possible.
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		$reply   = FormFields::email( $values );
		if ( '' !== $reply ) {
			$headers[] = 'Reply-To: ' . $reply;
		}

		return wp_mail( $to, $subject, $body, $headers );
	}

	/**
	 * A result.
	 *
	 * @param int                   $status  HTTP status.
	 * @param string                $message Message for the visitor.
	 * @param array<string, string> $errors  Field errors.
	 * @return array{status: int, message: string, errors: array<string, string>}
	 */
	private function result( int $status, string $message, array $errors = array() ): array {
		return array(
			'status'  => $status,
			'message' => $message,
			'errors'  => $errors,
		);
	}
}
