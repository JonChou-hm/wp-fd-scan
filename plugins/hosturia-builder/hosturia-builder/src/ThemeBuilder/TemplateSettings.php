<?php
/**
 * Sanitizes a template's settings (type, active, priority, conditions).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder;

use Hosturia\Builder\Core\Config;
use Hosturia\Builder\ThemeBuilder\Conditions\ConditionRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Settings shape:
 * { type: "header", active: true, priority: 10,
 *   conditions: [ { rule: "include"|"exclude", condition: "singular_post_type", subject: "page", object_id: 0 } ] }
 *
 * Unknown conditions, subjects that do not exist (post types, taxonomies, roles)
 * and malformed values are dropped.
 */
final class TemplateSettings {

	/**
	 * Constructor.
	 *
	 * @param TemplateTypeRegistry $types      Template types.
	 * @param ConditionRegistry    $conditions Conditions.
	 */
	public function __construct(
		private readonly TemplateTypeRegistry $types,
		private readonly ConditionRegistry $conditions
	) {}

	/**
	 * Default settings for a type.
	 *
	 * @param string $type Template type.
	 * @return array<string, mixed>
	 */
	public function defaults( string $type ): array {
		return array(
			'type'       => $type,
			'active'     => true,
			'priority'   => (int) Config::get( 'templates.default_priority' ),
			'conditions' => array(),
		);
	}

	/**
	 * Sanitize settings. Returns null when the type is unknown.
	 *
	 * @param mixed $raw Raw settings.
	 * @return array<string, mixed>|null
	 */
	public function sanitize( mixed $raw ): ?array {
		$raw  = is_array( $raw ) ? $raw : array();
		$type = (string) ( $raw['type'] ?? '' );

		if ( null === $this->types->get( $type ) ) {
			return null;
		}

		$conditions = array();
		foreach ( array_slice( (array) ( $raw['conditions'] ?? array() ), 0, (int) Config::get( 'templates.max_conditions' ) ) as $rule ) {
			$clean = $this->condition( is_array( $rule ) ? $rule : array() );
			if ( null !== $clean ) {
				$conditions[] = $clean;
			}
		}

		return array(
			'type'       => $type,
			'active'     => ! empty( $raw['active'] ),
			'priority'   => max( 0, min( 100, (int) ( $raw['priority'] ?? Config::get( 'templates.default_priority' ) ) ) ),
			'conditions' => $conditions,
			'extra'      => $this->extra( $this->types->get( $type )->fields, (array) ( $raw['extra'] ?? array() ) ),
		);
	}

	/**
	 * Values of a type's extra fields (popup triggers, ...), each checked
	 * against its field definition; missing values get the default.
	 *
	 * @param array<int, array<string, mixed>> $fields Field definitions.
	 * @param array<string, mixed>             $raw    Raw values.
	 * @return array<string, mixed>
	 */
	private function extra( array $fields, array $raw ): array {
		$clean = array();

		foreach ( $fields as $field ) {
			$id      = (string) ( $field['id'] ?? '' );
			$default = $field['default'] ?? null;
			$value   = $raw[ $id ] ?? $default;
			$value   = is_scalar( $value ) ? $value : $default;

			$clean[ $id ] = match ( (string) ( $field['type'] ?? 'text' ) ) {
				'select' => array_key_exists( (string) $value, (array) ( $field['options'] ?? array() ) ) ? (string) $value : $default,
				'number' => max( (int) ( $field['min'] ?? 0 ), min( (int) ( $field['max'] ?? PHP_INT_MAX ), (int) $value ) ),
				'toggle' => (bool) $value,
				default  => mb_substr( sanitize_text_field( (string) $value ), 0, 200 ),
			};
		}

		return $clean;
	}

	/**
	 * One rule.
	 *
	 * @param array<string, mixed> $rule Raw rule.
	 * @return array{rule: string, condition: string, subject: string, object_id: int}|null
	 */
	private function condition( array $rule ): ?array {
		$condition = $this->conditions->get( (string) ( $rule['condition'] ?? '' ) );
		if ( null === $condition ) {
			return null;
		}

		$description = $condition->to_array();
		$subject     = $this->subject( (string) $description['subject'], is_scalar( $rule['subject'] ?? '' ) ? (string) ( $rule['subject'] ?? '' ) : '' );
		if ( null === $subject ) {
			return null;
		}

		return array(
			'rule'      => 'exclude' === ( $rule['rule'] ?? '' ) ? 'exclude' : 'include',
			'condition' => $condition->id(),
			'subject'   => $subject,
			'object_id' => '' === $description['object'] ? 0 : absint( $rule['object_id'] ?? 0 ),
		);
	}

	/**
	 * Validate a subject for its kind; null when invalid.
	 *
	 * @param string $kind  Subject kind.
	 * @param string $value Raw value.
	 */
	private function subject( string $kind, string $value ): ?string {
		$value = sanitize_text_field( $value );

		$valid = match ( $kind ) {
			''              => true,
			'post_type'     => post_type_exists( $value ),
			'taxonomy'      => taxonomy_exists( $value ),
			'role'          => null !== get_role( $value ),
			'logged'        => in_array( $value, array( 'in', 'out' ), true ),
			'language'      => 1 === preg_match( '/^[a-z]{2,3}(?:[_-][A-Za-z]{2,4})?$/', $value ),
			'page_template' => '' === $value || 1 === preg_match( '/^[A-Za-z0-9_\-\/.]{1,100}\.php$/', $value ),
			default         => '' !== $value && 1 === preg_match( '/^[A-Za-z0-9_\-\/.]{1,100}$/', $value ),
		};

		return $valid ? ( '' === $kind ? '' : $value ) : null;
	}
}
