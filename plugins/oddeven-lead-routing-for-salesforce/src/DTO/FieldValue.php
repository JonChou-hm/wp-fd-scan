<?php
/**
 * Single submitted form field.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object for one field of a form submission.
 *
 * Values are either a scalar string or a list of strings, which covers checkbox
 * groups and multi-selects. Nothing here knows about Salesforce.
 */
final class FieldValue {

	/**
	 * Machine key of the field as the host form plugin names it.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Human readable label as shown on the form.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * Submitted value.
	 *
	 * @var string|array<int, string>
	 */
	private $value;

	/**
	 * Field type hint from the host form plugin, for example `email` or `checkbox`.
	 *
	 * @var string
	 */
	private $type;

	/**
	 * Constructor.
	 *
	 * @param string                    $key   Machine key of the field.
	 * @param string|array<int, string> $value Submitted value.
	 * @param string                    $label Human readable label. Defaults to the key.
	 * @param string                    $type  Field type hint.
	 */
	public function __construct( string $key, $value, string $label = '', string $type = 'text' ) {
		$this->key   = $key;
		$this->value = is_array( $value ) ? array_values( array_map( 'strval', $value ) ) : $value;
		$this->label = '' === $label ? $key : $label;
		$this->type  = $type;
	}

	/**
	 * Machine key of the field.
	 *
	 * @return string
	 */
	public function get_key(): string {
		return $this->key;
	}

	/**
	 * Human readable label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return $this->label;
	}

	/**
	 * Raw submitted value.
	 *
	 * @return string|array<int, string>
	 */
	public function get_value() {
		return $this->value;
	}

	/**
	 * Field type hint.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return $this->type;
	}

	/**
	 * Whether the field carries no usable value.
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		if ( is_array( $this->value ) ) {
			return array() === array_filter( $this->value, static fn( string $item ): bool => '' !== trim( $item ) );
		}

		return '' === trim( $this->value );
	}

	/**
	 * Flatten the value to a single string.
	 *
	 * List values are joined with the given separator, which is what both the REST
	 * and Web-to-Lead transports need for multi-picklist fields.
	 *
	 * @param string $separator Separator used to join list values.
	 * @return string
	 */
	public function to_string( string $separator = '; ' ): string {
		if ( is_array( $this->value ) ) {
			return implode( $separator, $this->value );
		}

		return $this->value;
	}

	/**
	 * Export as a plain array.
	 *
	 * @return array{key: string, label: string, value: string|array<int, string>, type: string}
	 */
	public function to_array(): array {
		return array(
			'key'   => $this->key,
			'label' => $this->label,
			'value' => $this->value,
			'type'  => $this->type,
		);
	}

	/**
	 * Rebuild from the array produced by to_array().
	 *
	 * @param array<string, mixed> $data Exported field data.
	 * @return self
	 */
	public static function from_array( array $data ): self {
		$value = $data['value'] ?? '';

		if ( ! is_array( $value ) && ! is_string( $value ) ) {
			$value = is_scalar( $value ) ? (string) $value : '';
		}

		if ( is_array( $value ) ) {
			$value = array_values( array_map( 'strval', $value ) );
		}

		return new self(
			isset( $data['key'] ) && is_string( $data['key'] ) ? $data['key'] : '',
			$value,
			isset( $data['label'] ) && is_string( $data['label'] ) ? $data['label'] : '',
			isset( $data['type'] ) && is_string( $data['type'] ) ? $data['type'] : 'text'
		);
	}
}
