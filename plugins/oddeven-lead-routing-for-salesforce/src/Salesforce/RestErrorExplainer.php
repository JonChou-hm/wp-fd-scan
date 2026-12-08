<?php
/**
 * Turns a Salesforce rejection into something a site administrator can act on.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Salesforce;

use OddevenLeadRouting\DTO\Feed;

defined( 'ABSPATH' ) || exit;

/**
 * Explains a Salesforce error in terms of the feed that caused it.
 *
 * Salesforce's own messages are written for a developer holding the request body.
 * `INVALID_FIELD: No such column 'Phone__c' on entity 'Lead'` tells that reader
 * everything and tells a site administrator nothing: they never see the request, they
 * see a feed with a list of mapping rows, and the actionable fact is *which row is
 * wrong*. So the field name is pulled out of the error and looked up in the mapping,
 * and the message names the row.
 *
 * Where Salesforce's message is the useful one -- a validation rule the org's own
 * administrator wrote, a duplicate rule -- it is preserved verbatim and framed rather
 * than replaced. Rewriting an org's custom error text would discard the only part
 * that was written for this situation.
 */
final class RestErrorExplainer {

	/**
	 * Explain a rejection.
	 *
	 * @param string            $sf_code  Salesforce error code, uppercase.
	 * @param string            $message  Salesforce message.
	 * @param array<int, mixed> $fields   Field names Salesforce blamed.
	 * @param Feed              $feed     Feed that produced the request.
	 * @return string
	 */
	public static function explain( string $sf_code, string $message, array $fields, Feed $feed ): string {
		$named = self::field_names( $fields );

		if ( array() === $named ) {
			$parsed = self::field_from_message( $message );

			if ( '' !== $parsed ) {
				$named = array( $parsed );
			}
		}

		switch ( strtoupper( $sf_code ) ) {
			case 'INVALID_FIELD':
			case 'INVALID_FIELD_FOR_INSERT_UPDATE':
				return self::invalid_field( $named, $feed, $message );

			case 'REQUIRED_FIELD_MISSING':
				return self::required_field( $named, $feed, $message );

			case 'FIELD_CUSTOM_VALIDATION_EXCEPTION':
				return self::validation_rule( $named, $feed, $message );

			case 'DUPLICATES_DETECTED':
				return self::duplicates( $message );

			case 'INVALID_TYPE':
			case 'NOT_FOUND':
				return self::invalid_type( $feed, $message );

			case 'INSUFFICIENT_ACCESS_ON_CROSS_REFERENCE_ENTITY':
			case 'INSUFFICIENT_ACCESS_OR_READONLY':
				return self::insufficient_access( $named, $feed, $message );

			case 'STRING_TOO_LONG':
				return self::too_long( $named, $feed, $message );

			default:
				return '' !== $message
					? $message
					: __( 'Salesforce rejected the record.', 'oddeven-lead-routing-for-salesforce' );
		}
	}

	/**
	 * A Salesforce field that does not exist.
	 *
	 * @param array<int, string> $named   Blamed field names.
	 * @param Feed               $feed    Feed that produced the request.
	 * @param string             $message Salesforce message.
	 * @return string
	 */
	private static function invalid_field( array $named, Feed $feed, string $message ): string {
		if ( array() === $named ) {
			return sprintf(
				/* translators: 1: Salesforce object name, 2: Salesforce's own message. */
				__( 'Salesforce does not recognise one of the fields this form maps onto %1$s. Check the Salesforce field names in the field mapping against the object in Setup. Salesforce said: %2$s', 'oddeven-lead-routing-for-salesforce' ),
				(string) $feed->get_sobject(),
				$message
			);
		}

		$parts = array();

		foreach ( $named as $field ) {
			$parts[] = self::describe_row( $field, $feed );
		}

		return sprintf(
			/* translators: 1: Salesforce object, 2: description of the offending mapping rows. */
			__( 'Salesforce has no such field on %1$s. Fix the Salesforce field name in the field mapping — it must be the API name from Setup, including the __c suffix on a custom field. %2$s', 'oddeven-lead-routing-for-salesforce' ),
			(string) $feed->get_sobject(),
			implode( ' ', $parts )
		);
	}

