<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables and table maintenance need direct queries.

use Tablewright\DatabaseManager\OwnerResolver;
use Tablewright\DatabaseManager\ScanRun;
use Tablewright\DatabaseManager\Trash\Trash;

/**
 * "Removes" a leftover table by renaming it. RENAME TABLE is instant, so a big table comes back in one click.
 * Only a lone table that nothing active uses is eligible.
 */
final class TableQuarantine {
	/** @return array<string,mixed>|null The scanned table row, if it may be quarantined. */
	public static function eligible( string $table ): ?array {
		global $wpdb;
		$report = ScanRun::report();
		if ( null === $report || 'complete' !== $report['coverage'] || '' === $table || OwnerResolver::isOwn( substr( $table, strlen( $wpdb->base_prefix ) ) ) ) {
			return null;
		}
		if ( in_array( strtolower( $table ), array_map( 'strtolower', array_values( $wpdb->tables( 'all' ) ) ), true ) ) {
			return null;
		}
		foreach ( (array) $report['tables'] as $row ) {
			if ( ( $row['table'] ?? '' ) === $table ) {
				return self::rowOk( $row, true ) ? $row : null;
			}
		}
		return null;
	}

	/** @param array<string,mixed> $row A report table row. */
	public static function rowOk( array $row, bool $complete ): bool {
		$kind = $row['owner']['kind'];
		return $complete && '' !== ( $row['table'] ?? '' ) && ( 'inactive' === $kind || 'removed' === $kind || ( 'unreferenced' === $kind && 'low' !== $row['owner']['confidence'] ) );
	}

	private static function exists( string $table ): bool {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
	}

	private static function hasForeignKeys( string $table ): bool {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND (table_name = %s OR referenced_table_name = %s)', $table, $table ) ) > 0;
	}

	/** @return array{table:string,bytes:int,rows:int,columns:list<string>,samples:list<array<string,string>>,blocked:string}|null */
	public static function preview( string $table ): ?array {
		global $wpdb;
		if ( null === self::eligible( $table ) || ! self::exists( $table ) ) {
			return null;
		}
		$info    = $wpdb->get_row( $wpdb->prepare( 'SELECT table_rows AS n, (data_length + index_length) AS bytes FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s', $table ) );
		$columns = array_map( static fn( $c ): string => (string) $c->Field, (array) $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) ) );
		$samples = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i LIMIT 3', $table ), ARRAY_A ) as $row ) {
			$samples[] = array_map( static fn( $v ): string => mb_strimwidth( (string) $v, 0, 60, '…' ), $row );
		}
		return array(
			'table'   => $table,
			'bytes'   => (int) ( $info->bytes ?? 0 ),
			'rows'    => (int) ( $info->n ?? 0 ),
			'columns' => $columns,
			'samples' => $samples,
			'blocked' => self::hasForeignKeys( $table ) ? 'foreign_keys' : '',
		);
	}

	/** @return array{ok:bool,reason?:string,group_key?:string} */
	public static function apply( string $table, string $typed ): array {
		global $wpdb;
		$base = substr( $table, strlen( $wpdb->base_prefix ) );
		if ( null === self::eligible( $table ) || ! self::exists( $table ) || ! ScanRun::belongsToThisSite( $table ) ) {
			return array(
				'ok'     => false,
				'reason' => 'not_allowed',
			);
		}
		if ( $typed !== $base ) {
			return array(
				'ok'     => false,
				'reason' => 'confirm',
			);
		}
		if ( self::hasForeignKeys( $table ) ) {
			return array(
				'ok'     => false,
				'reason' => 'foreign_keys',
			);
		}
		$groupKey = 't' . bin2hex( random_bytes( 8 ) );
		$id       = Trash::add( 'table', $table, $groupKey, 1, array( 'original' => $table ) );
		if ( 0 === $id ) {
			return array(
				'ok'     => false,
				'reason' => 'trash_failed',
			);
		}
		// This site's own prefix plus a random suffix, so two sites on a network can never pick the same name.
		$new = $wpdb->prefix . 'tablewright_trash_' . bin2hex( random_bytes( 4 ) );
		if ( self::exists( $new ) ) {
			Trash::remove( $id );
			return array(
				'ok'     => false,
				'reason' => 'rename_failed',
			);
		}
		$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $table, $new ) );
		// Only a real move counts: the new name exists and the old one is gone.
		if ( ! self::exists( $new ) || self::exists( $table ) ) {
			Trash::remove( $id ); // For example, no ALTER or DROP privilege.
			return array(
				'ok'     => false,
				'reason' => 'rename_failed',
			);
		}
		Trash::setRenamed( $id, $new );
		ActionLog::add( 'table_quarantined', 1, 'Moved table ' . $base . ' to the trash.' );
		return array(
			'ok'        => true,
			'group_key' => $groupKey,
		);
	}
}
