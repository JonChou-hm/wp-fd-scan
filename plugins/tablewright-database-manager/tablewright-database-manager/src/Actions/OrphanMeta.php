<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

use Tablewright\DatabaseManager\CodeReferenceIndex;
use Tablewright\DatabaseManager\ScanRun;
use Tablewright\DatabaseManager\Trash\Trash;

/**
 * Meta rows whose owner (post, comment, user, term) no longer exists. Rows go to the trash first.
 * Rows whose key is mentioned by active code are left alone, which is the trap that catches other cleaners.
 */
final class OrphanMeta {
	public const BATCH = 2000; // delete_metadata_by_mid() runs per row (about 2.5 ms each), so keep one click short.

	/** @return array<string,array{table:string,pk:string,parent:string,ptable:string,ppk:string}> */
	private static function types(): array {
		global $wpdb;
		$types = array(
			'post'    => array( $wpdb->postmeta, 'meta_id', 'post_id', $wpdb->posts, 'ID' ),
			'comment' => array( $wpdb->commentmeta, 'meta_id', 'comment_id', $wpdb->comments, 'comment_ID' ),
			'term'    => array( $wpdb->termmeta, 'meta_id', 'term_id', $wpdb->terms, 'term_id' ),
		);
		if ( ! is_multisite() ) {
			// On a network the users tables are shared, so a site admin must not clean them.
			$types['user'] = array( $wpdb->usermeta, 'umeta_id', 'user_id', $wpdb->users, 'ID' );
		}
		$out = array();
		foreach ( $types as $type => $t ) {
			$out[ $type ] = array(
				'table'  => $t[0],
				'pk'     => $t[1],
				'parent' => $t[2],
				'ptable' => $t[3],
				'ppk'    => $t[4],
			);
		}
		return $out;
	}

	public static function supports( string $type ): bool {
		return isset( self::types()[ $type ] );
	}

	/** @return list<array{id:int,key:string}> Orphan rows, oldest first, up to BATCH. */
	private static function find( string $type ): array {
		global $wpdb;
		$t    = self::types()[ $type ];
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT m.%i AS id, m.meta_key AS k FROM %i m LEFT JOIN %i p ON p.%i = m.%i WHERE p.%i IS NULL AND m.%i > 0 ORDER BY m.%i ASC LIMIT %d', $t['pk'], $t['table'], $t['ptable'], $t['ppk'], $t['parent'], $t['ppk'], $t['parent'], $t['pk'], self::BATCH ) );
		return array_map(
			static fn( $r ): array => array(
				'id'  => (int) $r->id,
				'key' => (string) $r->k,
			),
			$rows
		);
	}

	/** @param list<string> $keys @return list<string>|null Keys that active code mentions, or null if we could not check in time. */
	private static function protectedKeys( array $keys ): ?array {
		$keys     = array_values( array_unique( $keys ) );
		$found    = array();
		$deadline = microtime( true ) + 15.0;
		foreach ( ScanRun::sources( true ) as $src ) {
			$left = array_values( array_diff( $keys, $found ) );
			if ( ! $left ) {
				break;
			}
			$r = CodeReferenceIndex::scanSource( $src['dirs'], $left, $deadline );
			if ( ! $r['finished'] ) {
				return null;
			}
			$found = array_merge( $found, $r['refs'] );
		}
		return array_values( array_unique( $found ) );
	}

	/** @return array{deletable:int,protected:int,capped:bool,checked:bool}|null */
	public static function preview( string $type ): ?array {
		if ( ! self::supports( $type ) ) {
			return null;
		}
		// The key check reads plugin code, so keep the answer for a few minutes. apply() always checks live.
		$cached = get_transient( 'tablewright_dm_orphan_' . $type );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$result = self::compute( $type );
		if ( $result['checked'] ) {
			set_transient( 'tablewright_dm_orphan_' . $type, $result, 5 * MINUTE_IN_SECONDS );
		}
		return $result;
	}

	/** @return array{deletable:int,protected:int,capped:bool,checked:bool} */
	private static function compute( string $type ): array {
		$rows = self::find( $type );
		if ( ! $rows ) {
			return array(
				'deletable' => 0,
				'protected' => 0,
				'capped'    => false,
				'checked'   => true,
			);
		}
		$protected = self::protectedKeys( array_column( $rows, 'key' ) );
		if ( null === $protected ) {
			return array(
				'deletable' => 0,
				'protected' => count( $rows ),
				'capped'    => count( $rows ) >= self::BATCH,
				'checked'   => false,
			);
		}
		$blocked = 0;
		foreach ( $rows as $r ) {
			$blocked += in_array( $r['key'], $protected, true ) ? 1 : 0;
		}
		return array(
			'deletable' => count( $rows ) - $blocked,
			'protected' => $blocked,
			'capped'    => count( $rows ) >= self::BATCH,
			'checked'   => true,
		);
	}

	/** @return array{ok:bool,count:int,reason?:string,group_key?:string} */
	public static function apply( string $type, int $expected ): array {
		if ( ! self::supports( $type ) ) {
			return array(
				'ok'     => false,
				'count'  => 0,
				'reason' => 'not_allowed',
			);
		}
		global $wpdb;
		$t    = self::types()[ $type ];
		$rows = self::find( $type );
		$prot = self::protectedKeys( array_column( $rows, 'key' ) );
		if ( null === $prot ) {
			return array(
				'ok'     => false,
				'count'  => 0,
				'reason' => 'unchecked',
			);
		}
		$ids = array();
		foreach ( $rows as $r ) {
			if ( ! in_array( $r['key'], $prot, true ) ) {
				$ids[] = $r['id'];
			}
		}
		if ( count( $ids ) !== $expected ) {
			return array(
				'ok'    => false,
				'count' => count( $ids ),
			);
		}
		$groupKey = 'm' . bin2hex( random_bytes( 8 ) );
		$saved    = array();
		foreach ( array_chunk( $ids, 500 ) as $batch ) {
			$full = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i IN (' . implode( ',', array_fill( 0, count( $batch ), '%d' ) ) . ')', array_merge( array( $t['table'], $t['pk'] ), $batch ) ), ARRAY_A );
			$pack = array();
			foreach ( $full as $row ) {
				$pack[] = array(
					'table' => $t['table'],
					'row'   => $row,
				);
			}
			$id = Trash::add( 'meta', $type . ' meta', $groupKey, count( $pack ), array( 'rows' => $pack ) );
			if ( 0 === $id ) {
				foreach ( $saved as $s ) {
					Trash::remove( $s );
				}
				return array(
					'ok'     => false,
					'count'  => count( $ids ),
					'reason' => 'trash_failed',
				);
			}
			$saved[] = $id;
		}
		foreach ( $ids as $mid ) {
			delete_metadata_by_mid( $type, $mid );
		}
		delete_transient( 'tablewright_dm_orphan_' . $type );
		ActionLog::add( 'meta_removed', count( $ids ), 'Moved orphan ' . $type . ' meta to the trash.' );
		return array(
			'ok'        => true,
			'count'     => count( $ids ),
			'group_key' => $groupKey,
		);
	}
}
