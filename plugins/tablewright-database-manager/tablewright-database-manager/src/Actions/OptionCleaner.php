<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

use Tablewright\DatabaseManager\OptionGroup;
use Tablewright\DatabaseManager\OwnerResolver;
use Tablewright\DatabaseManager\ScanRun;
use Tablewright\DatabaseManager\Trash\Trash;

/**
 * Removes a whole group of options. Rows go to the trash first, then out through delete_option().
 * Only groups that nothing active uses, found by a complete scan, are eligible.
 */
final class OptionCleaner {
	private const CHUNK_BYTES = 1000000;
	public const TYPED_ABOVE  = 1000000;

	/** @return array<string,mixed>|null The scanned group, if it may be removed. */
	public static function eligible( string $prefix ): ?array {
		$row      = OptionGroup::fromReport( $prefix );
		$complete = 'complete' === ( ScanRun::report()['coverage'] ?? '' );
		return ( null !== $row && self::rowOk( $row, $complete ) ) ? $row : null;
	}

	/** @param array<string,mixed> $row A report row. */
	public static function rowOk( array $row, bool $complete ): bool {
		$kind = $row['owner']['kind'];
		return $complete && ! OwnerResolver::isOwn( (string) $row['prefix'] ) && ( 'inactive' === $kind || 'removed' === $kind || ( 'unreferenced' === $kind && 'low' !== $row['owner']['confidence'] ) );
	}

	/** @return array{count:int,bytes:int,samples:list<array{name:string,bytes:int}>,needs_typed:bool}|null */
	public static function preview( string $prefix ): ?array {
		$row = self::eligible( $prefix );
		if ( null === $row ) {
			return null;
		}
		$names = OptionGroup::names( $prefix, (bool) $row['grouped'], false );
		arsort( $names );
		$samples = array();
		foreach ( array_slice( $names, 0, 10, true ) as $name => $bytes ) {
			$samples[] = array(
				'name'  => (string) $name,
				'bytes' => $bytes,
			);
		}
		return array(
			'count'       => count( $names ),
			'bytes'       => array_sum( $names ),
			'samples'     => $samples,
			'needs_typed' => array_sum( $names ) > self::TYPED_ABOVE,
		);
	}

	/** @return array{ok:bool,count:int,reason?:string,group_key?:string} */
	public static function apply( string $prefix, int $expected, string $typed ): array {
		$row = self::eligible( $prefix );
		if ( null === $row ) {
			return array(
				'ok'     => false,
				'count'  => 0,
				'reason' => 'not_allowed',
			);
		}
		$names = OptionGroup::names( $prefix, (bool) $row['grouped'], false );
		if ( count( $names ) !== $expected ) {
			return array(
				'ok'    => false,
				'count' => count( $names ),
			);
		}
		if ( array_sum( $names ) > self::TYPED_ABOVE && $typed !== $prefix ) {
			return array(
				'ok'     => false,
				'count'  => count( $names ),
				'reason' => 'confirm',
			);
		}
		global $wpdb;
		$groupKey = 'o' . bin2hex( random_bytes( 8 ) );
		$saved    = array();
		$kept     = array();
		$chunk    = array();
		$size     = 0;
		$flush    = static function () use ( &$chunk, &$size, &$saved, $prefix, $groupKey ): bool {
			if ( ! $chunk ) {
				return true;
			}
			$id = Trash::add( 'option', $prefix, $groupKey, count( $chunk ), array( 'rows' => $chunk ) );
			if ( 0 === $id ) {
				return false;
			}
			$saved[] = $id;
			$chunk   = array();
			$size    = 0;
			return true;
		};
		foreach ( array_chunk( array_keys( $names ), 200 ) as $batch ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name IN (" . implode( ',', array_fill( 0, count( $batch ), '%s' ) ) . ')', $batch ), ARRAY_A );
			foreach ( $rows as $r ) {
				$kept[]  = $r['option_name'];
				$chunk[] = array(
					'name'     => $r['option_name'],
					'value'    => $r['option_value'],
					'autoload' => $r['autoload'],
				);
				$size   += strlen( $r['option_value'] ) + strlen( $r['option_name'] ) + 40;
				if ( $size >= self::CHUNK_BYTES && ! $flush() ) {
					return self::abort( $saved, count( $names ) );
				}
			}
		}
		if ( ! $flush() ) {
			return self::abort( $saved, count( $names ) );
		}
		// Only what was copied to the trash is removed, even if a row changed while we worked.
		foreach ( $kept as $name ) {
			delete_option( $name );
		}
		ActionLog::add( 'options_removed', count( $kept ), 'Moved ' . $prefix . ' to the trash.' );
		return array(
			'ok'        => true,
			'count'     => count( $kept ),
			'group_key' => $groupKey,
		);
	}

	/** Nothing was deleted yet, so drop the partial trash copy and report failure. @param list<int> $saved */
	private static function abort( array $saved, int $count ): array {
		foreach ( $saved as $id ) {
			Trash::remove( $id );
		}
		return array(
			'ok'     => false,
			'count'  => $count,
			'reason' => 'trash_failed',
		);
	}
}
