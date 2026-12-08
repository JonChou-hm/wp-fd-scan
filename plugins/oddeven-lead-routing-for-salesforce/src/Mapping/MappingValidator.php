<?php
/**
 * Checks a field mapping against what Salesforce will actually accept.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Mapping;

use OddevenLeadRouting\DTO\Feed;

defined( 'ABSPATH' ) || exit;

/**
 * Refuses a mapping that cannot succeed, at the moment somebody writes it.
 *
 * The case this exists for, from a live client install: a free-text form field was
 * mapped to `Lead.Salutation`, which is a restricted picklist. The mapping saved
 * without complaint, Salesforce answered every post with HTTP 200, and every record
 * was rejected. The plugin in use logged it as "entry created TRUE". Nobody noticed
 * until somebody went looking in Salesforce for leads that were never there.
 *
 * Salesforce knows all of this in advance -- `describe()` reports which fields are
 * restricted picklists and exactly which values they accept. So the check belongs at
 * mapping time, where the person who can fix it is looking at the thing that is wrong.
 * Validating at send time means finding out from an empty report a week later.
 *
 * Two severities, and the distinction is load bearing:
 *
 * - **Blocking.** The mapping cannot work for any submission. A fixed value that is
 *   not in a restricted picklist will be rejected every time, so saving it is saving a
 *   feed that is guaranteed to fail.
 * - **Warning.** The mapping may work. A form field pointed at a restricted picklist
 *   depends on what the visitor types, which we cannot know here -- but the
 *   administrator should be told that Salesforce will reject anything unexpected.
 */
final class MappingValidator {

	/**
	 * Check a feed's mapping against an object description.
	 *
	 * @param Feed                                $feed   Feed to check.
	 * @param array<string, array<string, mixed>> $fields Field descriptions keyed by API name.
	 * @return array{blocking: array<int, string>, warnings: array<int, string>}
	 */
	public static function check( Feed $feed, array $fields ): array {
		$blocking = array();
		$warnings = array();

		foreach ( $feed->get_mapping() as $target => $rule ) {
			$target = (string) $target;

			if ( '' === $target ) {
				continue;
			}

			$field = self::field( $target, $fields );

			if ( null === $field ) {
				$blocking[] = sprintf(
					/* translators: 1: Salesforce field name, 2: Salesforce object name. */
					__( '"%1$s" is not a field you can write to on %2$s. Check the API name in Salesforce — a custom field needs its __c suffix, and formula, rollup and autonumber fields cannot be written to at all.', 'oddeven-lead-routing-for-salesforce' ),
					$target,
					(string) $feed->get_sobject()
				);

				continue;
			}

			$source = self::source_of( $rule );
			$value  = self::value_of( $rule );

			if ( empty( $field['restricted'] ) || array() === ( $field['values'] ?? array() ) ) {
				self::check_length( $field, $source, $value, $target, $blocking );

				continue;
			}

			$values = array_map( 'strval', (array) $field['values'] );

			// A fixed value is decidable now, so it is decided now.
			if ( 'literal' === $source ) {
				if ( '' !== $value && ! in_array( $value, $values, true ) ) {
					$blocking[] = sprintf(
						/* translators: 1: Salesforce field label, 2: the value entered, 3: comma separated accepted values. */
						__( '%1$s only accepts specific values, and "%2$s" is not one of them. Salesforce would reject every record. Accepted: %3$s', 'oddeven-lead-routing-for-salesforce' ),
						self::label( $field ),
						$value,
						implode( ', ', $values )
					);
				}

				continue;
			}

			// A form field cannot be decided now, so the administrator is told what
			// Salesforce will accept and left to decide.
			$warnings[] = sprintf(
				/* translators: 1: Salesforce field label, 2: comma separated accepted values. */
				__( '%1$s only accepts specific values. Anything else this form sends will be rejected by Salesforce. Accepted: %2$s', 'oddeven-lead-routing-for-salesforce' ),
				self::label( $field ),
				implode( ', ', $values )
			);
		}

		$warnings = array_merge( $warnings, self::missing_required( $feed, $fields ) );

		return array(
			'blocking' => $blocking,
			'warnings' => $warnings,
		);
	}

