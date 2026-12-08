<?php
/**
 * Upgrades documents saved in older formats.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Document;

defined( 'ABSPATH' ) || exit;

/**
 * Each step turns format N into N+1. A document saved in an old format is
 * upgraded in memory when it is read (so it always renders), and can be
 * saved upgraded in batches (Tools). Library items and imports are upgraded
 * before validation.
 *
 * Add-ons can add steps for their own widgets with the
 * hosturia_builder/migrations filter: [ from_version => callable( array $nodes ): array ].
 */
final class Migrator {

	/**
	 * Upgrade nodes from a format version to the current one.
	 *
	 * @param int                              $version Format of the nodes.
	 * @param array<int, array<string, mixed>> $nodes   Nodes.
	 * @return array{version: int, nodes: array<int, array<string, mixed>>}
	 */
	public static function migrate( int $version, array $nodes ): array {
		$steps = self::steps();

		while ( $version < HOSTURIA_BUILDER_SCHEMA_VERSION && isset( $steps[ $version ] ) ) {
			$nodes = (array) call_user_func( $steps[ $version ], $nodes );
			++$version;
		}

		return array(
			'version' => $version,
			'nodes'   => $nodes,
		);
	}

	/**
	 * Whether a format version is older than the current one.
	 *
	 * @param int $version Format version.
	 */
	public static function is_outdated( int $version ): bool {
		return $version < HOSTURIA_BUILDER_SCHEMA_VERSION;
	}

	/**
	 * The upgrade steps, keyed by the version they upgrade from.
	 *
	 * @return array<int, callable>
	 */
	private static function steps(): array {
		/**
		 * Document upgrade steps: [ from_version => callable( array $nodes ): array ].
		 *
		 * @param array<int, callable> $steps Steps (none yet: the format is still version 1).
		 */
		$steps = (array) apply_filters( 'hosturia_builder/migrations', array() );

		return array_filter( $steps, 'is_callable' );
	}
}
