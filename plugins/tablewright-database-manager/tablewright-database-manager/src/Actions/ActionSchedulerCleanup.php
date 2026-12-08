<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

/** Old finished Action Scheduler history. It is history, so there is no undo and the screen says so. */
final class ActionSchedulerCleanup {
	public const DEFAULT_DAYS = 30;
	private const MAX         = 20000;

	private static function tables(): array {
		global $wpdb;
		return array( $wpdb->prefix . 'actionscheduler_actions', $wpdb->prefix . 'actionscheduler_logs' );
	}

	public static function available(): bool {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::tables()[0] ) ) ) === self::tables()[0];
	}

	public static function cutoff( int $days ): string {
		return gmdate( 'Y-m-d H:i:s', time() - max( 7, $days ) * DAY_IN_SECONDS );
	}

	public static function preview( string $cutoff ): int {
		global $wpdb;
		return self::available() ? min( self::MAX, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('complete','failed','canceled') AND scheduled_date_gmt < %s", self::tables()[0], $cutoff ) ) ) : 0;
	}

	/** Deletes up to $limit of the oldest finished rows. Used by the automatic cleanup, which does its own logging. */
	public static function purgeOldest( string $cutoff, int $limit ): int {
		global $wpdb;
		[$actions, $logs] = self::tables();
		$ids              = self::available() ? array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT action_id FROM %i WHERE status IN ('complete','failed','canceled') AND scheduled_date_gmt < %s ORDER BY action_id ASC LIMIT %d", $actions, $cutoff, max( 1, $limit ) ) ) ) : array();
		foreach ( array_chunk( $ids, 1000 ) as $batch ) {
			$marks = implode( ',', array_fill( 0, count( $batch ), '%d' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE action_id IN ({$marks})", array_merge( array( $logs ), $batch ) ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE action_id IN ({$marks})", array_merge( array( $actions ), $batch ) ) );
		}
		return count( $ids );
	}

	/** @return array{ok:bool,count:int} */
	public static function apply( string $cutoff, int $expected ): array {
		global $wpdb;
		[$actions, $logs] = self::tables();
		$ids              = self::available() ? array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT action_id FROM %i WHERE status IN ('complete','failed','canceled') AND scheduled_date_gmt < %s ORDER BY action_id ASC LIMIT %d", $actions, $cutoff, self::MAX ) ) ) : array();
		if ( count( $ids ) !== $expected ) {
			return array(
				'ok'    => false,
				'count' => count( $ids ),
			);
		}
		foreach ( array_chunk( $ids, 1000 ) as $batch ) {
			$marks = implode( ',', array_fill( 0, count( $batch ), '%d' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE action_id IN ({$marks})", array_merge( array( $logs ), $batch ) ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE action_id IN ({$marks})", array_merge( array( $actions ), $batch ) ) );
		}
		ActionLog::add( 'action_scheduler', count( $ids ), 'Deleted finished Action Scheduler history older than ' . substr( $cutoff, 0, 10 ) . '.' );
		return array(
			'ok'    => true,
			'count' => count( $ids ),
		);
	}
}
