<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager;

defined( 'ABSPATH' ) || exit;

final class OwnerResolver {
	public const MIN_NEEDLE = 4;
	public const OWN_PREFIX = 'tablewright_dm_';
	public const OWN_SLUG   = 'tablewright-database-manager';

	public static function isOwn( string $name ): bool {
		return str_starts_with( $name, self::OWN_PREFIX ) || str_starts_with( $name, 'tablewright_trash_' );
	}

	/**
	 * @param string                              $needle   The group prefix or table name that was searched for.
	 * @param list<string>                        $refs     Source keys whose code mentions the needle.
	 * @param array<string,array{active:bool}>    $sources  Installed sources by key (plugin:slug, theme:slug, mu:file).
	 * @param bool                                $analysed False when the needle was not part of the code search.
	 * @param bool                                $complete True when every source was searched in full.
	 * @param array{slug:string,name:string}|null $listed   The plugin the shipped dataset says uses this name.
	 */
	public static function resolve( string $needle, array $refs, array $sources, bool $analysed, bool $complete, ?array $listed = null ): Owner {
		if ( self::isOwn( $needle ) ) {
			return new Owner(
				Owner::ACTIVE,
				self::OWN_SLUG,
				array(
					array(
						'type'   => 'code_reference',
						'detail' => 'This plugin stores it.',
					),
				),
				'high'
			);
		}
		if ( strlen( $needle ) < self::MIN_NEEDLE || ! $analysed ) {
			return Owner::unknown();
		}
		// Core first: if WordPress itself uses the name, leaving it alone is the safe mistake.
		if ( in_array( 'core', $refs, true ) ) {
			return new Owner(
				Owner::CORE,
				'WordPress',
				array(
					array(
						'type'   => 'core_catalog',
						'detail' => 'WordPress core code uses this name.',
					),
				),
				'high'
			);
		}
		$hits  = array_values( array_filter( $refs, static fn( string $key ): bool => isset( $sources[ $key ] ) ) );
		$total = count( $hits );
		// Other plugins often mention a popular plugin's names for compatibility (Complianz reads Elementor's settings).
		// When none of the mentions is from a related plugin and the known owner is not installed, the mentions are not ownership.
		if ( $total > 0 && null !== $listed && ! isset( $sources[ 'plugin:' . $listed['slug'] ] ) ) {
			$related = array_filter( $hits, static fn( string $key ): bool => self::related( (string) substr( $key, (int) strpos( $key, ':' ) + 1 ), $needle ) );
			if ( ! $related ) {
				$owner = self::fromDataset( $listed, $sources );
				return new Owner(
					$owner->kind,
					$owner->slug,
					array_merge(
						$owner->evidence,
						array(
							array(
								'type'   => 'mention',
								'detail' => 'Also mentioned by ' . implode( ', ', array_map( static fn( string $k ): string => str_replace( ':', ' ', $k ), $hits ) ) . ', most likely for compatibility, which does not make them the owner.',
							),
						)
					),
					$owner->confidence,
					$owner->label
				);
			}
		}
		if ( $total > 0 ) {
			usort(
				$hits,
				static function ( string $a, string $b ) use ( $sources ): int {
					$byActive = (int) $sources[ $b ]['active'] <=> (int) $sources[ $a ]['active'];
					return 0 !== $byActive ? $byActive : strcmp( $a, $b );
				}
			);
			$evidence = array();
			foreach ( $hits as $key ) {
				$evidence[] = array(
					'type'   => 'code_reference',
					'detail' => 'Used by ' . str_replace( ':', ' ', $key ) . ( $sources[ $key ]['active'] ? ' (active)' : ' (inactive)' ),
				);
			}
			$slug = (string) substr( $hits[0], (int) strpos( $hits[0], ':' ) + 1 );
			return new Owner( $sources[ $hits[0] ]['active'] ? Owner::ACTIVE : Owner::INACTIVE, $slug, $evidence, 1 === $total && self::related( $slug, $needle ) ? 'high' : 'medium' );
		}
		// No code uses it. A slug in the name is only a weak hint, never strong evidence.
		foreach ( $sources as $key => $meta ) {
			$slug = (string) substr( $key, (int) strpos( $key, ':' ) + 1 );
			$norm = str_replace( '-', '_', strtolower( preg_replace( '/\.php$/', '', $slug ) ) );
			if ( strlen( $norm ) >= 5 && str_starts_with( strtolower( $needle ), $norm ) ) {
				return new Owner(
					$meta['active'] ? Owner::ACTIVE : Owner::INACTIVE,
					$slug,
					array(
						array(
							'type'   => 'name_match',
							'detail' => 'The name starts with the slug ' . $slug . ', but its code does not use it.',
						),
					),
					'low'
				);
			}
		}
		if ( null !== $listed ) {
			return self::fromDataset( $listed, $sources );
		}
		return new Owner(
			Owner::UNREFERENCED,
			null,
			array(
				array(
					'type'   => 'no_reference',
					'detail' => 'No installed plugin, theme or WordPress core code mentions it.',
				),
			),
			$complete ? 'medium' : 'low'
		);
	}

	/**
	 * The dataset only names a plugin that is gone. If that plugin is installed, its own code did not
	 * mention the name, so the name may be built at runtime: say so weakly and do not call it leftover.
	 *
	 * @param array{slug:string,name:string}   $listed
	 * @param array<string,array{active:bool}> $sources
	 */
	private static function fromDataset( array $listed, array $sources ): Owner {
		$key = 'plugin:' . $listed['slug'];
		if ( isset( $sources[ $key ] ) ) {
			return new Owner(
				$sources[ $key ]['active'] ? Owner::ACTIVE : Owner::INACTIVE,
				$listed['slug'],
				array(
					array(
						'type'   => 'name_match',
						'detail' => 'The list of popular plugins puts this name under ' . $listed['name'] . ', which is installed, but its code does not mention it.',
					),
				),
				'low'
			);
		}
		return new Owner(
			Owner::REMOVED,
			$listed['slug'],
			array(
				array(
					'type'   => 'dataset_match',
					'detail' => 'The name matches ' . $listed['name'] . ' (' . $listed['slug'] . '), a popular plugin that is not installed. This comes from a list shipped with this plugin, not from reading its code.',
				),
			),
			'medium',
			$listed['name']
		);
	}

	/** A lone mention in code is only strong when the owner's name and the data's name agree. */
	private static function related( string $slug, string $needle ): bool {
		$token = strtolower( (string) preg_split( '/[-_.]/', $slug )[0] );
		return strlen( $token ) >= 3 && str_starts_with( strtolower( $needle ), $token );
	}
}
