<?php
/**
 * Field mapping and conditional logic.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Mapping;

use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\DTO\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a submission into a Salesforce payload, according to a feed.
 *
 * Deliberately knows nothing about HTTP or about any particular sObject: it produces
 * an array of Salesforce field names to values, and whatever transport is configured
 * decides how to send it. The same mapping therefore feeds the REST API and the
 * Web-to-Lead endpoint without change.
 *
 * ## Mapping format
 *
 * ```json
 * {
 *   "LastName":  { "source": "field",   "value": "your-name" },
 *   "Email":     { "source": "field",   "value": "your-email" },
 *   "LeadSource":{ "source": "literal", "value": "Website" },
 *   "Referrer":  { "source": "context", "value": "page_url" }
 * }
 * ```
 *
 * A bare string is shorthand for `{ "source": "field", "value": "<string>" }`.
 *
 * Empty values are omitted rather than sent as empty strings, because sending an
 * empty string to Salesforce overwrites a populated field with nothing.
 *
 * ## Conditions
 *
 * ```json
 * { "logic": "all", "rules": [ { "field": "country", "operator": "is", "value": "UK" } ] }
 * ```
 *
 * A feed with no rules always runs.
 */
final class MappingEngine {

	/**
	 * Build the Salesforce payload for one submission.
	 *
	 * @param Submission $submission Captured submission.
	 * @param Feed       $feed       Feed describing the mapping.
	 * @return array<string, string> Salesforce field name to value.
	 */
	public function map( Submission $submission, Feed $feed ): array {
		$payload = array();

		foreach ( $feed->get_mapping() as $target => $rule ) {
			$target = (string) $target;

			if ( '' === $target ) {
				continue;
			}

			$value = $this->resolve( $submission, $rule );

			// An empty value is not sent. Sending one would overwrite a populated
			// Salesforce field with nothing, which is worse than leaving it alone.
			if ( '' === $value ) {
				continue;
			}

			$payload[ $target ] = $value;
		}

		return $payload;
	}

	/**
	 * Whether a feed's conditions allow this submission through.
	 *
	 * @param Submission $submission Captured submission.
	 * @param Feed       $feed       Feed describing the conditions.
	 * @return bool
	 */
	public function matches( Submission $submission, Feed $feed ): bool {
		$conditions = $feed->get_conditions();
		$rules      = isset( $conditions['rules'] ) && is_array( $conditions['rules'] ) ? $conditions['rules'] : array();

		if ( array() === $rules ) {
			return true;
		}

		$require_all = 'any' !== ( isset( $conditions['logic'] ) && is_string( $conditions['logic'] )
			? strtolower( $conditions['logic'] )
			: 'all' );

		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}

			$passed = $this->evaluate( $submission, $rule );

			if ( $require_all && ! $passed ) {
				return false;
			}

