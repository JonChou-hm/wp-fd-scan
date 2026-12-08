<?php
/**
 * Contact Form 7 adapter.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Adapters;

use OddevenLeadRouting\Contracts\FormAdapterInterface;
use OddevenLeadRouting\DTO\FieldValue;
use OddevenLeadRouting\DTO\Submission;
use OddevenLeadRouting\Pipeline\Intake;
use OddevenLeadRouting\Support\Logger;
use OddevenLeadRouting\Support\Redactor;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a Contact Form 7 submission into a {@see Submission} and hands it to the
 * pipeline.
 *
 * **This class must never make an HTTP call.** It runs inside the visitor's form
 * POST, so an outbound request here would put a Salesforce round trip -- and every
 * Salesforce outage -- between the visitor and their confirmation message. That is
 * the incumbent's central failure and the reason this plugin exists. The
 * `adapter-no-http` posture check fails the build if a `wp_remote_*` call ever
 * appears in this directory.
 *
 * It knows nothing about Salesforce: no field names, no sObjects, no API versions.
 * Everything it produces is in the vocabulary of the form that was submitted.
 *
 * Contact Form 7's classes are referenced through variable class names so that static
 * analysis does not require CF7 to be installed. The alternative would be a stub
 * package for a plugin that may not be present.
 */
final class Cf7Adapter implements FormAdapterInterface {

	/**
	 * Stable source identifier, stored on feeds and submissions.
	 */
	public const SOURCE_ID = 'cf7';

	/**
	 * Pipeline entry point.
	 *
	 * @var Intake
	 */
	private $intake;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Intake $intake Pipeline entry point.
	 * @param Logger $logger Logger, for failures that must not reach the form.
	 */
	public function __construct( Intake $intake, Logger $logger ) {
		$this->intake = $intake;
		$this->logger = $logger;
	}

	/**
	 * Stable machine identifier for this source.
	 *
	 * @return string
	 */
	public function get_source_id(): string {
		return self::SOURCE_ID;
	}

	/**
	 * Human readable name of the host plugin.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'Contact Form 7', 'oddeven-lead-routing-for-salesforce' );
	}

	/**
	 * Hook into Contact Form 7.
	 *
	 * `wpcf7_before_send_mail` is used rather than `wpcf7_mail_sent` because a form
	 * with mail disabled still submits, and a lead that never emailed anyone is still
	 * a lead.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! defined( 'WPCF7_VERSION' ) ) {
			return;
		}

		add_action( 'wpcf7_before_send_mail', array( $this, 'capture' ), 10, 1 );
	}

	/**
	 * List the fields available on a Contact Form 7 form.
	 *
	 * @param string $form_id Contact Form 7 post id.
	 * @return array<string, string> Field key to label.
	 */
	public function get_available_fields( string $form_id ): array {
		$contact_form = $this->load_form( $form_id );

		if ( null === $contact_form || ! method_exists( $contact_form, 'scan_form_tags' ) ) {
			return array();
		}

		$fields = array();

		foreach ( (array) $contact_form->scan_form_tags() as $tag ) {
			$name = is_object( $tag ) && isset( $tag->name ) ? (string) $tag->name : '';

			if ( '' === $name ) {
				continue;
			}

			$type = is_object( $tag ) && isset( $tag->basetype ) ? (string) $tag->basetype : 'text';

			if ( in_array( $type, array( 'submit', 'recaptcha', 'hidden-captcha' ), true ) ) {
				continue;
			}

			$fields[ $name ] = $name;
		}

		return $fields;
	}

	/**
	 * The title Contact Form 7 shows for a form.
	 *
	 * @param string $form_id Contact Form 7 post id.
	 * @return string Empty when the form has been deleted.
	 */
	public function get_form_title( string $form_id ): string {
		$form = $this->load_form( $form_id );

		if ( null === $form || ! method_exists( $form, 'title' ) ) {
			return '';
		}

		return (string) $form->title();
	}

	/**
	 * Capture a submission and hand it to the pipeline.
	 *
	 * Persists and returns. Nothing here waits on a network.
	 *
	 * **Nothing that happens in here may stop Contact Form 7 finishing its own work.**
	 * This runs on `wpcf7_before_send_mail`, inside CF7's submission handling, so an
	 * uncaught Throwable would take down the request that CF7 has not finished: no
	 * notification email, no confirmation to the visitor, and a lead lost by the
	 * plugin that exists to stop leads being lost. A site running Oddeven Lead Routing must
	 * never be worse off than a site running nothing, and that has to hold when our
	 * own code is broken, not only when it works.
	 *
	 * So every failure is swallowed and logged. Catching Throwable rather than
	 * Exception is deliberate: a TypeError or a missing class in our own code is
	 * exactly the case this exists for.
	 *
	 * @param object $contact_form Contact Form 7 form object.
	 * @return void
	 */
	public function capture( $contact_form ): void {
		try {
			$this->capture_or_throw( $contact_form );
		} catch ( \Throwable $error ) {
			$this->log_quietly( $error );
		}
	}

