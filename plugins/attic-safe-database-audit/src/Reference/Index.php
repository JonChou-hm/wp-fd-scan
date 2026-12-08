<?php
namespace Attic\Reference;

defined( 'ABSPATH' ) || exit;

/**
 * Cached reverse index. Keyed on the file inventory (paths + mtimes +
 * sizes); a matching key means zero re-scanning between runs.
 */
final class Index {

	private const OPTION = 'attic_ref_index';

	public static function cache_key( array $files ): string {
		$parts = [];
		foreach ( $files as $path ) {
			$parts[] = $path . '|' . (string) @filesize( $path ) . '|' . (string) @filemtime( $path );
		}
		return sha1( implode( "\n", $parts ) );
	}

	public static function get(): ?array {
		$index = get_option( self::OPTION, null );
		return is_array( $index ) ? $index : null;
	}

	public static function matches( string $key ): bool {
		$index = self::get();
		return $index !== null && ( $index['key'] ?? '' ) === $key;
	}

	public static function save( string $key, array $literal, array $prefix ): void {
		update_option(
			self::OPTION,
			[
				'key'     => $key,
				'literal' => $literal,
				'prefix'  => $prefix,
				'built'   => current_time( 'mysql' ),
			],
			false
		);
	}

	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
