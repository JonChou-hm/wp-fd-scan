<?php
/**
 * Declared custom forms and the field keys they have actually sent.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Adapters;

use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * The field list for a custom form, and where it comes from.
 *
 * Contact Form 7 can be asked what fields a form has. A hand built form cannot: there
 * is no form object anywhere, only whatever array a developer passes to
 * `lbsf_custom_form`. So the field list has two halves, and this class owns both.
 *
 * **Declared** fields are what an administrator entered on the Custom forms screen.
 * They exist before the form has ever been submitted, which is what makes mapping
 * configurable at setup time rather than only after the first real lead.
 *
 * **Seen** keys are what submissions actually arrived with. They are recorded because
 * the two lists disagreeing is the normal case, not an error: a developer adds a field
 * to the form and nobody updates the declaration. Surfacing the difference turns that
 * into a one click fix instead of a silent gap that is only noticed when Salesforce is
 * missing a value.
 *
 * Both live in options rather than a table. They are configuration -- a few dozen rows
 * describing forms, changed by hand -- and adding a table would make a new form
 * integration a schema change, which is exactly what the adapter boundary exists to
 * prevent.
 */
final class CustomFormRegistry {

	/**
	 * Option holding the declared forms.
	 */
	public const OPTION_FORMS = 'lbsf_custom_forms';

	/**
	 * Option holding the field keys submissions have actually carried.
	 */
	public const OPTION_SEEN = 'lbsf_custom_form_seen_fields';

	/**
	 * Most forms that may be declared.
	 *
	 * A bound rather than a product decision. The seen list is written from the front
	 * end, so an unbounded option is a way for a loop in somebody's theme to grow a
	 * row until it will not load.
	 */
	private const MAX_FORMS = 100;

	/**
	 * Most fields one form may declare.
	 */
	private const MAX_FIELDS = 200;

	/**
	 * Most unrecognised keys remembered per form.
	 */
	private const MAX_SEEN = 200;

	/**
	 * Longest accepted form id or field key.
	 */
	private const MAX_KEY_LENGTH = 64;

	/**
	 * Longest accepted human readable label.
	 */
	private const MAX_LABEL_LENGTH = 191;

	/**
	 * Is this usable as a form id or a field key?
	 *
	 * Deliberately not `sanitize_key()`, which lowercases. A form id has to match what
	 * the developer's `do_action()` call passes, character for character, or the feed
	 * silently never fires. Rejecting a bad id is recoverable; quietly rewriting one
	 * into something that no longer matches is not.
	 *
	 * @param string $key Candidate key.
	 * @return bool
	 */
	public static function is_valid_key( string $key ): bool {
		if ( '' === $key || strlen( $key ) > self::MAX_KEY_LENGTH ) {
			return false;
		}

		return 1 === preg_match( '/^[A-Za-z0-9_.\-]+$/', $key );
	}

	/**
	 * Every declared form, keyed by form id.
	 *
	 * @return array<string, array{label: string, fields: array<string, string>}>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION_FORMS, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$forms = array();

		foreach ( $stored as $form_id => $definition ) {
			$form_id = (string) $form_id;

			if ( ! self::is_valid_key( $form_id ) || ! is_array( $definition ) ) {
				continue;
			}

			$forms[ $form_id ] = array(
				'label'  => isset( $definition['label'] ) ? (string) $definition['label'] : $form_id,
				'fields' => $this->clean_fields( isset( $definition['fields'] ) && is_array( $definition['fields'] ) ? $definition['fields'] : array() ),
			);
		}

		ksort( $forms );

		return $forms;
	}

	/**
	 * One declared form.
	 *
	 * @param string $form_id Form id.
	 * @return array{label: string, fields: array<string, string>}|null Null when undeclared.
	 */
	public function get( string $form_id ): ?array {
		$forms = $this->all();

		return isset( $forms[ $form_id ] ) ? $forms[ $form_id ] : null;
	}

