<?php
/**
 * Custom form adapter.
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
 * Routes a form this plugin knows nothing about into the pipeline.
 *
 * Every other adapter hooks a form plugin. This one hooks whatever the site already
 * has: a theme template with a hand written `<form>`, a block with its own handler, a
 * bespoke plugin somebody wrote years ago. The site's own code calls
 *
 *     do_action( 'lbsf_custom_form', 'quote-request', array(
 *         'first_name' => $first,
 *         'email'      => $email,
 *     ) );
 *
 * from inside its existing submit handler, and everything after that -- queueing,
 * mapping, retries, the Activity screen -- is identical to a Contact Form 7 lead.
 *
 * **It is a hook and not an endpoint, deliberately.** An endpoint the browser posts to
 * directly would make this plugin responsible for nonces, spam, validation and the
 * redirect back: the whole job of a form plugin, bolted onto something that exists to
 * deliver leads to Salesforce. Firing from a handler that has already done that work
 * adds no public attack surface at all.
 *
 * **This class must never make an HTTP call**, for the same reason
 * {@see Cf7Adapter} must not: it runs inside somebody's form POST, and a Salesforce
 * round trip there puts every Salesforce outage between the visitor and their
 * confirmation. The `adapter-no-http` posture check fails the build if one appears.
 */
final class CustomFormAdapter implements FormAdapterInterface {

	/**
	 * Stable source identifier, stored on feeds and submissions.
	 */
	public const SOURCE_ID = 'custom';

	/**
	 * The action a site's own code fires to submit a lead.
	 */
	public const HOOK = 'lbsf_custom_form';

	/**
	 * Most context entries accepted from the caller.
	 */
	private const MAX_CONTEXT = 20;

	/**
	 * Longest accepted context value.
	 */
	private const MAX_CONTEXT_LENGTH = 500;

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
	 * Declared forms and their fields.
	 *
	 * @var CustomFormRegistry
	 */
	private $registry;

