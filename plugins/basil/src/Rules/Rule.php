<?php
/**
 * Canonical cache rule.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

/**
 * Immutable, validated representation of a cache rule.
 */
final class Rule {

	public const SCHEMA_VERSION = 1;
	public const ACTION_CACHE   = 'cache';
	public const ACTION_BYPASS  = 'bypass';

	/**
	 * Create a canonical rule.
	 *
	 * @param string                    $id                Canonical UUID.
	 * @param int                       $creation_sequence Monotonic creation sequence.
	 * @param string                    $name              Display name.
	 * @param bool                      $enabled           Whether the rule participates.
	 * @param int                       $priority          Signed 32-bit priority.
	 * @param string                    $action            Cache or bypass action.
	 * @param array<string, mixed>|null $profile           Canonical cache profile.
	 * @param array<string, mixed>      $match_tree        Canonical match tree.
	 * @param array<string, mixed>|null $unless_tree       Canonical exclusion tree.
	 */
	public function __construct(
		public readonly string $id,
		public readonly int $creation_sequence,
		public readonly string $name,
		public readonly bool $enabled,
		public readonly int $priority,
		public readonly string $action,
		public readonly ?array $profile,
		public readonly array $match_tree,
		public readonly ?array $unless_tree
	) {
	}

	/**
	 * Return the canonical private-storage representation.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'schema_version'    => self::SCHEMA_VERSION,
			'id'                => $this->id,
			'creation_sequence' => $this->creation_sequence,
			'name'              => $this->name,
			'enabled'           => $this->enabled,
			'priority'          => $this->priority,
			'action'            => $this->action,
			'profile'           => $this->profile,
			'match'             => $this->match_tree,
			'unless'            => $this->unless_tree,
		);
	}
}