	/**
	 * A field Salesforce requires and the mapping did not supply.
	 *
	 * @param array<int, string> $named   Blamed field names.
	 * @param Feed               $feed    Feed that produced the request.
	 * @param string             $message Salesforce message.
	 * @return string
	 */
	private static function required_field( array $named, Feed $feed, string $message ): string {
		if ( array() === $named ) {
			return $message;
		}

		$parts = array();

		foreach ( $named as $field ) {
			if ( self::has_row( $field, $feed ) ) {
				$parts[] = sprintf(
					/* translators: 1: Salesforce field name, 2: what the mapping row reads from. */
					__( '%1$s is mapped from %2$s, but that produced no value for this submission — the form field may have been left empty.', 'oddeven-lead-routing-for-salesforce' ),
					$field,
					self::source_label( $field, $feed )
				);
				continue;
			}

			$parts[] = sprintf(
				/* translators: %s: Salesforce field name. */
				__( '%s has no mapping row at all — add one, using a fixed value if the form does not collect it.', 'oddeven-lead-routing-for-salesforce' ),
				$field
			);
		}

		return sprintf(
			/* translators: 1: Salesforce object, 2: per field explanation. */
			__( 'Salesforce requires fields this submission did not provide on %1$s. %2$s', 'oddeven-lead-routing-for-salesforce' ),
			(string) $feed->get_sobject(),
			implode( ' ', $parts )
		);
	}

	/**
	 * A validation rule written by the org's own administrator.
	 *
	 * @param array<int, string> $named   Blamed field names.
	 * @param Feed               $feed    Feed that produced the request.
	 * @param string             $message Salesforce message.
	 * @return string
	 */
	private static function validation_rule( array $named, Feed $feed, string $message ): string {
		$where = array() === $named
			? ''
			: ' ' . implode(
				' ',
				array_map(
					static function ( string $field ) use ( $feed ): string {
						return self::describe_row( $field, $feed );
					},
					$named
				)
			);

		return sprintf(
			/* translators: 1: the org's own validation message, 2: description of the mapping row. */
			__( 'A validation rule in your Salesforce org rejected this record. The rule says: "%1$s". Somebody configured that rule in Salesforce; it is not a Oddeven Lead Routing setting. Either change the rule in Setup, or change what this connected form sends.%2$s', 'oddeven-lead-routing-for-salesforce' ),
			$message,
			$where
		);
	}

	/**
	 * A duplicate rule matched an existing record.
	 *
	 * @param string $message Salesforce message.
	 * @return string
	 */
	private static function duplicates( string $message ): string {
		return sprintf(
			/* translators: %s: Salesforce's own message. */
			__( 'A duplicate rule in your Salesforce org blocked this record because it matches one that already exists. Nobody has lost a lead — the existing record is still there. Adjust the duplicate rule in Setup if new submissions should be allowed through. Salesforce said: %s', 'oddeven-lead-routing-for-salesforce' ),
			$message
		);
	}

	/**
	 * The object itself does not exist or is not reachable.
	 *
	 * @param Feed   $feed    Feed that produced the request.
	 * @param string $message Salesforce message.
	 * @return string
	 */
	private static function invalid_type( Feed $feed, string $message ): string {
		return sprintf(
			/* translators: 1: Salesforce object name, 2: Salesforce's own message. */
			__( 'Salesforce does not recognise the object "%1$s", or the integration user cannot see it. Check the Salesforce object on this connected form — a custom object needs its full API name including __c — and check that the Run As user on the External Client App has access to it. Salesforce said: %2$s', 'oddeven-lead-routing-for-salesforce' ),
			(string) $feed->get_sobject(),
			$message
		);
	}

	/**
	 * The integration user lacks permission on a field or object.
	 *
	 * @param array<int, string> $named   Blamed field names.
	 * @param Feed               $feed    Feed that produced the request.
	 * @param string             $message Salesforce message.
	 * @return string
	 */
	private static function insufficient_access( array $named, Feed $feed, string $message ): string {
		$where = array() === $named
			? ''
			: ' ' . implode(
				' ',
				array_map(
					static function ( string $field ) use ( $feed ): string {
						return self::describe_row( $field, $feed );
					},
					$named
				)
			);

		return sprintf(
			/* translators: 1: Salesforce object, 2: mapping row description, 3: Salesforce's own message. */
			__( 'The Salesforce user this connection runs as does not have permission to write this record on %1$s.%2$s Check the Run As user on the External Client App, and its profile or permission set for field-level security. Salesforce said: %3$s', 'oddeven-lead-routing-for-salesforce' ),
			(string) $feed->get_sobject(),
			$where,
			$message
		);
	}

	/**
	 * A value longer than the Salesforce field allows.
	 *
	 * @param array<int, string> $named   Blamed field names.
	 * @param Feed               $feed    Feed that produced the request.
	 * @param string             $message Salesforce message.
	 * @return string
	 */
	private static function too_long( array $named, Feed $feed, string $message ): string {
		$where = array() === $named
			? ''
			: ' ' . implode(
				' ',
				array_map(
					static function ( string $field ) use ( $feed ): string {
						return self::describe_row( $field, $feed );
					},
					$named
				)
			);

		return sprintf(
			/* translators: 1: mapping row description, 2: Salesforce's own message. */
			__( 'A submitted value was longer than the Salesforce field allows.%1$s Either widen the field in Setup or limit the length the form accepts. Salesforce said: %2$s', 'oddeven-lead-routing-for-salesforce' ),
			$where,
			$message
		);
	}

