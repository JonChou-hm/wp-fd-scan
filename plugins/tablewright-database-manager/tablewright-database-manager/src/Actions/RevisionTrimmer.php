<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL

final class RevisionTrimmer {
	public const DEFAULT_KEEP = 5;
	private const BATCH       = 2000;

	/** @return list<int> Revision IDs beyond the newest $keep per post, at most BATCH of them. */
	public static function ids( int $keep ): array {
		global $wpdb;
		$keep = max( 1, min( 50, $keep ) );
		$rows = $wpdb->get_results( "SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type = 'revision' ORDER BY post_parent ASC, post_date DESC, ID DESC LIMIT 200000" );
		$seen = array();
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$parent          = (int) $row->post_parent;
			$seen[ $parent ] = ( $seen[ $parent ] ?? 0 ) + 1;
			if ( $seen[ $parent ] > $keep ) {
				$out[] = (int) $row->ID;
				if ( count( $out ) >= self::BATCH ) {
					break;
				}
			}
		}
		return $out;
	}

	public static function preview( int $keep ): int {
		return count( self::ids( $keep ) );
	}

	/** @return array{ok:bool,count:int} */
	public static function apply( int $keep, int $expected ): array {
		$ids = self::ids( $keep );
		if ( count( $ids ) !== $expected ) {
			return array(
				'ok'    => false,
				'count' => count( $ids ),
			);
		}
		foreach ( $ids as $id ) {
			wp_delete_post_revision( $id );
		}
		ActionLog::add( 'revisions', count( $ids ), 'Deleted old revisions, kept the newest ' . max( 1, min( 50, $keep ) ) . ' per post.' );
		return array(
			'ok'    => true,
			'count' => count( $ids ),
		);
	}
}