	/**
	 * Record a capture failure, and never fail while doing it.
	 *
	 * The second try/catch is not defensive padding. The most likely reason capture
	 * failed is a database that is refusing writes -- and the log is a database write,
	 * so it will fail the same way, from inside the handler that exists to stop
	 * failures escaping. Without this, a broken database would still take Contact
	 * Form 7 down with it, which is the exact outcome the outer catch was added to
	 * prevent.
	 *
	 * Found by HostFormNonInterferenceTest, which is the argument for testing a
	 * guarantee rather than trusting that it was implemented.
	 *
	 * @param \Throwable $error Failure to record.
	 * @return void
	 */
	private function log_quietly( \Throwable $error ): void {
		try {
			$this->logger->error(
				'A submission could not be captured. The form itself was not affected.',
				array(
					'error' => Redactor::redact_text( $error->getMessage() ),
					'where' => basename( $error->getFile() ) . ':' . $error->getLine(),
				)
			);
		} catch ( \Throwable $ignored ) {
			// Nothing left to try. Whatever broke the capture has broken the record of
			// it too, and the host form completing outranks knowing why we could not.
			unset( $ignored );
		}
	}

	/**
	 * Capture a submission, allowing failures to surface.
	 *
	 * Separated from {@see self::capture()} so the guarantee that nothing escapes into
	 * Contact Form 7 lives in one obvious place rather than being spread through this
	 * method as defensive checks.
	 *
	 * @param object $contact_form Contact Form 7 form object.
	 * @return void
	 */
	private function capture_or_throw( $contact_form ): void {
		$posted = $this->posted_data();

		if ( array() === $posted ) {
			return;
		}

		$form_id = is_object( $contact_form ) && method_exists( $contact_form, 'id' ) ? (string) $contact_form->id() : '';

		if ( '' === $form_id ) {
			return;
		}

		$fields = array();

		foreach ( $posted as $key => $value ) {
			$key = (string) $key;

			// Contact Form 7 puts its own bookkeeping in the posted data.
			if ( '' === $key || 0 === strpos( $key, '_wpcf7' ) || 0 === strpos( $key, '_wpnonce' ) ) {
				continue;
			}

			if ( is_array( $value ) ) {
				$fields[] = new FieldValue( $key, array_map( 'strval', $value ), $key, 'array' );
				continue;
			}

			if ( is_scalar( $value ) ) {
				$fields[] = new FieldValue( $key, (string) $value, $key );
			}
		}

		if ( array() === $fields ) {
			return;
		}

		$this->intake->capture(
			new Submission(
				wp_generate_uuid4(),
				self::SOURCE_ID,
				$form_id,
				$fields,
				$this->context()
			)
		);
	}

	/**
	 * Posted data from the current Contact Form 7 submission.
	 *
	 * @return array<string, mixed>
	 */
	private function posted_data(): array {
		$class = 'WPCF7_Submission';

		if ( ! class_exists( $class ) ) {
			return array();
		}

		$submission = call_user_func( array( $class, 'get_instance' ) );

		if ( ! is_object( $submission ) || ! method_exists( $submission, 'get_posted_data' ) ) {
			return array();
		}

		$posted = $submission->get_posted_data();

		return is_array( $posted ) ? $posted : array();
	}

	/**
	 * Load a Contact Form 7 form by id.
	 *
	 * @param string $form_id Contact Form 7 post id.
	 * @return object|null
	 */
	private function load_form( string $form_id ): ?object {
		$class = 'WPCF7_ContactForm';

		if ( ! class_exists( $class ) ) {
			return null;
		}

		$form = call_user_func( array( $class, 'get_instance' ), (int) $form_id );

		return is_object( $form ) ? $form : null;
	}

	/**
	 * Request context worth carrying alongside the fields.
	 *
	 * Only what a feed can choose to map. Nothing here is sent unless a mapping asks
	 * for it.
	 *
	 * @return array<string, string>
	 */
	private function context(): array {
		$referer = wp_get_referer();

		return array(
			'page_url'     => is_string( $referer ) ? $referer : '',
			'source'       => self::SOURCE_ID,
			'submitted_at' => gmdate( 'c' ),
		);
	}
}
