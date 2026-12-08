<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Comments;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\ActionLog;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

/**
 * Spam and trashed comments that have waited long enough, deleted for good through wp_delete_comment() so comment
 * meta and hooks run. A trashed or spam comment is timed from the moment it was marked (WordPress's own
 * _wp_trash_meta_time), and from the day it was written only when that is missing, so a comment you trashed a minute ago
 * is never offered just because it is old.
 */
final class CommentCleaner {
	public const OPTION = 'tablewright_dm_comments_choices';

	/** @return array{spam:int,trash:int} */
	public static function choices(): array {
		$v = get_option( self::OPTION, array() );
		return Rules::normalize( is_array( $v ) ? $v : array() );
	}

	/** @param array<mixed> $in */
	public static function saveChoices( array $in ): void {
		update_option( self::OPTION, Rules::normalize( $in ), false );
	}

	/**
	 * The FROM and WHERE for one kind and age, as a prepared string.
	 *
	 * @return string
	 */
	private static function from( string $kind, int $days ): string {
		global $wpdb;
		$cutoff = time() - $days * DAY_IN_SECONDS;
		$types  = implode( ',', array_fill( 0, count( Rules::TYPES ), '%s' ) );
		return (string) $wpdb->prepare(
			"FROM %i c WHERE c.comment_approved = %s AND c.comment_type IN ($types) AND ( EXISTS ( SELECT 1 FROM %i m WHERE m.comment_id = c.comment_ID AND m.meta_key = %s AND CAST( m.meta_value AS UNSIGNED ) < %d ) OR ( NOT EXISTS ( SELECT 1 FROM %i m2 WHERE m2.comment_id = c.comment_ID AND m2.meta_key = %s ) AND c.comment_date_gmt < %s ) )",
			array_merge(
				array( $wpdb->comments, Rules::KINDS[ $kind ]['status'] ),
				Rules::TYPES,
				array( $wpdb->commentmeta, '_wp_trash_meta_time', $cutoff, $wpdb->commentmeta, '_wp_trash_meta_time', gmdate( 'Y-m-d H:i:s', $cutoff ) )
			)
		);
	}

	/**
	 * What would be deleted, per kind.
	 *
	 * @param array<string,int>|null $days Kind => age for the kinds to include. Null means both, at the saved ages.
	 * @return array{kinds:array<string,array{count:int,days:int,oldest:string,newest:string}>,total:int}
	 */
	public static function preview( ?array $days = null ): array {
		global $wpdb;
		$days  = $days ?? self::choices();
		$out   = array();
		$total = 0;
		foreach ( Rules::KINDS as $kind => $k ) {
			if ( ! isset( $days[ $kind ] ) ) {
				continue;
			}
			$d = max( $k['min'], (int) $days[ $kind ] );
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- from() builds the fragment with $wpdb->prepare().
			$row          = $wpdb->get_row( 'SELECT COUNT(*) AS n, MIN(c.comment_date_gmt) AS a, MAX(c.comment_date_gmt) AS b ' . self::from( $kind, $d ), ARRAY_A );
			$n            = (int) ( $row['n'] ?? 0 );
			$out[ $kind ] = array(
				'count'  => $n,
				'days'   => $d,
				'oldest' => $n > 0 ? substr( (string) $row['a'], 0, 10 ) : '',
				'newest' => $n > 0 ? substr( (string) $row['b'], 0, 10 ) : '',
			);
			$total       += $n;
		}
		return array(
			'kinds' => $out,
			'total' => $total,
		);
	}

	/** @return list<int> */
	private static function ids( string $kind, int $days, int $limit ): array {
		global $wpdb;
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- from() builds the fragment with $wpdb->prepare().
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT c.comment_ID ' . self::from( $kind, $days ) . ' ORDER BY c.comment_ID ASC LIMIT %d', $limit ) ) );
	}

	/**
	 * Deletes up to PER_CLICK comments for good. Refuses if the count moved since it was shown.
	 *
	 * @param array<string,int>|null $days As in preview().
	 * @return array{ok:bool,reason?:string,deleted:int,skipped:int,left:int}
	 */
	public static function apply( int $expected, float $seconds = 15.0, ?array $days = null ): array {
		$now = self::preview( $days )['total'];
		if ( $now !== $expected ) {
			return array(
				'ok'      => false,
				'reason'  => 'changed',
				'deleted' => 0,
				'skipped' => 0,
				'left'    => $now,
			);
		}
		$days     = $days ?? self::choices();
		$deadline = microtime( true ) + $seconds;
		$deleted  = 0;
		$skipped  = 0;
		foreach ( Rules::KINDS as $kind => $k ) {
			if ( ! isset( $days[ $kind ] ) ) {
				continue;
			}
			foreach ( self::ids( $kind, max( $k['min'], (int) $days[ $kind ] ), Rules::PER_CLICK ) as $id ) {
				if ( $deleted >= Rules::PER_CLICK || microtime( true ) > $deadline ) {
					break 2;
				}
				// Look again just before deleting: someone may have approved it a moment ago.
				$c = get_comment( $id );
				if ( ! $c || ! Rules::allowedStatus( (string) $c->comment_approved ) || ! Rules::allowedType( (string) $c->comment_type ) ) {
					++$skipped;
					continue;
				}
				if ( wp_delete_comment( $id, true ) ) {
					++$deleted;
				}
			}
		}
		if ( $deleted > 0 ) {
			ActionLog::add( 'comments_delete', $deleted, 'Deleted spam and trashed comments for good.' );
		}
		return array(
			'ok'      => true,
			'deleted' => $deleted,
			'skipped' => $skipped,
			'left'    => self::preview( $days )['total'],
		);
	}

	/** @return array{spam:int,trash:int,ready:int} All spam and trashed comments of the types we handle, and how many are old enough. */
	public static function totals(): array {
		global $wpdb;
		$types = implode( ',', array_fill( 0, count( Rules::TYPES ), '%s' ) );
		$out   = array();
		foreach ( array( 'spam', 'trash' ) as $kind ) {
			$out[ $kind ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE comment_approved = %s AND comment_type IN ($types)", array_merge( array( $wpdb->comments, $kind ), Rules::TYPES ) ) );
		}
		return array(
			'spam'  => $out['spam'],
			'trash' => $out['trash'],
			'ready' => self::preview()['total'],
		);
	}
}
