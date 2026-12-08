<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Modules;

defined( 'ABSPATH' ) || exit;

/**
 * Prefixes that active plugins say they own, through the `tablewright_dm_owner_prefixes` filter.
 *
 *   add_filter( 'tablewright_dm_owner_prefixes', function ( $list ) {
 *       $list['myplugin_'] = array( 'slug' => 'my-plugin', 'name' => 'My Plugin', 'kind' => 'both' );
 *       return $list;
 *   } );
 *
 * kind is `options`, `tables` or `both`. The filter only runs for plugins that are loaded, so a declared owner is
 * always an active one. Core names and WordPress's own code references still win over a declaration.
 */
final class Declared {
	/** @var array<string,array{slug:string,name:string,kind:string}>|null */
	private static ?array $list = null;

	/** @return array<string,array{slug:string,name:string,kind:string}> */
	public static function all(): array {
		if ( null !== self::$list ) {
			return self::$list;
		}
		$raw = apply_filters( 'tablewright_dm_owner_prefixes', array() );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $prefix => $d ) {
			if ( ! is_string( $prefix ) || strlen( $prefix ) < 4 || strlen( $prefix ) > 100 || ! is_array( $d ) ) {
				continue;
			}
			$slug = isset( $d['slug'] ) && is_string( $d['slug'] ) ? sanitize_key( $d['slug'] ) : '';
			$name = isset( $d['name'] ) && is_string( $d['name'] ) ? wp_strip_all_tags( $d['name'] ) : '';
			$kind = isset( $d['kind'] ) && is_string( $d['kind'] ) ? $d['kind'] : 'both';
			if ( '' === $slug || ! in_array( $kind, array( 'options', 'tables', 'both' ), true ) ) {
				continue;
			}
			$out[ strtolower( $prefix ) ] = array(
				'slug' => $slug,
				'name' => '' === $name ? $slug : mb_strimwidth( $name, 0, 80, '…' ),
				'kind' => $kind,
			);
		}
		self::$list = $out;
		return $out;
	}

	/**
	 * The declaring plugin for a group, by the longest declared prefix the group name starts with.
	 *
	 * @param string $kind 'options' or 'tables'.
	 * @return array{slug:string,name:string}|null
	 */
	public static function match( string $needle, string $kind ): ?array {
		$name = strtolower( $needle );
		$best = null;
		foreach ( self::all() as $prefix => $d ) {
			if ( ( 'both' === $d['kind'] || $kind === $d['kind'] ) && str_starts_with( $name, $prefix ) && ( null === $best || strlen( $prefix ) > strlen( $best[0] ) ) ) {
				$best = array( $prefix, $d );
			}
		}
		return null === $best ? null : array(
			'slug' => $best[1]['slug'],
			'name' => $best[1]['name'],
		);
	}

	/** For tests. */
	public static function reset(): void {
		self::$list = null;
	}
}
