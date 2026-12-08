<?php
/**
 * Formidable Forms adapter.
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
 * Turns a Formidable Forms entry into a {@see Submission} and hands it to the
 * pipeline.
 *
 * **This class must never make an HTTP call.** It runs inside the visitor's form
 * POST, so an outbound request here would put a Salesforce round trip -- and every
 * Salesforce outage -- between the visitor and their confirmation message. The
 * `adapter-no-http` posture check fails the build if a `wp_remote_*` call ever
 * appears in this directory.
 *
 * It knows nothing about Salesforce: no field names, no sObjects, no API versions.
 * Everything it produces is in the vocabulary of the form that was submitted.
 *
 * **Fields are keyed by Formidable's numeric field id**, which is what the form posts
 * (`item_meta[6]`) and what the stored entry is keyed by. The field's label is carried
 * alongside for display, never as the key: labels are not unique -- the form this was
 * built against has "Name" and "Last" side by side, and a duplicated field keeps its
 * label -- and a renamed label would silently detach a mapping. Field keys such as
 * `qh4icy2` are unique but regenerate on import, so they are no better than the id
 * and are less visible in Formidable's own editor.
 *
 * **Combo fields are split.** Formidable's Name and Address fields post and store one
 * array -- `item_meta[82][first]`, `item_meta[82][last]` -- and Salesforce wants
 * `FirstName` and `LastName` apart. Each part is offered as its own field, keyed
 * `82.first`, and the parent `82` carries the parts joined the way Formidable itself
 * displays them. Any other field whose stored value turns out to be an associative
 * array is split the same way at capture time, so a Pro field this code has never
 * heard of still yields mappable parts.
 *
 * Formidable's classes are referenced through variable class names so that static
 * analysis does not require Formidable to be installed. Verified against Formidable
 * Forms 6.35: `frm_after_create_entry` fires from `FrmEntry::create()` with
 * `( $entry_id, $form_id, array( 'is_child' => bool ) )`, and the entry's saved
 * values come back from `FrmEntry::getOne( $id, true )` as `$entry->metas`, keyed by
 * field id and already unslashed.
 */
final class FormidableAdapter implements FormAdapterInterface {

	/**
	 * Stable source identifier, stored on feeds and submissions.
	 */
	public const SOURCE_ID = 'formidable';

	/**
	 * Field types that never carry a visitor's data.
	 *
	 * The first seven are Formidable's own `no_save_fields()` -- layout, captcha and
	 * the submit button -- which never reach the entry. The rest are stored but are
	 * not mappable: `file` is an attachment id, and attachments are out of scope;
	 * `password` and `credit_card` must never leave the site.
	 */
	private const SKIPPED_TYPES = array(
		'divider',
		'end_divider',
		'captcha',
		'break',
		'html',
		'form',
		'summary',
		'submit',
		'file',
		'password',
		'credit_card',
	);

	/**
	 * Joins a field id to a part name in a mapping key: `82.first`.
	 */
	public const PART_SEPARATOR = '.';

	/**
	 * The parts of a Name field, in the order Formidable's `name_layout` names them.
	 */
	private const NAME_PARTS = array(
		'first'  => 'First Name',
		'middle' => 'Middle Name',
		'last'   => 'Last Name',
	);