	/**
	 * Describe the mapping row that targets a field.
	 *
	 * @param string $field Salesforce field API name.
	 * @param Feed   $feed  Feed that produced the request.
	 * @return string
	 */
	private static function describe_row( string $field, Feed $feed ): string {
		if ( ! self::has_row( $field, $feed ) ) {
			return sprintf(
				/* translators: %s: Salesforce field name. */
				__( 'No mapping row on this form targets "%s", so it may be coming from a filter or a default.', 'oddeven-lead-routing-for-salesforce' ),
				$field
			);
		}

		return sprintf(
			/* translators: 1: Salesforce field name, 2: what the mapping row reads from. */
			__( 'The mapping row for "%1$s" (%2$s) is the one to fix.', 'oddeven-lead-routing-for-salesforce' ),
			$field,
			self::source_label( $field, $feed )
		);
	}

	/**
	 * Whether the feed maps anything onto a field.
	 *
	 * @param string $field Salesforce field API name.
	 * @param Feed   $feed  Feed to inspect.
	 * @return bool
	 */
	private static function has_row( string $field, Feed $feed ): bool {
		return null !== self::rule_for( $field, $feed );
	}

	/**
	 * Human description of where a mapping row takes its value from.
	 *
	 * @param string $field Salesforce field API name.
	 * @param Feed   $feed  Feed to inspect.
	 * @return string
	 */
	private static function source_label( string $field, Feed $feed ): string {
		$rule = self::rule_for( $field, $feed );

		if ( null === $rule ) {
			return __( 'no mapping row', 'oddeven-lead-routing-for-salesforce' );
		}

		if ( is_string( $rule ) ) {
			return sprintf(
				/* translators: %s: form field key. */
				__( 'from the form field "%s"', 'oddeven-lead-routing-for-salesforce' ),
				$rule
			);
		}

		$source = isset( $rule['source'] ) && is_string( $rule['source'] ) ? $rule['source'] : 'field';
		$value  = isset( $rule['value'] ) && is_scalar( $rule['value'] ) ? (string) $rule['value'] : '';

		if ( 'literal' === $source ) {
			return sprintf(
				/* translators: %s: the fixed value configured on the mapping row. */
				__( 'a fixed value, "%s"', 'oddeven-lead-routing-for-salesforce' ),
				$value
			);
		}

		if ( 'context' === $source ) {
			return sprintf(
				/* translators: %s: context key. */
				__( 'submission context "%s"', 'oddeven-lead-routing-for-salesforce' ),
				$value
			);
		}

		return sprintf(
			/* translators: %s: form field key. */
			__( 'from the form field "%s"', 'oddeven-lead-routing-for-salesforce' ),
			$value
		);
	}

	/**
	 * The mapping rule targeting a field, matched case-insensitively.
	 *
	 * Salesforce is inconsistent about the case it echoes field names back in, and a
	 * mapping row that differs only in case is the same row to the administrator.
	 *
	 * @param string $field Salesforce field API name.
	 * @param Feed   $feed  Feed to inspect.
	 * @return array<string, mixed>|string|null
	 */
	private static function rule_for( string $field, Feed $feed ) {
		foreach ( $feed->get_mapping() as $target => $rule ) {
			if ( 0 === strcasecmp( (string) $target, $field ) ) {
				return is_array( $rule ) || is_string( $rule ) ? $rule : null;
			}
		}

		return null;
	}

	/**
	 * Normalise the `fields` array Salesforce returns.
	 *
	 * @param array<int, mixed> $fields Raw field list.
	 * @return array<int, string>
	 */
	private static function field_names( array $fields ): array {
		$named = array();

		foreach ( $fields as $field ) {
			if ( is_scalar( $field ) && '' !== trim( (string) $field ) ) {
				$named[] = trim( (string) $field );
			}
		}

		return $named;
	}

	/**
	 * Pull a field name out of a message that did not populate `fields`.
	 *
	 * INVALID_FIELD is the case that matters: it names the column in prose --
	 * "No such column 'Phone__c' on entity 'Lead'" -- and leaves `fields` empty.
	 *
	 * @param string $message Salesforce message.
	 * @return string Empty when no field name could be read.
	 */
	private static function field_from_message( string $message ): string {
		if ( 1 === preg_match( "/No such column '([^']+)'/i", $message, $matches ) ) {
			return $matches[1];
		}

		if ( 1 === preg_match( "/'([A-Za-z0-9_]+__c)'/", $message, $matches ) ) {
			return $matches[1];
		}

		return '';
	}
}
