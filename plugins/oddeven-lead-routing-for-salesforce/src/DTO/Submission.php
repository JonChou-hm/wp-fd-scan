<?php
/**
 * Form submission value object.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable representation of one form submission entering the pipeline.
 *
 * Produced by a form adapter, consumed by the mapping engine and the transports.
 * It carries only what the host form gave us plus request context; it holds no
 * Salesforce vocabulary and no feed state.
 *
 * Instances are immutable. The `with_*` methods return a modified copy.
 */
final class Submission {

	/**
	 * Status constants mirroring the `status` column of the submissions table.
	 */
	public const STATUS_PENDING    = 'pending';
	public const STATUS_PROCESSING = 'processing';
	public const STATUS_SUCCESS    = 'success';
	public const STATUS_FAILED     = 'failed';
	public const STATUS_DEAD       = 'dead';

	/**
	 * Processed in Test Mode: mapped, validated, and deliberately not sent.
	 *
	 * Terminal, but not final. The payload is retained so that turning Test Mode off
	 * and replaying delivers the same submission for real -- which is the entire point
	 * of validating a mapping against live traffic.
	 */
	public const STATUS_TEST = 'test';

	/**
	 * RFC 4122 identifier for this submission, generated at capture time.
	 *
	 * @var string
	 */
	private $uuid;

	/**
	 * Adapter source id, matching FormAdapterInterface::get_source_id().
	 *
	 * @var string
	 */
	private $source;

	/**
	 * Host plugin identifier of the form that was submitted.
	 *
	 * @var string
	 */
	private $source_form_id;

	/**
	 * Submitted fields, keyed by field key.
	 *
	 * @var array<string, FieldValue>
	 */
	private $fields;

	/**
	 * Request context such as page url, referrer, ip and user agent.
	 *
	 * Only what a feed is configured to forward is ever sent to Salesforce.
	 *
	 * @var array<string, string>
	 */
	private $context;

	/**
	 * Capture time as a UTC datetime string.
	 *
	 * @var string
	 */
	private $created_at;

	/**
	 * Constructor.
	 *
	 * @param string                   $uuid           RFC 4122 identifier.
	 * @param string                   $source         Adapter source id.
	 * @param string                   $source_form_id Host plugin form identifier.
	 * @param array<int|string, mixed> $fields         FieldValue objects, keyed or not.
	 * @param array<string, string>    $context        Request context.
	 * @param string|null              $created_at     UTC datetime, defaults to now.
	 */
	public function __construct(
		string $uuid,
		string $source,
		string $source_form_id,
		array $fields = array(),
		array $context = array(),
		?string $created_at = null
	) {
		$this->uuid           = $uuid;
		$this->source         = $source;
		$this->source_form_id = $source_form_id;
		$this->context        = $context;
		$this->created_at     = null === $created_at ? gmdate( 'Y-m-d H:i:s' ) : $created_at;

		$keyed = array();

		foreach ( $fields as $field ) {
			if ( $field instanceof FieldValue ) {
				$keyed[ $field->get_key() ] = $field;
			}
		}

		$this->fields = $keyed;
	}

	/**
	 * Submission uuid.
	 *
	 * @return string
	 */
	public function get_uuid(): string {
		return $this->uuid;
	}

	/**
	 * Adapter source id.
	 *
	 * @return string
	 */
	public function get_source(): string {
		return $this->source;
	}

	/**
	 * Host plugin form identifier.
	 *
	 * @return string
	 */
	public function get_source_form_id(): string {
		return $this->source_form_id;
	}

	/**
	 * All submitted fields.
	 *
	 * @return array<string, FieldValue>
	 */
	public function get_fields(): array {
		return $this->fields;
	}

	/**
	 * One field by key.
	 *
	 * @param string $key Field key.
	 * @return FieldValue|null
	 */
	public function get_field( string $key ): ?FieldValue {
		return $this->fields[ $key ] ?? null;
	}

	/**
	 * Whether a field was submitted.
	 *
	 * @param string $key Field key.
	 * @return bool
	 */
	public function has_field( string $key ): bool {
		return isset( $this->fields[ $key ] );
	}

	/**
	 * Request context.
	 *
	 * @return array<string, string>
	 */
	public function get_context(): array {
		return $this->context;
	}

	/**
	 * One context value.
	 *
	 * @param string $key     Context key.
	 * @param string $fallback Value returned when the key is absent.
	 * @return string
	 */
	public function get_context_value( string $key, string $fallback = '' ): string {
		return $this->context[ $key ] ?? $fallback;
	}

	/**
	 * Capture time as a UTC datetime string.
	 *
	 * @return string
	 */
	public function get_created_at(): string {
		return $this->created_at;
	}

	/**
	 * Copy of this submission with one field added or replaced.
	 *
	 * @param FieldValue $field Field to set.
	 * @return self
	 */
	public function with_field( FieldValue $field ): self {
		$fields                      = $this->fields;
		$fields[ $field->get_key() ] = $field;

		return new self( $this->uuid, $this->source, $this->source_form_id, $fields, $this->context, $this->created_at );
	}