	/**
	 * The parts of an Address field, matching FrmFieldAddress::get_part_labels().
	 */
	private const ADDRESS_PARTS = array(
		'line1'   => 'Line 1',
		'line2'   => 'Line 2',
		'city'    => 'City',
		'state'   => 'State/Province',
		'zip'     => 'Zip/Postal',
		'country' => 'Country',
	);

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
		return __( 'Formidable Forms', 'oddeven-lead-routing-for-salesforce' );
	}

	/**
	 * Hook into Formidable Forms.
	 *
	 * `frm_after_create_entry` fires once the entry is saved and before Formidable
	 * runs its own form actions (priority 20) or, with Pro's "do not store entries"
	 * option, deletes the entry again (`frm_after_entry_processed`, priority 100).
	 * Capturing at priority 10 therefore sees the stored values in every
	 * configuration, and a form whose email action is switched off still submits: a
	 * lead that never emailed anyone is still a lead.
	 *
	 * Formidable registers its autoloader when its main file is included, so the
	 * class check holds from `plugins_loaded` onward regardless of load order.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! class_exists( 'FrmAppHelper' ) ) {
			return;
		}

		add_action( 'frm_after_create_entry', array( $this, 'capture' ), 10, 3 );
	}

	/**
	 * List the fields available on a Formidable form.
	 *
	 * PHP normalises the numeric-string ids to integer keys; every consumer casts the
	 * key back to a string, and the mapping value a person types is compared as one.
	 *
	 * @param string $form_id Formidable form id.
	 * @return array<int, string> Field id to label.
	 */
	public function get_available_fields( string $form_id ): array {
		$fields = array();

		foreach ( $this->field_definitions( $form_id ) as $id => $definition ) {
			$fields[ $id ] = $definition['label'];

			foreach ( $definition['parts'] as $part => $part_label ) {
				$fields[ $id . self::PART_SEPARATOR . $part ] = $definition['label'] . ' — ' . $part_label;
			}
		}

		return $fields;
	}

	/**
	 * The name Formidable shows for a form.
	 *
	 * @param string $form_id Formidable form id.
	 * @return string Empty when the form has been deleted.
	 */
	public function get_form_title( string $form_id ): string {
		$class = 'FrmForm';

		if ( (int) $form_id <= 0 || ! class_exists( $class ) ) {
			return '';
		}

		$form = call_user_func( array( $class, 'getOne' ), (int) $form_id );

		return is_object( $form ) && isset( $form->name ) && is_scalar( $form->name ) ? (string) $form->name : '';
	}

	/**
	 * Capture an entry and hand it to the pipeline.
	 *
	 * Persists and returns. Nothing here waits on a network.
	 *
	 * **Nothing that happens in here may stop Formidable finishing its own work.** This
	 * runs on `frm_after_create_entry`, inside Formidable's submission handling, so an
	 * uncaught Throwable would take down the request before its form actions ran: no
	 * notification email, no confirmation to the visitor, and a lead lost by the
	 * plugin that exists to stop leads being lost. A site running Oddeven Lead Routing
	 * must never be worse off than a site running nothing, and that has to hold when
	 * our own code is broken, not only when it works.
	 *
	 * So every failure is swallowed and logged. Catching Throwable rather than
	 * Exception is deliberate: a TypeError or a missing class in our own code is
	 * exactly the case this exists for.
	 *
	 * @param mixed $entry_id Formidable entry id.
	 * @param mixed $form_id  Formidable form id.
	 * @param mixed $args     Hook arguments; `is_child` marks a repeater or embedded
	 *                        form's own entry.
	 * @return void
	 */
	public function capture( $entry_id, $form_id = 0, $args = array() ): void {
		try {
			$this->capture_or_throw( $entry_id, $form_id, $args );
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
	 * failures escaping. Without this, a broken database would still take Formidable
	 * down with it, which is the exact outcome the outer catch was added to prevent.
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
	 * Capture an entry, allowing failures to surface.
	 *
	 * Separated from {@see self::capture()} so the guarantee that nothing escapes into
	 * Formidable lives in one obvious place rather than being spread through this
	 * method as defensive checks.
	 *
	 * A child entry -- one row of a repeater, or an embedded form -- is skipped. Its
	 * parent fires the same hook with the whole submission, and a feed is bound to the
	 * form the visitor filled in, not to a section of it.
	 *
	 * @param mixed $entry_id Formidable entry id.
	 * @param mixed $form_id  Formidable form id.
	 * @param mixed $args     Hook arguments.
	 * @return void
	 */
	private function capture_or_throw( $entry_id, $form_id, $args ): void {
		if ( is_array( $args ) && ! empty( $args['is_child'] ) ) {
			return;
		}

		$entry = $this->load_entry( $entry_id );

		if ( null === $entry ) {
			return;
		}

		$form_id = is_scalar( $form_id ) ? (int) $form_id : 0;

		if ( $form_id <= 0 && isset( $entry->form_id ) && is_scalar( $entry->form_id ) ) {
			$form_id = (int) $entry->form_id;
		}

		if ( $form_id <= 0 ) {
			return;
		}

		$metas  = isset( $entry->metas ) && is_array( $entry->metas ) ? $entry->metas : array();
		$fields = array();

		foreach ( $this->field_definitions( (string) $form_id ) as $id => $definition ) {
			$value = $metas[ $id ] ?? '';

			if ( is_array( $value ) && ! self::is_list( $value ) ) {
				// A combo field: the parent carries the parts joined, and each part is
				// its own field. Declared parts come first, in Formidable's order, then
				// anything else the value turned out to hold.
				$parts = $definition['parts'] + array_fill_keys( array_map( 'strval', array_keys( $value ) ), '' );
				$joined = array();

				foreach ( $parts as $part => $part_label ) {
					$text = isset( $value[ $part ] ) && is_scalar( $value[ $part ] ) ? trim( (string) $value[ $part ] ) : '';

					if ( '' !== $text ) {
						$joined[] = $text;
					}

					$fields[] = new FieldValue(
						$id . self::PART_SEPARATOR . $part,
						$text,
						$definition['label'] . ' — ' . ( '' !== $part_label ? $part_label : $part )
					);
				}

				$fields[] = new FieldValue( (string) $id, implode( 'name' === $definition['type'] ? ' ' : ', ', $joined ), $definition['label'] );
				continue;
			}

			if ( is_array( $value ) ) {
				$fields[] = new FieldValue( (string) $id, array_map( 'strval', $value ), $definition['label'], 'array' );
				continue;
			}

			$fields[] = new FieldValue( (string) $id, is_scalar( $value ) ? (string) $value : '', $definition['label'] );

			// A combo field that arrived empty still declares its parts, so a mapping
			// to `82.first` resolves to nothing rather than to a missing field.
			foreach ( $definition['parts'] as $part => $part_label ) {
				$fields[] = new FieldValue( $id . self::PART_SEPARATOR . $part, '', $definition['label'] . ' — ' . $part_label );
			}
		}

		if ( array() === $fields ) {
			return;
		}

		$this->intake->capture(
			new Submission(
				wp_generate_uuid4(),
				self::SOURCE_ID,
				(string) $form_id,
				$fields,
				$this->context( $entry )
			)
		);
	}

	/**
	 * Load a Formidable entry with its saved values.
	 *
	 * @param mixed $entry_id Formidable entry id.
	 * @return object|null
	 */
	private function load_entry( $entry_id ): ?object {
		$class = 'FrmEntry';

		if ( ! is_scalar( $entry_id ) || (int) $entry_id <= 0 || ! class_exists( $class ) ) {
			return null;
		}

		$entry = call_user_func( array( $class, 'getOne' ), (int) $entry_id, true );

		return is_object( $entry ) ? $entry : null;
	}

	/**
	 * The data-carrying fields of a form, in the order the form shows them.
	 *
	 * @param string $form_id Formidable form id.
	 * @return array<int, array{label: string, type: string, parts: array<string, string>}> Keyed by field id.
	 */
	private function field_definitions( string $form_id ): array {
		$class = 'FrmField';

		if ( (int) $form_id <= 0 || ! class_exists( $class ) ) {
			return array();
		}

		$definitions = array();

		foreach ( (array) call_user_func( array( $class, 'get_all_for_form' ), (int) $form_id ) as $field ) {
			if ( ! is_object( $field ) || ! isset( $field->id ) || ! is_scalar( $field->id ) || (int) $field->id <= 0 ) {
				continue;
			}

			$type = isset( $field->type ) && is_scalar( $field->type ) ? (string) $field->type : 'text';

			if ( in_array( $type, self::SKIPPED_TYPES, true ) ) {
				continue;
			}

			$label = isset( $field->name ) && is_scalar( $field->name ) ? trim( (string) $field->name ) : '';

			if ( '' === $label ) {
				$label = isset( $field->field_key ) && is_scalar( $field->field_key ) ? (string) $field->field_key : (string) (int) $field->id;
			}

			$definitions[ (string) (int) $field->id ] = array(
				'label' => $label,
				'type'  => $type,
				'parts' => self::parts_of( $field, $type ),
			);
		}

		return $definitions;
	}

	/**
	 * The parts a combo field is made of, keyed by part name, in display order.
	 *
	 * A Name field's parts follow its `name_layout` option -- `first_last` unless the
	 * form says otherwise -- so a form without a middle name does not offer one.
	 *
	 * @param object $field Formidable field row.
	 * @param string $type  Field type.
	 * @return array<string, string> Part name to label; empty for a plain field.
	 */
	private static function parts_of( object $field, string $type ): array {
		if ( 'address' === $type ) {
			return self::ADDRESS_PARTS;
		}

		if ( 'name' !== $type ) {
			return array();
		}

		$options = isset( $field->field_options ) && is_array( $field->field_options ) ? $field->field_options : array();
		$layout  = isset( $options['name_layout'] ) && is_string( $options['name_layout'] ) && '' !== $options['name_layout']
			? $options['name_layout']
			: 'first_last';
		$parts   = array();

		foreach ( explode( '_', $layout ) as $part ) {
			if ( isset( self::NAME_PARTS[ $part ] ) ) {
				$parts[ $part ] = self::NAME_PARTS[ $part ];
			}
		}

		return array() !== $parts ? $parts : array(
			'first' => self::NAME_PARTS['first'],
			'last'  => self::NAME_PARTS['last'],
		);
	}

	/**
	 * Whether an array is a plain list -- a checkbox group -- rather than keyed parts.
	 *
	 * @param array<mixed> $value Stored value.
	 * @return bool
	 */
	private static function is_list( array $value ): bool {
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * Request context worth carrying alongside the fields.
	 *
	 * Only what a feed can choose to map. Nothing here is sent unless a mapping asks
	 * for it. The entry id is included because it is how somebody finds the same
	 * submission again inside Formidable.
	 *
	 * @param object $entry Formidable entry.
	 * @return array<string, string>
	 */
	private function context( object $entry ): array {
		$referer = wp_get_referer();

		return array(
			'page_url'     => is_string( $referer ) ? $referer : '',
			'source'       => self::SOURCE_ID,
			'entry_id'     => isset( $entry->id ) && is_scalar( $entry->id ) ? (string) $entry->id : '',
			'submitted_at' => gmdate( 'c' ),
		);
	}
}
