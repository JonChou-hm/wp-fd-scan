<?php
/**
 * A validated builder document.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Document;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object. Only DocumentValidator creates documents from user
 * input, so code that receives a Document can trust its structure.
 *
 * Node shape: { id: string, type: string, settings: array, classes: string[], children: Node[] }
 */
final class Document {

	/**
	 * Constructor.
	 *
	 * @param int                              $schema_version Document format version.
	 * @param array<int, array<string, mixed>> $nodes          Top-level nodes.
	 */
	public function __construct(
		private readonly int $schema_version,
		private readonly array $nodes
	) {}

	/**
	 * Document format version.
	 */
	public function schema_version(): int {
		return $this->schema_version;
	}

	/**
	 * Top-level nodes.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function nodes(): array {
		return $this->nodes;
	}

	/**
	 * Array form, as stored and as sent to the editor.
	 *
	 * @return array{version: int, nodes: array<int, array<string, mixed>>}
	 */
	public function to_array(): array {
		return array(
			'version' => $this->schema_version,
			'nodes'   => $this->nodes,
		);
	}
}
