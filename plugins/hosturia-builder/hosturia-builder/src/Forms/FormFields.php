<?php
/**
 * Form fields: normalized definitions and value checks.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the Form widget's field settings into the same field list for the
 * page (template data) and the server (validation). The editor has a
 * JavaScript twin of normalize() in assets/src/editor/core/data-sources.js.
 */
final class FormFields {

	public const TYPES      = array( 'text', 'email', 'tel', 'number', 'date', 'textarea', 'select', 'checkbox', 'acceptance' );
	public const MAX_FIELDS = 30;
	public const MAX_LENGTH = 5000;

	/**
	 * Normalized fields: name, id, label, flags for the template, choices.
	 *
	 * @param array<int, mixed> $fields Repeater value.
	 * @param string            $node   Form node id (unique ids per form).
	 * @return array<int, array<string, mixed>>
	 */
	public static function normalize( array $fields, string $node ): array {
		$out  = array();
		$node = (string) preg_replace( '/[^a-z0-9]/', '', strtolower( $node ) );

		foreach ( array_slice( array_values( $fields ), 0, self::MAX_FIELDS ) as $i => $field ) {
			$field = is_array( $field ) ? $field : array();
			$type  = in_array( $field['type'] ?? '', self::TYPES, true ) ? (string) $field['type'] : 'text';
			$name  = (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) ( $field['name'] ?? '' ) ) );
			$name  = '' === $name ? 'field_' . ( $i + 1 ) : $name;

			$choices = array();
			foreach ( preg_split( '/\r\n|\r|\n/', (string) ( $field['options'] ?? '' ) ) as $line ) {
				$line = trim( $line );
				if ( '' !== $line ) {
					$choices[] = array(
						'value' => $line,
						'label' => $line,
					);
				}
			}

			$out[] = array(
				'name'        => $name,
				'id'          => 'hbf-' . $node . '-' . ( $i + 1 ),
				'label'       => (string) ( $field['label'] ?? '' ),
				'placeholder' => (string) ( $field['placeholder'] ?? '' ),
				'type'        => $type,
				'input_type'  => in_array( $type, array( 'text', 'email', 'tel', 'number', 'date' ), true ) ? $type : 'text',
				'required'    => 'acceptance' === $type || ! empty( $field['required'] ),
				'half'        => 'half' === ( $field['width'] ?? '' ),
				'is_textarea' => 'textarea' === $type,
				'is_select'   => 'select' === $type,
				'is_check'    => in_array( $type, array( 'checkbox', 'acceptance' ), true ),
				'is_input'    => in_array( $type, array( 'text', 'email', 'tel', 'number', 'date' ), true ),
				'choices'     => $choices,
			);
		}//end foreach

		return $out;
	}

	/**
	 * Check submitted values against the fields.
	 *
	 * @param array<int, array<string, mixed>> $fields Normalized fields.
	 * @param array<string, mixed>             $input  Submitted values (unslashed).
	 * @return array{values: array<int, array{label: string, name: string, type: string, value: string}>, errors: array<string, string>}
	 */
	public static function check( array $fields, array $input ): array {
		$values = array();
		$errors = array();

		foreach ( $fields as $field ) {
			$raw   = $input[ $field['name'] ] ?? '';
			$value = is_scalar( $raw ) ? (string) $raw : '';
			$value = 'textarea' === $field['type'] ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			$value = mb_substr( $value, 0, self::MAX_LENGTH );

			if ( $field['is_check'] ) {
				$value = '' === $value ? '' : __( 'Yes', 'hosturia-builder' );
			}

			if ( $field['required'] && '' === trim( $value ) ) {
				$errors[ $field['name'] ] = __( 'This field is required.', 'hosturia-builder' );
			} elseif ( '' !== $value && 'email' === $field['type'] && ! is_email( $value ) ) {
				$errors[ $field['name'] ] = __( 'Enter a valid email address.', 'hosturia-builder' );
			} elseif ( '' !== $value && 'select' === $field['type'] && ! in_array( $value, array_column( $field['choices'], 'value' ), true ) ) {
				$errors[ $field['name'] ] = __( 'Choose one of the options.', 'hosturia-builder' );
			} elseif ( '' !== $value && 'number' === $field['type'] && ! is_numeric( $value ) ) {
				$errors[ $field['name'] ] = __( 'Enter a number.', 'hosturia-builder' );
			}

			$values[] = array(
				'label' => '' === $field['label'] ? $field['name'] : $field['label'],
				'name'  => $field['name'],
				'type'  => $field['type'],
				'value' => $value,
			);
		}//end foreach

		return array(
			'values' => $values,
			'errors' => $errors,
		);
	}

	/**
	 * The first valid email address in the values (for Reply-To and privacy requests).
	 *
	 * @param array<int, array{type: string, value: string}> $values Checked values.
	 */
	public static function email( array $values ): string {
		foreach ( $values as $value ) {
			if ( 'email' === $value['type'] && is_email( $value['value'] ) ) {
				return strtolower( $value['value'] );
			}
		}

		return '';
	}
}