	/**
	 * Constructor.
	 *
	 * @param Intake             $intake   Pipeline entry point.
	 * @param Logger             $logger   Logger, for failures that must not reach the form.
	 * @param CustomFormRegistry $registry Declared forms and observed field keys.
	 */
	public function __construct( Intake $intake, Logger $logger, CustomFormRegistry $registry ) {
		$this->intake   = $intake;
		$this->logger   = $logger;
		$this->registry = $registry;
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
	 * Human readable name of the source.
	 *
	 * Named for what an administrator has rather than for our mechanism: they have a
	 * form the theme or a developer built, not an "action hook integration".
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'Custom form (built into your site)', 'oddeven-lead-routing-for-salesforce' );
	}

	/**
	 * Listen for submissions.
	 *
	 * Unlike every other adapter there is no host plugin to check for. The hook is
	 * always listening; if nothing ever fires it, nothing ever happens.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'capture' ), 10, 3 );
	}

	/**
	 * Fields a mapping may use for one custom form.
	 *
	 * @param string $form_id Form id.
	 * @return array<string, string> Field key to label.
	 */
	public function get_available_fields( string $form_id ): array {
		return $this->registry->fields( $form_id );
	}

	/**
	 * What this form is called on screen.
	 *
	 * @param string $form_id Form id.
	 * @return string Empty when nothing has declared or submitted it.
	 */
	public function get_form_title( string $form_id ): string {
		$form = $this->registry->get( $form_id );

		if ( null !== $form ) {
			return $form['label'];
		}

		// Undeclared but submitting is a real state, and the id is the only name it
		// has. Returning it beats a blank cell that reads as a broken form.
		return array() === $this->registry->seen( $form_id ) ? '' : $form_id;
	}

	/**
	 * Capture a submission and hand it to the pipeline.
	 *
	 * **Nothing in here may stop the site's own form handler finishing its work.** It
	 * runs inside a `do_action()` in somebody else's code, usually before that code
	 * has sent its notification email or redirected the visitor. An uncaught Throwable
	 * here would take their form down -- so a site running this plugin would be worse
	 * off than a site running nothing, which is the one outcome that is never
	 * acceptable.
	 *
	 * Every failure is therefore swallowed and logged. Catching Throwable rather than
	 * Exception is deliberate: a TypeError from a caller passing something unexpected
	 * is precisely the case this exists for.
	 *
	 * @param mixed $form_id Form id the site's code chose.
	 * @param mixed $fields  Submitted values, keyed by field key.
	 * @param mixed $context Optional extra context, such as a campaign or a page url.
	 * @return void
	 */
	public function capture( $form_id, $fields, $context = array() ): void {
		try {
			$this->capture_or_throw( $form_id, $fields, $context );
		} catch ( \Throwable $error ) {
			$this->log_quietly( $error );
		}
	}

	/**
	 * Record a capture failure, and never fail while doing it.
	 *
	 * The inner catch is not padding. The likeliest reason a capture failed is a
	 * database refusing writes, and the log is a database write, so it fails the same
	 * way from inside the handler that exists to stop failures escaping.
	 *
	 * @param \Throwable $error Failure to record.
	 * @return void
	 */
	private function log_quietly( \Throwable $error ): void {
		try {
			$this->logger->error(
				'A custom form submission could not be captured. The form itself was not affected.',
				array(
					'error' => Redactor::redact_text( $error->getMessage() ),
					'where' => basename( $error->getFile() ) . ':' . $error->getLine(),
				)
			);
		} catch ( \Throwable $ignored ) {
			// Whatever broke the capture has broken the record of it too, and the
			// site's own form completing outranks knowing why we could not.
			unset( $ignored );
		}
	}

	/**
	 * Capture a submission, allowing failures to surface.
	 *
	 * Separated from {@see self::capture()} so the guarantee that nothing escapes into
	 * the caller lives in one obvious place rather than as defensive checks spread
	 * through the method.
	 *
	 * @param mixed $form_id Form id.
	 * @param mixed $fields  Submitted values.
	 * @param mixed $context Extra context.
	 * @return void
	 */
	private function capture_or_throw( $form_id, $fields, $context ): void {
		$form_id = is_scalar( $form_id ) ? (string) $form_id : '';

		if ( ! CustomFormRegistry::is_valid_key( $form_id ) ) {
			$this->logger->warning(
				'A custom form submission was ignored because its form id is not usable.',
				array( 'form_id' => Redactor::redact_text( $form_id ) )
			);

			return;
		}

		if ( ! is_array( $fields ) || array() === $fields ) {
			return;
		}

		$declared = $this->registry->fields( $form_id );
		$values   = array();
		$keys     = array();

		foreach ( $fields as $key => $value ) {
			$key = (string) $key;

			if ( ! CustomFormRegistry::is_valid_key( $key ) ) {
				continue;
			}

			$label = isset( $declared[ $key ] ) ? $declared[ $key ] : $key;

			if ( is_array( $value ) ) {
				$scalars = array();

				foreach ( $value as $item ) {
					if ( is_scalar( $item ) ) {
						$scalars[] = (string) $item;
					}
				}

				$values[] = new FieldValue( $key, $scalars, $label, 'array' );
				$keys[]   = $key;

				continue;
			}

			if ( is_scalar( $value ) ) {
				$values[] = new FieldValue( $key, (string) $value, $label );
				$keys[]   = $key;
			}
		}

		if ( array() === $values ) {
			return;
		}

		// Recorded before the capture, so a field that arrives on a submission the
		// pipeline then rejects is still offered on the mapping screen. Knowing which
		// keys a form sends is exactly as useful when the delivery failed.
		$this->registry->record_seen( $form_id, $keys );

		$this->intake->capture(
			new Submission(
				wp_generate_uuid4(),
				self::SOURCE_ID,
				$form_id,
				$values,
				$this->context( $context )
			)
		);
	}

	/**
	 * Request context worth carrying alongside the fields.
	 *
	 * The caller may add to it -- a campaign, a landing page, whatever their form
	 * already knows -- because context is mappable data and they know more about the
	 * submission than we do. It may not replace `source`, which is what the Activity
	 * screen reports a lead arrived through.
	 *
	 * @param mixed $supplied Caller supplied context.
	 * @return array<string, string>
	 */
	private function context( $supplied ): array {
		$referer = wp_get_referer();
		$context = array();

		if ( is_array( $supplied ) ) {
			foreach ( $supplied as $key => $value ) {
				$key = (string) $key;

				if ( ! is_scalar( $value ) || ! CustomFormRegistry::is_valid_key( $key ) ) {
					continue;
				}

				if ( count( $context ) >= self::MAX_CONTEXT ) {
					break;
				}

				$context[ $key ] = substr( (string) $value, 0, self::MAX_CONTEXT_LENGTH );
			}
		}

		if ( ! isset( $context['page_url'] ) ) {
			$context['page_url'] = is_string( $referer ) ? $referer : '';
		}

		if ( ! isset( $context['submitted_at'] ) ) {
			$context['submitted_at'] = gmdate( 'c' );
		}

		$context['source'] = self::SOURCE_ID;

		return $context;
	}
}
