<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Postmeta;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

use Tablewright\DatabaseManager\Actions\ActionLog;
use Tablewright\DatabaseManager\Trash\Trash;

/**
 * Edit locks nobody is using any more. WordPress writes an _edit_lock row ("timestamp:user_id") whenever someone
 * opens a post, treats it as expired after 150 seconds, and never removes it. Old ones go to the plugin trash.
 * _edit_last (who edited last) is never touched, and neither is a row that doesn't look like a lock.
 */
final class Locks {
	public const KEY    = '_edit_lock';
	public const OPTION = 'tablewright_dm_locks_days';

	public static function days(): int {
		return Rules::lockDays( (int) get_option( self::OPTION, Rules::LOCK_DEF_DAYS ) );
	}

	public static function saveDays( int $days ): void {
		update_option( self::OPTION, Rules::lockDays( $days ), false );
	}

	/** The FROM and WHERE, as a prepared string. */
	private static function from( int $days ): string {
		global $wpdb;
		return (string) $wpdb->prepare(
			"FROM %i WHERE meta_key = %s AND meta_value REGEXP %s AND meta_value NOT REGEXP '[^0-9:]' AND CAST( SUBSTRING_INDEX( meta_value, ':', 1 ) AS UNSIGNED ) < %d",
			$wpdb->postmeta,
			self::KEY,
			'^[0-9]+:[0-9]+$',
			time() - $days * DAY_IN_SECONDS
		);
	}

	/** @return array{count:int,oldest:string} How many are old enough, and the date of the oldest. Never a user id. */
	public static function preview( ?int $days = null ): array {
		global $wpdb;
		$days = Rules::lockDays( $days ?? self::days() );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- from() builds the fragment with $wpdb->prepare().
		$row = $wpdb->get_row( 'SELECT COUNT(*) AS n, MIN( CAST( SUBSTRING_INDEX( meta_value, \':\', 1 ) AS UNSIGNED ) ) AS t ' . self::from( $days ), ARRAY_A );
		$n   = (int) ( $row['n'] ?? 0 );
		return array(
			'count'  => $n,
			'oldest' => $n > 0 ? gmdate( 'Y-m-d', (int) $row['t'] ) : '',
		);
	}

	/** @return array{count:int,total:int} Old enough, and all _edit_lock rows. */
	public static function totals(): array {
		global $wpdb;
		return array(
			'count' => self::preview()['count'],
			'total' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_key = %s', $wpdb->postmeta, self::KEY ) ),
		);
	}

	/** @return array{ok:bool,reason?:string,moved:int,left:int,group_key?:string} */
	public static function apply( int $expected, ?int $days = null ): array {
		global $wpdb;
		$days = Rules::lockDays( $days ?? self::days() );
		$now  = self::preview( $days )['count'];
		if ( $now !== $expected ) {
			return array(
				'ok'     => false,
				'reason' => 'changed',
				'moved'  => 0,
				'left'   => $now,
			);
		}
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- from() builds the fragment with $wpdb->prepare().
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * ' . self::from( $days ) . ' ORDER BY meta_id ASC LIMIT %d', Rules::LOCK_PER_CLICK ), ARRAY_A );
		$cutoff = time() - $days * DAY_IN_SECONDS;
		$pack   = array();
		foreach ( $rows as $row ) {
			// Look again at the row itself: only a well-formed, old lock is ever moved.
			$t = Rules::lockTime( (string) $row['meta_value'] );
			if ( self::KEY === $row['meta_key'] && null !== $t && $t < $cutoff ) {
				$pack[] = array(
					'table' => $wpdb->postmeta,
					'row'   => $row,
				);
			}
		}
		if ( ! $pack ) {
			return array(
				'ok'    => true,
				'moved' => 0,
				'left'  => $now,
			);
		}
		$groupKey = 'k' . bin2hex( random_bytes( 8 ) );
		if ( 0 === Trash::add( 'meta', 'Stale edit locks', $groupKey, count( $pack ), array( 'rows' => $pack ) ) ) {
			return array(
				'ok'     => false,
				'reason' => 'trash_failed',
				'moved'  => 0,
				'left'   => $now,
			);
		}
		foreach ( $pack as $p ) {
			delete_metadata_by_mid( 'post', (int) $p['row']['meta_id'] );
		}
		ActionLog::add( 'locks_trash', count( $pack ), 'Moved stale edit locks to the trash.' );
		return array(
			'ok'        => true,
			'moved'     => count( $pack ),
			'left'      => self::preview( $days )['count'],
			'group_key' => $groupKey,
		);
	}
}