	/**
	 * Copy of this submission with additional context merged in.
	 *
	 * @param array<string, string> $context Context values to merge.
	 * @return self
	 */
	public function with_context( array $context ): self {
		return new self(
			$this->uuid,
			$this->source,
			$this->source_form_id,
			$this->fields,
			array_merge( $this->context, $context ),
			$this->created_at
		);
	}

	/**
	 * Stable content fingerprint of this submission.
	 *
	 * Combined with a feed id it forms the `idempotency_key` of the submissions
	 * table, so that a double POST of the same form content does not create two
	 * Salesforce records. Field order does not affect the result.
	 *
	 * @return string 64 character lowercase hex digest.
	 */
	public function get_fingerprint(): string {
		$values = array();

		foreach ( $this->fields as $key => $field ) {
			$values[ $key ] = $field->to_string();
		}

		ksort( $values );

		$encoded = wp_json_encode( $values );

		return hash(
			'sha256',
			implode( '|', array( $this->source, $this->source_form_id, is_string( $encoded ) ? $encoded : '' ) )
		);
	}

	/**
	 * Export as a plain array, suitable for JSON encoding.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		$fields = array();

		foreach ( $this->fields as $key => $field ) {
			$fields[ $key ] = $field->to_array();
		}

		return array(
			'uuid'           => $this->uuid,
			'source'         => $this->source,
			'source_form_id' => $this->source_form_id,
			'fields'         => $fields,
			'context'        => $this->context,
			'created_at'     => $this->created_at,
		);
	}

	/**
	 * Rebuild from the array produced by to_array().
	 *
	 * @param array<string, mixed> $data Exported submission data.
	 * @return self
	 */
	public static function from_array( array $data ): self {
		$fields = array();

		if ( isset( $data['fields'] ) && is_array( $data['fields'] ) ) {
			foreach ( $data['fields'] as $field ) {
				if ( is_array( $field ) ) {
					$fields[] = FieldValue::from_array( $field );
				}
			}
		}

		$context = array();

		if ( isset( $data['context'] ) && is_array( $data['context'] ) ) {
			foreach ( $data['context'] as $key => $value ) {
				if ( is_scalar( $value ) ) {
					$context[ (string) $key ] = (string) $value;
				}
			}
		}

		return new self(
			isset( $data['uuid'] ) && is_string( $data['uuid'] ) ? $data['uuid'] : '',
			isset( $data['source'] ) && is_string( $data['source'] ) ? $data['source'] : '',
			isset( $data['source_form_id'] ) && is_string( $data['source_form_id'] ) ? $data['source_form_id'] : '',
			$fields,
			$context,
			isset( $data['created_at'] ) && is_string( $data['created_at'] ) ? $data['created_at'] : null
		);
	}
	/**
	 * The submitter's email address, if the form collected one.
	 *
	 * Separate from the display label because this is identity rather than display:
	 * it keys the `subject_hash` HMAC that makes erasure and lookup possible, and it
	 * must be exactly the address or neither works.
	 *
	 * @return string Empty when the form collected no email.
	 */
	public function get_subject_email(): string {
		foreach ( $this->get_fields() as $field ) {
			$value = trim( $field->to_string() );

			if ( '' !== $value && is_email( $value ) ) {
				return strtolower( $value );
			}
		}

		return '';
	}

	/**
	 * A short label identifying whoever submitted the form.
	 *
	 * The Activity screen has to answer "who was this?" and the only honest answer is
	 * something the visitor typed. An email is preferred because it is unique and
	 * recognisable; a name is the fallback; anything else would be guesswork.
	 *
	 * Deliberately not the whole payload. This is the one value kept after delivery,
	 * so it is the smallest thing that makes a row identifiable rather than the most
	 * convenient thing to store.
	 *
	 * @return string Empty when the form collected neither.
	 */
	public function get_subject_label(): string {
		$email = '';
		$name  = '';

		foreach ( $this->get_fields() as $key => $field ) {
			$value = trim( $field->to_string() );

			if ( '' === $value ) {
				continue;
			}

			if ( '' === $email && is_email( $value ) ) {
				$email = $value;
				continue;
			}

			// A key mentioning "name" is the strongest signal a form gives us without
			// asking the administrator to configure one.
			if ( '' === $name && false !== stripos( (string) $key, 'name' ) ) {
				$name = $value;
			}
		}

		$label = '' !== $email ? $email : $name;

		/**
		 * Filters the label shown for a submission.
		 *
		 * A form whose fields are named unusually can supply its own.
		 *
		 * @param string     $label      Derived label.
		 * @param Submission $submission Submission it was derived from.
		 */
		$label = (string) apply_filters( 'lbsf_subject_label', $label, $this );

		// Bounded, because it is displayed in a table cell and stored per row.
		return '' === $label ? '' : mb_substr( $label, 0, 190 );
	}
}
