<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager;

defined( 'ABSPATH' ) || exit;

/**
 * Collapses rows that share a name prefix into one group.
 *
 * 3,000 `hashimage_cache_<md5>` options become one line, not 3,000.
 */
final class PrefixGrouper {
	private const TRANSIENT_PREFIXES = array( '_site_transient_timeout_', '_site_transient_', '_transient_timeout_', '_transient_' );

	/**
	 * @param array<string,int>  $sizes Name => bytes.
	 * @param array<string,mixed> $flags Names that autoload (name => anything). Optional.
	 * @return list<array{prefix:string,count:int,bytes:int,members:list<string>,grouped:bool,autoload_count:int,autoload_bytes:int}> Largest first.
	 */
	public static function group( array $sizes, int $minMembers = 5, array $flags = array() ): array {
		$candidates = array();
		$bases      = array();
		foreach ( $sizes as $name => $bytes ) {
			$name           = (string) $name;
			$bases[ $name ] = self::base( $name );
			foreach ( self::prefixes( $bases[ $name ] ) as $prefix ) {
				$candidates[ $prefix ] = ( $candidates[ $prefix ] ?? 0 ) + 1;
			}
		}
		$groups = array();
		foreach ( $sizes as $name => $bytes ) {
			$name = (string) $name;
			$key  = $bases[ $name ];
			// Longest shared prefix with enough members; otherwise the row stands alone.
			foreach ( array_reverse( self::prefixes( $bases[ $name ] ) ) as $prefix ) {
				if ( $candidates[ $prefix ] >= $minMembers ) {
					$key = $prefix;
					break;
				}
			}
			$grouped = $key !== $bases[ $name ];
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'prefix'         => $key,
					'count'          => 0,
					'bytes'          => 0,
					'members'        => array(),
					'grouped'        => $grouped,
					'autoload_count' => 0,
					'autoload_bytes' => 0,
				);
			}
			++$groups[ $key ]['count'];
			$groups[ $key ]['bytes'] += (int) $bytes;
			if ( isset( $flags[ $name ] ) ) {
				++$groups[ $key ]['autoload_count'];
				$groups[ $key ]['autoload_bytes'] += (int) $bytes;
			}
			if ( count( $groups[ $key ]['members'] ) < 5 ) {
				$groups[ $key ]['members'][] = $name;
			}
		}
		$out = array_values( $groups );
		usort(
			$out,
			static function ( array $a, array $b ): int {
				$bySize = $b['bytes'] <=> $a['bytes'];
				return 0 !== $bySize ? $bySize : strcmp( $a['prefix'], $b['prefix'] );
			}
		);
		return $out;
	}

	/** Transients group by the name after the `_transient_` part, so a value and its timeout row land together. */
	public static function base( string $name ): string {
		foreach ( self::TRANSIENT_PREFIXES as $prefix ) {
			if ( str_starts_with( $name, $prefix ) ) {
				return substr( $name, strlen( $prefix ) );
			}
		}
		return $name;
	}

	/** @return list<string> Every prefix that ends right after a `_` or `-`, shortest first. */
	private static function prefixes( string $name ): array {
		$out = array();
		$len = strlen( $name );
		for ( $i = 1; $i < $len - 1; $i++ ) {
			if ( '_' === $name[ $i ] || '-' === $name[ $i ] ) {
				$out[] = substr( $name, 0, $i + 1 );
			}
		}
		return $out;
	}
}
