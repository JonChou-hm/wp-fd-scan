<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Woo;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\ActionLog;
use Tablewright\DatabaseManager\DbStats;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL

/**
 * Expired WooCommerce customer sessions and expired API rate-limit counters.
 *
 * WooCommerce clears these on its own cron, but on busy stores, stores with broken cron and stores that bots visit
 * the tables get big. A row counts only when its own expiry time has passed, so a live cart or a live counter is
 * never touched. Expired rows are throwaway by definition, so there is no trash and no typed word. Each click
 * deletes at most 5,000 rows, in small batches so no table lock is held for long.
 */
final class SessionCleaner {
	public const PER_CLICK = 5000;
	private const BATCH    = 1000;

	/** @return array<string,array{label:string,table:string,column:string,pk:string}> Only the tables that exist on this site. */
	public static function targets(): array {
		global $wpdb;
		$all = array(
			'sessions'    => array( __( 'Customer sessions', 'tablewright-database-manager' ), 'woocommerce_sessions', 'session_expiry', 'session_id' ),
			'rate_limits' => array( __( 'API rate limits', 'tablewright-database-manager' ), 'wc_rate_limits', 'rate_limit_expiry', 'rate_limit_id' ),
		);
		$out = array();
		foreach ( $all as $key => $t ) {
			$name = $wpdb->prefix . $t[1];
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) === $name ) {
				$out[ $key ] = array(
					'label'  => $t[0],
					'table'  => $name,
					'column' => $t[2],
					'pk'     => $t[3],
				);
			}
		}
		return $out;
	}

	/** @return array<string,array{label:string,table:string,rows:int,expired:int,bytes:int}> */
	public static function stats(): array {
		global $wpdb;
		DbStats::fresh();
		$out = array();
		foreach ( self::targets() as $key => $t ) {
			$bytes       = $wpdb->get_var( $wpdb->prepare( 'SELECT data_length + index_length FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s', $t['table'] ) );
			$out[ $key ] = array(
				'label'   => $t['label'],
				'table'   => $t['table'],
				'rows'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $t['table'] ) ),
				'expired' => self::expired( $t ),
				'bytes'   => (int) $bytes,
			);
		}
		return $out;
	}

	/** @param array{table:string,column:string} $t */
	private static function expired( array $t ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i < %d', $t['table'], $t['column'], time() ) );
	}

	/** Expired rows across both tables. */
	public static function expiredTotal(): int {
		$n = 0;
		foreach ( self::targets() as $t ) {
			$n += self::expired( $t );
		}
		return $n;
	}

	/**
	 * Deletes expired rows, at most PER_CLICK, oldest first. The expiry test is in the DELETE itself, so a row that
	 * was renewed in the meantime is not touched.
	 *
	 * @return array{ok:bool,deleted:int,left:int}
	 */
	public static function apply( float $seconds = 15.0 ): array {
		global $wpdb;
		$deadline = microtime( true ) + $seconds;
		$deleted  = 0;
		foreach ( self::targets() as $t ) {
			while ( $deleted < self::PER_CLICK && microtime( true ) < $deadline ) {
				$batch = min( self::BATCH, self::PER_CLICK - $deleted );
				$n     = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i < %d ORDER BY %i ASC LIMIT %d', $t['table'], $t['column'], time(), $t['pk'], $batch ) );
				if ( ! is_int( $n ) || $n < 1 ) {
					break;
				}
				$deleted += $n;
			}
		}
		if ( $deleted > 0 ) {
			ActionLog::add( 'woo_sessions', $deleted, 'Deleted expired WooCommerce session and rate-limit rows.' );
		}
		delete_transient( WooOrders::CACHE );
		return array(
			'ok'      => true,
			'deleted' => $deleted,
			'left'    => self::expiredTotal(),
		);
	}
}
