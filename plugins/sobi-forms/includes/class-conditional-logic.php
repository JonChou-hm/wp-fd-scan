<?php
/**
 * Shared condition evaluation — field visibility (#032) and automations.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates flat AND/OR condition groups against submission values.
 */
final class Sobiforms_Conditional_Logic {

	/** @var int Max rules per block visibility v1. */
	const MAX_VISIBILITY_RULES = 5;

	/**
	 * Field types allowed as visibility rule sources.
	 *
	 * @return string[]
	 */
	public static function visibility_source_types() {
		return array(
			'text',
			'email',
			'textarea',
			'checkbox',
			'phone',
			'number',
			'date',
			'select',
			'radio',
			'url',
		);
	}

	/**
	 * Operators allowed for visibility rules (no source_path / pathname).
	 *
	 * @return string[]
	 */
	public static function visibility_operators() {
		return array(
			'equals',
			'not_equals',
			'contains',
			'not_contains',
			'empty',
			'not_empty',
			'greater_than',
			'greater_than_or_equal',
			'less_than',
			'less_than_or_equal',
		);
	}

	/**
	 * Evaluate a condition group.
	 *
	 * @param array<string, mixed>           $conditions Condition group (op + rules).
	 * @param array<string, mixed>|null      $context    Runtime context or flat value map.
	 * @return bool
	 */
	public static function evaluate( $conditions, $context ) {
		$rules = is_array( $conditions['rules'] ?? null ) ? $conditions['rules'] : array();
		if ( empty( $rules ) ) {
			return true;
		}

		$op     = sanitize_key( (string) ( $conditions['op'] ?? 'and' ) );
		$values = self::resolve_values_map( $context );

		if ( 'or' === $op ) {
			foreach ( $rules as $rule ) {
				if ( self::evaluate_rule( $rule, $context, $values ) ) {
					return true;
				}
			}

			return false;
		}

		foreach ( $rules as $rule ) {
			if ( ! self::evaluate_rule( $rule, $context, $values ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a schema block is visible (show-when semantics).
	 *
	 * @param array<string, mixed>      $block      Field block.
	 * @param array<string, string>     $flat_values Flattened field values.
	 * @return bool
	 */
	public static function is_block_visible( $block, $flat_values ) {
		$visibility = $block['visibility'] ?? null;
		if ( ! is_array( $visibility ) ) {
			return true;
		}

		$rules = $visibility['rules'] ?? array();
		if ( ! is_array( $rules ) || empty( $rules ) ) {
			return true;
		}

		$visible = self::evaluate( $visibility, $flat_values );

		/**
		 * Filter block visibility after rule evaluation.
		 *
		 * @param bool                   $visible     Computed visibility.
		 * @param array<string, mixed>   $block       Field block.
		 * @param array<string, string>  $flat_values Submission values.
		 */
		return (bool) apply_filters( 'sobiforms_visibility_is_block_visible', $visible, $block, $flat_values );
	}

	/**
	 * Build field id => visible map for a schema.
	 *
	 * @param array<int, array<string, mixed>> $fields      Sanitized fields.
	 * @param array<string, string>            $flat_values Raw submission snapshot.
	 * @return array<string, bool>
	 */
	public static function compute_visibility_map( $fields, $flat_values ) {
		$map = array();

		foreach ( (array) $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$field_id = sanitize_key( (string) ( $field['id'] ?? '' ) );
			if ( '' === $field_id ) {
				continue;
			}

			if ( Sobiforms_Form_Repository::is_hidden_field( $field['type'] ?? '' )
				|| 'page_break' === ( $field['type'] ?? '' ) ) {
				continue;
			}

			$map[ $field_id ] = self::is_block_visible( $field, $flat_values );
		}

		return $map;
	}

	/**
	 * Sanitize visibility rules for one block against the full schema order.
	 *
	 * @param mixed                              $visibility   Raw visibility.
	 * @param int                                $target_index Index in $fields.
	 * @param array<int, array<string, mixed>>   $fields       Full sanitized fields (pre-visibility pass).
	 * @return array<string, mixed>|null
	 */
	public static function sanitize_block_visibility( $visibility, $target_index, $fields ) {
		if ( ! is_array( $visibility ) ) {
			return null;
		}

		$op = sanitize_key( (string) ( $visibility['op'] ?? 'and' ) );
		if ( ! in_array( $op, array( 'and', 'or' ), true ) ) {
			$op = 'and';
		}

		$rules_in = is_array( $visibility['rules'] ?? null ) ? $visibility['rules'] : array();
		$rules    = array();

		foreach ( $rules_in as $rule ) {
			if ( count( $rules ) >= self::MAX_VISIBILITY_RULES ) {
				break;
			}

			if ( ! is_array( $rule ) ) {
				continue;
			}

			$source_id = sanitize_key( (string) ( $rule['field'] ?? '' ) );
			$operator  = sanitize_key( (string) ( $rule['operator'] ?? '' ) );

			if ( '' === $source_id || ! self::is_valid_visibility_source( $source_id, $target_index, $fields ) ) {
				continue;
			}

			if ( ! in_array( $operator, self::visibility_operators(), true ) ) {
				continue;
			}

			if ( ! self::operator_allowed_for_source( $operator, $source_id, $fields ) ) {
				continue;
			}

			$rules[] = array(
				'field'    => $source_id,
				'operator' => $operator,
				'value'    => sanitize_text_field( (string) ( $rule['value'] ?? '' ) ),
			);
		}

		if ( empty( $rules ) ) {
			return null;
		}

		return array(
			'op'    => $op,
			'rules' => $rules,
		);
	}

	/**
	 * Apply visibility sanitization to all blocks in a fields schema.
	 *
	 * @param array<int, array<string, mixed>> $fields Fields schema.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_fields_visibility( $fields ) {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		$out = array();

		foreach ( $fields as $index => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			if ( isset( $field['visibility'] ) ) {
				$sanitized = self::sanitize_block_visibility( $field['visibility'], (int) $index, $fields );
				if ( null === $sanitized ) {
					unset( $field['visibility'] );
				} else {
					$field['visibility'] = $sanitized;
				}
			}

			$out[] = $field;
		}

		return $out;
	}

	/**
	 * Extract flattened field values from POST for visibility evaluation.
	 *
	 * @param array $form Form definition.
	 * @return array<string, string>
	 */
	public static function extract_post_field_values( $form ) {
		$flat = array();

		foreach ( $form['fields'] as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$type = $field['type'] ?? '';
			if ( Sobiforms_Form_Repository::is_layout_field( $type )
				|| Sobiforms_Form_Repository::is_hidden_field( $type )
				|| Sobiforms_Form_Repository::is_file_field( $type ) ) {
				continue;
			}

			$key = 'sobiforms_field_' . $field['id'];

			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Snapshot before validation; caller verifies nonce.
			$raw = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';

			if ( 'checkbox' === $type ) {
				$field   = Sobiforms_Form_Repository::normalize_checkbox_fields( array( $field ) )[0];
				$raw     = is_array( $raw ) ? $raw : array();
				$allowed = array_map(
					array( 'Sobiforms_Form_Repository', 'strip_linked_text_plain' ),
					$field['options'] ?? array()
				);
				$selected = array();

				foreach ( $raw as $part ) {
					$part = sanitize_text_field( (string) $part );
					if ( '' === $part || ! in_array( $part, $allowed, true ) ) {
						continue;
					}
					if ( ! in_array( $part, $selected, true ) ) {
						$selected[] = $part;
					}
				}

				$flat[ $field['id'] ] = self::flatten_field_value( $selected );
				continue;
			}

			if ( is_array( $raw ) ) {
				$flat[ $field['id'] ] = self::flatten_field_value( $raw );
				continue;
			}

			$flat[ $field['id'] ] = sanitize_text_field( (string) $raw );
		}

		return $flat;
	}

	/**
	 * Include file field presence in POST snapshot (non-empty filename only).
	 *
	 * @param array $form Form definition.
	 * @param array<string, string> $flat Existing flat map.
	 * @return array<string, string>
	 */
	public static function merge_post_file_field_values( $form, $flat ) {
		foreach ( $form['fields'] as $field ) {
			if ( ! is_array( $field ) || ! Sobiforms_Form_Repository::is_file_field( $field['type'] ?? '' ) ) {
				continue;
			}

			$key = 'sobiforms_field_' . $field['id'];
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$file = isset( $_FILES[ $key ] ) ? $_FILES[ $key ] : array( 'error' => UPLOAD_ERR_NO_FILE );
			$name = is_array( $file ) && ! empty( $file['name'] ) ? (string) $file['name'] : '';
			$flat[ $field['id'] ] = UPLOAD_ERR_NO_FILE === (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ? '' : $name;
		}

		return $flat;
	}

	/**
	 * @param array<string, mixed>|null $context Runtime context or flat map.
	 * @return array<string, string>
	 */
	private static function resolve_values_map( $context ) {
		if ( ! is_array( $context ) ) {
			return array();
		}

		$is_flat = true;
		foreach ( $context as $key => $value ) {
			if ( is_array( $value ) ) {
				$is_flat = false;
				break;
			}
		}

		if ( $is_flat && ( isset( $context['validated'] ) || isset( $context['row'] ) || isset( $context['source_meta'] ) ) ) {
			$is_flat = false;
		}

		if ( $is_flat ) {
			$out = array();
			foreach ( $context as $field_id => $value ) {
				$field_id = sanitize_key( (string) $field_id );
				if ( '' === $field_id ) {
					continue;
				}
				$out[ $field_id ] = is_scalar( $value ) ? (string) $value : self::flatten_field_value( $value );
			}
			return $out;
		}

		if ( class_exists( 'Sobiforms_Template_Resolver' ) ) {
			return Sobiforms_Template_Resolver::extract_field_values( $context );
		}

		if ( ! empty( $context['row']['values'] ) && is_array( $context['row']['values'] ) ) {
			return self::flatten_submission_values( $context['row']['values'] );
		}

		if ( ! empty( $context['validated']['values'] ) && is_array( $context['validated']['values'] ) ) {
			return self::flatten_submission_values( $context['validated']['values'] );
		}

		return array();
	}

	/**
	 * @param mixed                     $rule    Rule row.
	 * @param array<string, mixed>|null $context Runtime context.
	 * @param array<string, string>     $values  Flattened field values.
	 * @return bool
	 */
	private static function evaluate_rule( $rule, $context, $values ) {
		if ( ! is_array( $rule ) ) {
			return false;
		}

		$field    = sanitize_key( (string) ( $rule['field'] ?? '' ) );
		$operator = sanitize_key( (string) ( $rule['operator'] ?? '' ) );
		$expected = (string) ( $rule['value'] ?? '' );

		if ( 'source_path' === $field ) {
			$actual = (string) ( $context['source_meta']['source_path'] ?? $context['row']['source_path'] ?? '' );
			return self::match_operator( $operator, $actual, $expected );
		}

		$actual = isset( $values[ $field ] ) ? (string) $values[ $field ] : '';
		return self::match_operator( $operator, $actual, $expected );
	}

	/**
	 * @param string $operator Operator slug.
	 * @param string $actual   Actual value.
	 * @param string $expected Expected value.
	 * @return bool
	 */
	private static function match_operator( $operator, $actual, $expected ) {
		switch ( $operator ) {
			case 'equals':
				return self::value_matches_expected( $actual, $expected );
			case 'not_equals':
				return ! self::value_matches_expected( $actual, $expected );
			case 'contains':
				return '' !== $expected && false !== stripos( $actual, $expected );
			case 'not_contains':
				return '' !== $expected && false === stripos( $actual, $expected );
			case 'empty':
				return '' === trim( $actual );
			case 'not_empty':
				return '' !== trim( $actual );
			case 'greater_than':
				return self::match_numeric_operator( 'greater_than', $actual, $expected );
			case 'greater_than_or_equal':
				return self::match_numeric_operator( 'greater_than_or_equal', $actual, $expected );
			case 'less_than':
				return self::match_numeric_operator( 'less_than', $actual, $expected );
			case 'less_than_or_equal':
				return self::match_numeric_operator( 'less_than_or_equal', $actual, $expected );
			case 'pathname_contains':
				return '' !== $expected && false !== stripos( $actual, $expected );
			default:
				return true;
		}
	}

	/**
	 * @param string $operator Comparison operator.
	 * @param string $actual   Actual value.
	 * @param string $expected Expected numeric value.
	 * @return bool
	 */
	private static function match_numeric_operator( $operator, $actual, $expected ) {
		$actual_num   = self::parse_numeric_value( $actual );
		$expected_num = self::parse_numeric_value( $expected );

		if ( null === $actual_num || null === $expected_num ) {
			return false;
		}

		switch ( $operator ) {
			case 'greater_than':
				return $actual_num > $expected_num;
			case 'greater_than_or_equal':
				return $actual_num >= $expected_num;
			case 'less_than':
				return $actual_num < $expected_num;
			case 'less_than_or_equal':
				return $actual_num <= $expected_num;
			default:
				return false;
		}
	}

	/**
	 * @param string $value Raw value.
	 * @return float|null
	 */
	private static function parse_numeric_value( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return null;
		}

		return (float) $value;
	}

	/**
	 * @param string $actual   Actual value.
	 * @param string $expected Expected value.
	 * @return bool
	 */
	private static function value_matches_expected( $actual, $expected ) {
		if ( $actual === $expected ) {
			return true;
		}

		if ( '' === $expected || '' === $actual ) {
			return false;
		}

		$decoded = json_decode( $actual, true );
		if ( is_array( $decoded ) ) {
			foreach ( $decoded as $part ) {
				if ( (string) $part === $expected ) {
					return true;
				}
			}

			return false;
		}

		if ( false !== strpos( $actual, ', ' ) ) {
			foreach ( explode( ', ', $actual ) as $part ) {
				if ( $part === $expected ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param mixed $value Raw field value.
	 * @return string
	 */
	private static function flatten_field_value( $value ) {
		if ( is_array( $value ) ) {
			$parts = array();

			foreach ( $value as $part ) {
				if ( is_scalar( $part ) ) {
					$parts[] = (string) $part;
				}
			}

			return implode( ', ', $parts );
		}

		if ( is_scalar( $value ) ) {
			return (string) $value;
		}

		return wp_json_encode( $value );
	}

	/**
	 * @param array<string, mixed> $values Submission values map.
	 * @return array<string, string>
	 */
	private static function flatten_submission_values( $values ) {
		$out = array();

		foreach ( $values as $field_id => $item ) {
			$field_id = sanitize_key( (string) $field_id );
			if ( '' === $field_id ) {
				continue;
			}

			if ( is_array( $item ) && array_key_exists( 'value', $item ) ) {
				$out[ $field_id ] = self::flatten_field_value( $item['value'] );
				continue;
			}

			$out[ $field_id ] = self::flatten_field_value( $item );
		}

		return $out;
	}

	/**
	 * @param string                           $source_id    Source field id.
	 * @param int                              $target_index Target block index.
	 * @param array<int, array<string, mixed>> $fields       Full schema.
	 * @return bool
	 */
	private static function is_valid_visibility_source( $source_id, $target_index, $fields ) {
		$source_index = self::field_index_by_id( $source_id, $fields );
		if ( null === $source_index || $source_index >= $target_index ) {
			return false;
		}

		$source = $fields[ $source_index ] ?? null;
		if ( ! is_array( $source ) ) {
			return false;
		}

		$type = sanitize_key( (string) ( $source['type'] ?? '' ) );
		if ( ! in_array( $type, self::visibility_source_types(), true ) ) {
			return false;
		}

		return self::source_step_index( $source_index, $fields ) <= self::source_step_index( $target_index, $fields );
	}

	/**
	 * @param string                           $operator  Operator slug.
	 * @param string                           $source_id Source field id.
	 * @param array<int, array<string, mixed>> $fields  Schema.
	 * @return bool
	 */
	private static function operator_allowed_for_source( $operator, $source_id, $fields ) {
		$source_index = self::field_index_by_id( $source_id, $fields );
		if ( null === $source_index ) {
			return false;
		}

		$source = $fields[ $source_index ];
		$type   = sanitize_key( (string) ( $source['type'] ?? '' ) );

		if ( in_array( $type, array( 'select', 'radio' ), true ) ) {
			return in_array( $operator, array( 'equals', 'not_equals', 'empty', 'not_empty' ), true );
		}

		if ( 'checkbox' === $type ) {
			$options = $source['options'] ?? array();
			if ( is_array( $options ) && count( $options ) >= 2 ) {
				return in_array( $operator, array( 'equals', 'not_equals', 'empty', 'not_empty' ), true );
			}
			return in_array( $operator, array( 'empty', 'not_empty', 'equals', 'not_equals' ), true );
		}

		if ( 'number' === $type ) {
			return in_array(
				$operator,
				array(
					'equals',
					'not_equals',
					'empty',
					'not_empty',
					'greater_than',
					'greater_than_or_equal',
					'less_than',
					'less_than_or_equal',
				),
				true
			);
		}

		return in_array( $operator, array( 'equals', 'not_equals', 'contains', 'not_contains', 'empty', 'not_empty' ), true );
	}

	/**
	 * @param string                           $field_id Field id.
	 * @param array<int, array<string, mixed>> $fields   Schema.
	 * @return int|null
	 */
	private static function field_index_by_id( $field_id, $fields ) {
		foreach ( $fields as $index => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			if ( sanitize_key( (string) ( $field['id'] ?? '' ) ) === $field_id ) {
				return (int) $index;
			}
		}

		return null;
	}

	/**
	 * Step index (0-based) for a field index in a multi-step schema.
	 *
	 * @param int                              $field_index Field index in flat schema.
	 * @param array<int, array<string, mixed>> $fields      Schema.
	 * @return int
	 */
	private static function source_step_index( $field_index, $fields ) {
		$step = 0;

		for ( $i = 0; $i < $field_index; $i++ ) {
			$field = $fields[ $i ] ?? null;
			if ( ! is_array( $field ) ) {
				continue;
			}
			if ( 'page_break' === ( $field['type'] ?? '' ) ) {
				++$step;
			}
		}

		return $step;
	}
}