	/**
	 * Declare a form, or change an existing declaration.
	 *
	 * @param string                $form_id Form id, exactly as the do_action call passes it.
	 * @param string                $label   What to call it on screen.
	 * @param array<string, string> $fields  Field key to label.
	 * @return Result
	 */
	public function save( string $form_id, string $label, array $fields ): Result {
		if ( ! self::is_valid_key( $form_id ) ) {
			return Result::fail(
				'invalid_form_id',
				__( 'A form id may contain only letters, numbers, dots, hyphens and underscores, and must be 64 characters or fewer.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$forms = $this->all();

		if ( ! isset( $forms[ $form_id ] ) && count( $forms ) >= self::MAX_FORMS ) {
			return Result::fail(
				'too_many_forms',
				sprintf(
					/* translators: %d: maximum number of custom forms. */
					__( 'Only %d custom forms can be declared. Delete one you no longer use.', 'oddeven-lead-routing-for-salesforce' ),
					self::MAX_FORMS
				)
			);
		}

		$cleaned = $this->clean_fields( $fields );

		if ( count( $cleaned ) > self::MAX_FIELDS ) {
			$cleaned = array_slice( $cleaned, 0, self::MAX_FIELDS, true );
		}

		$label = trim( $label );

		$forms[ $form_id ] = array(
			'label'  => '' === $label ? $form_id : substr( $label, 0, self::MAX_LABEL_LENGTH ),
			'fields' => $cleaned,
		);

		update_option( self::OPTION_FORMS, $forms, false );

		return Result::ok( $form_id );
	}

	/**
	 * Forget a declared form.
	 *
	 * Its feeds are left alone. A feed pointing at a form nobody declares any more is
	 * still a feed that receives submissions, because the declaration describes the
	 * form rather than authorising it -- and deleting configuration on the strength of
	 * a different screen's delete button is how data disappears.
	 *
	 * @param string $form_id Form id.
	 * @return Result
	 */
	public function delete( string $form_id ): Result {
		$forms = $this->all();

		if ( ! isset( $forms[ $form_id ] ) ) {
			return Result::fail( 'unknown_form', __( 'That form is not declared.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		unset( $forms[ $form_id ] );
		update_option( self::OPTION_FORMS, $forms, false );

		$seen = $this->seen_all();

		if ( isset( $seen[ $form_id ] ) ) {
			unset( $seen[ $form_id ] );
			update_option( self::OPTION_SEEN, $seen, false );
		}

		return Result::ok( $form_id );
	}

	/**
	 * Every field a mapping may use for one form.
	 *
	 * Declared fields first, in the order they were declared, then anything real
	 * submissions have carried that nobody declared. A key that arrived is mappable
	 * whether or not it was declared -- refusing to map a value we demonstrably
	 * receive would be pedantry with a lost lead attached.
	 *
	 * @param string $form_id Form id.
	 * @return array<string, string> Field key to label.
	 */
	public function fields( string $form_id ): array {
		$declared = null === $this->get( $form_id ) ? array() : $this->get( $form_id )['fields'];

		foreach ( array_keys( $this->seen( $form_id ) ) as $key ) {
			if ( ! isset( $declared[ $key ] ) ) {
				$declared[ $key ] = $key;
			}
		}

		return $declared;
	}

	/**
	 * Keys this form has actually submitted, and when each was first seen.
	 *
	 * @param string $form_id Form id.
	 * @return array<string, string> Field key to first seen UTC datetime.
	 */
	public function seen( string $form_id ): array {
		$all = $this->seen_all();

		return isset( $all[ $form_id ] ) ? $all[ $form_id ] : array();
	}

	/**
	 * Keys that have arrived but were never declared.
	 *
	 * This is the list the Custom forms screen offers to adopt in one click.
	 *
	 * @param string $form_id Form id.
	 * @return array<string, string> Field key to first seen UTC datetime.
	 */
	public function undeclared( string $form_id ): array {
		$declared = null === $this->get( $form_id ) ? array() : $this->get( $form_id )['fields'];

		return array_diff_key( $this->seen( $form_id ), $declared );
	}

	/**
	 * Note the field keys a submission arrived with.
	 *
	 * Called from the front end, inside somebody else's form handler, so it writes
	 * only when there is genuinely something new. In the steady state -- the same form
	 * submitting the same fields all day -- this is one option read and no write.
	 *
	 * @param string            $form_id Form id.
	 * @param array<int|string> $keys    Field keys carried by the submission.
	 * @return void
	 */
	public function record_seen( string $form_id, array $keys ): void {
		if ( ! self::is_valid_key( $form_id ) ) {
			return;
		}

		$all   = $this->seen_all();
		$known = isset( $all[ $form_id ] ) ? $all[ $form_id ] : array();
		$added = false;
		$now   = gmdate( 'Y-m-d H:i:s' );

		foreach ( $keys as $key ) {
			$key = (string) $key;

			if ( isset( $known[ $key ] ) || ! self::is_valid_key( $key ) ) {
				continue;
			}

			if ( count( $known ) >= self::MAX_SEEN ) {
				break;
			}

			$known[ $key ] = $now;
			$added         = true;
		}

		if ( ! $added ) {
			return;
		}

		if ( ! isset( $all[ $form_id ] ) && count( $all ) >= self::MAX_FORMS ) {
			return;
		}

		$all[ $form_id ] = $known;

		update_option( self::OPTION_SEEN, $all, false );
	}

	/**
	 * Add undeclared keys to a form's declaration.
	 *
	 * @param string             $form_id Form id.
	 * @param array<int, string> $keys  Keys to adopt.
	 * @return Result
	 */
	public function adopt( string $form_id, array $keys ): Result {
		$form = $this->get( $form_id );

		if ( null === $form ) {
			return Result::fail( 'unknown_form', __( 'That form is not declared.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		$seen   = $this->seen( $form_id );
		$fields = $form['fields'];

		foreach ( $keys as $key ) {
			$key = (string) $key;

			if ( ! isset( $seen[ $key ] ) || isset( $fields[ $key ] ) ) {
				continue;
			}

			$fields[ $key ] = $key;
		}

		return $this->save( $form_id, $form['label'], $fields );
	}

	/**
	 * Every form that has ever submitted, declared or not.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function seen_all(): array {
		$stored = get_option( self::OPTION_SEEN, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$seen = array();

		foreach ( $stored as $form_id => $keys ) {
			$form_id = (string) $form_id;

			if ( ! self::is_valid_key( $form_id ) || ! is_array( $keys ) ) {
				continue;
			}

			$clean = array();

			foreach ( $keys as $key => $first_seen ) {
				$key = (string) $key;

				if ( self::is_valid_key( $key ) ) {
					$clean[ $key ] = (string) $first_seen;
				}
			}

			$seen[ $form_id ] = $clean;
		}

		return $seen;
	}

	/**
	 * Drop anything that cannot be a field, and cap the labels.
	 *
	 * @param array<int|string, mixed> $fields Raw field map.
	 * @return array<string, string>
	 */
	private function clean_fields( array $fields ): array {
		$clean = array();

		foreach ( $fields as $key => $label ) {
			$key = (string) $key;

			if ( ! self::is_valid_key( $key ) ) {
				continue;
			}

			$label = is_scalar( $label ) ? trim( (string) $label ) : '';

			$clean[ $key ] = '' === $label ? $key : substr( $label, 0, self::MAX_LABEL_LENGTH );
		}

		return $clean;
	}
}