			if ( ! $require_all && $passed ) {
				return true;
			}
		}

		return $require_all;
	}

	/**
	 * Resolve one mapping rule to a string.
	 *
	 * @param Submission $submission Captured submission.
	 * @param mixed      $rule       Mapping rule, or a field key as shorthand.
	 * @return string
	 */
	private function resolve( Submission $submission, $rule ): string {
		if ( is_string( $rule ) ) {
			return $this->field_value( $submission, $rule );
		}

		if ( ! is_array( $rule ) ) {
			return '';
		}

		$source = isset( $rule['source'] ) && is_string( $rule['source'] ) ? $rule['source'] : 'field';
		$value  = isset( $rule['value'] ) && is_scalar( $rule['value'] ) ? (string) $rule['value'] : '';

		switch ( $source ) {
			case 'literal':
				$resolved = $value;
				break;

			case 'context':
				$resolved = $submission->get_context_value( $value );
				break;

			case 'template':
				$resolved = $this->render_template( $submission, $value );
				break;

			case 'field':
			default:
				$resolved = $this->field_value( $submission, $value );
				break;
		}

		return self::translate( $resolved, $rule );
	}

	/**
	 * Render a value built from several fields, with fallbacks.
	 *
	 * A template is literal text with `{key}` placeholders, where a key is a form
	 * field key or a context key. Alternatives are separated by `||` and tried left
	 * to right: the first whose placeholders yield at least one non-empty value wins,
	 * and an alternative with no placeholders at all is a fixed last resort. So
	 * `{company}||{first_name} {last_name}||Individual` sends the company when the
	 * form has one, the person's name when it does not, and "Individual" when it has
	 * neither -- which is what a Lead's mandatory Company field needs from a form
	 * that mostly hears from individuals.
	 *
	 * Whitespace is collapsed, so an empty middle name does not leave a double space.
	 *
	 * @param Submission $submission Captured submission.
	 * @param string     $template   The template.
	 * @return string Empty when no alternative produced anything.
	 */
	private function render_template( Submission $submission, string $template ): string {
		foreach ( explode( '||', $template ) as $alternative ) {
			$filled   = false;
			$rendered = preg_replace_callback(
				'/\{([^{}]+)\}/',
				function ( array $found ) use ( $submission, &$filled ): string {
					$key   = trim( $found[1] );
					$value = $this->field_value( $submission, $key );

					if ( '' === $value ) {
						$value = trim( $submission->get_context_value( $key ) );
					}

					if ( '' !== $value ) {
						$filled = true;
					}

					return $value;
				},
				$alternative
			);

			if ( ! is_string( $rendered ) ) {
				continue;
			}

			$has_placeholders = false !== strpos( $alternative, '{' );
			$rendered         = trim( (string) preg_replace( '/\s+/u', ' ', $rendered ) );

			if ( ( $filled || ! $has_placeholders ) && '' !== $rendered ) {
				return $rendered;
			}
		}

		return '';
	}

	/**
	 * The field and context keys a template refers to.
	 *
	 * @param string $template The template.
	 * @return array<int, string>
	 */
	public static function template_keys( string $template ): array {
		preg_match_all( '/\{([^{}]+)\}/', $template, $matches );

		return array_values( array_unique( array_map( 'trim', $matches[1] ) ) );
	}

	/**
	 * Apply a rule's value map, where it has one.
	 *
	 * Restricted picklists accept a fixed set of values and reject everything else,
	 * silently on Web-to-Lead and loudly on REST. A form almost never offers exactly
	 * those strings -- a radio button says "Call me", the picklist says "Phone" -- so
	 * without a translation step the only options are editing the form to match
	 * Salesforce or watching records be rejected. That gap is why somebody was able to
	 * point a free-text field at a restricted picklist in the first place.
	 *
	 * An explicit empty target means "send nothing for this", which is different from
	 * having no entry: no entry passes the value through unchanged.
	 *
	 * @param string $value Resolved value.
	 * @param mixed  $rule  Mapping rule.
	 * @return string
	 */
	private static function translate( string $value, $rule ): string {
		if ( ! is_array( $rule ) || ! isset( $rule['values'] ) || ! is_array( $rule['values'] ) ) {
			return $value;
		}

		foreach ( $rule['values'] as $from => $to ) {
			if ( 0 === strcasecmp( (string) $from, $value ) ) {
				return is_scalar( $to ) ? (string) $to : '';
			}
		}

		return $value;
	}

	/**
	 * Flattened value of one submitted field.
	 *
	 * @param Submission $submission Captured submission.
	 * @param string     $key        Field key.
	 * @return string
	 */
	private function field_value( Submission $submission, string $key ): string {
		$field = $submission->get_field( $key );

		return null === $field ? '' : trim( $field->to_string() );
	}

	/**
	 * Evaluate one condition rule.
	 *
	 * @param Submission           $submission Captured submission.
	 * @param array<string, mixed> $rule       Condition rule.
	 * @return bool
	 */
	private function evaluate( Submission $submission, array $rule ): bool {
		$key      = isset( $rule['field'] ) && is_string( $rule['field'] ) ? $rule['field'] : '';
		$operator = isset( $rule['operator'] ) && is_string( $rule['operator'] ) ? $rule['operator'] : 'is';
		$expected = isset( $rule['value'] ) && is_scalar( $rule['value'] ) ? (string) $rule['value'] : '';
		$actual   = $this->field_value( $submission, $key );

		switch ( $operator ) {
			case 'is_not':
				return 0 !== strcasecmp( $actual, $expected );

			case 'contains':
				return '' !== $expected && false !== stripos( $actual, $expected );

			case 'not_contains':
				return '' === $expected || false === stripos( $actual, $expected );

			case 'empty':
				return '' === $actual;

			case 'not_empty':
				return '' !== $actual;

			case 'is':
			default:
				return 0 === strcasecmp( $actual, $expected );
		}
	}
}