	/**
	 * Required fields the mapping does not cover.
	 *
	 * A warning rather than a blocker at save time, because a feed is often saved
	 * half-built. It becomes a blocker on activation, where it is checked separately:
	 * a form that is live and missing a required field fails every submission.
	 *
	 * @param Feed                                $feed   Feed.
	 * @param array<string, array<string, mixed>> $fields Field descriptions.
	 * @return array<int, string>
	 */
	public static function missing_required( Feed $feed, array $fields ): array {
		$mapped  = array();
		$missing = array();

		foreach ( array_keys( $feed->get_mapping() ) as $target ) {
			$mapped[] = strtolower( (string) $target );
		}

		foreach ( $fields as $field ) {
			if ( empty( $field['required'] ) ) {
				continue;
			}

			$name = isset( $field['name'] ) ? (string) $field['name'] : '';

			if ( '' === $name || in_array( strtolower( $name ), $mapped, true ) ) {
				continue;
			}

			$missing[] = sprintf(
				/* translators: 1: Salesforce field label, 2: Salesforce field API name. */
				__( 'Salesforce requires %1$s (%2$s) and nothing is mapped to it. Every submission will be rejected until something is.', 'oddeven-lead-routing-for-salesforce' ),
				self::label( $field ),
				$name
			);
		}

		return $missing;
	}

	/**
	 * Whether a feed is safe to switch on.
	 *
	 * @param Feed                                $feed   Feed.
	 * @param array<string, array<string, mixed>> $fields Field descriptions.
	 * @return array<int, string> Reasons it cannot be activated, empty when it can.
	 */
	public static function blockers_for_activation( Feed $feed, array $fields ): array {
		$checked = self::check( $feed, $fields );

		return array_merge( $checked['blocking'], self::missing_required( $feed, $fields ) );
	}

	/**
	 * A value longer than the field allows will be rejected every time.
	 *
	 * @param array<string, mixed> $field    Field description.
	 * @param string               $source   Mapping source.
	 * @param string               $value    Mapping value.
	 * @param string               $target   Salesforce field name.
	 * @param array<int, string>   $blocking Blocking problems, appended to.
	 * @return void
	 */
	private static function check_length( array $field, string $source, string $value, string $target, array &$blocking ): void {
		$length = isset( $field['length'] ) ? (int) $field['length'] : 0;

		if ( 'literal' !== $source || $length <= 0 || mb_strlen( $value ) <= $length ) {
			return;
		}

		$blocking[] = sprintf(
			/* translators: 1: Salesforce field label, 2: maximum length. */
			__( 'The fixed value for %1$s is longer than Salesforce allows (%2$d characters), so every record would be rejected.', 'oddeven-lead-routing-for-salesforce' ),
			self::label( $field ),
			$length
		);

		unset( $target );
	}

	/**
	 * Find a field description, matched case-insensitively.
	 *
	 * @param string                              $target Salesforce field name.
	 * @param array<string, array<string, mixed>> $fields Field descriptions.
	 * @return array<string, mixed>|null
	 */
	private static function field( string $target, array $fields ) {
		foreach ( $fields as $name => $field ) {
			if ( 0 === strcasecmp( (string) $name, $target ) ) {
				return $field;
			}
		}

		return null;
	}

	/**
	 * A field's label with its API name, as the editor shows it.
	 *
	 * @param array<string, mixed> $field Field description.
	 * @return string
	 */
	private static function label( array $field ): string {
		$label = isset( $field['label'] ) ? (string) $field['label'] : '';
		$name  = isset( $field['name'] ) ? (string) $field['name'] : '';

		return '' !== $label && $label !== $name ? $label . ' (' . $name . ')' : $name;
	}

	/**
	 * Mapping source for a rule.
	 *
	 * @param mixed $rule Mapping rule.
	 * @return string
	 */
	private static function source_of( $rule ): string {
		if ( is_array( $rule ) && isset( $rule['source'] ) && is_string( $rule['source'] ) ) {
			return $rule['source'];
		}

		return 'field';
	}

	/**
	 * Mapping value for a rule.
	 *
	 * @param mixed $rule Mapping rule.
	 * @return string
	 */
	private static function value_of( $rule ): string {
		if ( is_string( $rule ) ) {
			return $rule;
		}

		if ( is_array( $rule ) && isset( $rule['value'] ) && is_scalar( $rule['value'] ) ) {
			return (string) $rule['value'];
		}

		return '';
	}
}
