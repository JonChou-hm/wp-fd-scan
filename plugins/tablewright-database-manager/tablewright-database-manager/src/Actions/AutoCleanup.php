<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Settings;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL

/**
 * Optional unattended cleanup, and only for two things that are safe to lose:
 * expired transients and finished Action Scheduler history. Both switches are off until the owner turns them on.
 *
 * Each run is capped, takes a lock, and stops by itself when the number of candidates looks wrong.
 * Options, tables, orphan meta and revisions are never touched here.
 */
final class AutoCleanup {
	public const STATE         = 'tablewright_dm_auto_state';
	public const LOCK          = 'tablewright_dm_auto_lock';
	public const CAP           = 2000;
	public const BREAKER_MAX   = 10000;
	public const BREAKER_FLOOR = 1000;
	public const BREAKER_RATIO = 5;
	private const LOCK_SECONDS = 600;
	private const BUDGET       = 10.0;

	/**
	 * What a run would do now, without changing anything.
	 *
	 * @return array{transients:array{on:bool,candidates:int,tripped:bool},scheduler:array{on:bool,candidates:int,tripped:bool}}
	 */
	public static function plan(): array {
		$set   = Settings::autoCleanup();
		$state = self::state();
		$out   = array();
		foreach ( array( 'transients', 'scheduler' ) as $key ) {
			$on          = (bool) $set[ $key ];
			$candidates  = $on ? ( 'scheduler' === $key ? ActionSchedulerCleanup::preview( ActionSchedulerCleanup::cutoff( (int) $set['scheduler_days'] ) ) : TransientCleaner::preview() ) : 0;
			$out[ $key ] = array(
				'on'         => $on,
				'candidates' => $candidates,
				'tripped'    => $on && self::tripped( $candidates, $state['prev'][ $key ] ?? null ),
			);
		}
		return $out;
	}

	/** Too many candidates, or a jump from the last run, means a person should look first. */
	public static function tripped( int $candidates, ?int $previous, int $max = self::BREAKER_MAX, int $floor = self::BREAKER_FLOOR ): bool {
		if ( $candidates > $max ) {
			return true;
		}
		return null !== $previous && $candidates > max( $floor, self::BREAKER_RATIO * $previous );
	}

	/** @return array{ran:bool,reason:string,transients:int,scheduler:int} */
	public static function run(): array {
		$none = array(
			'ran'        => false,
			'reason'     => '',
			'transients' => 0,
			'scheduler'  => 0,
		);
		$set  = Settings::autoCleanup();
		if ( ! $set['transients'] && ! $set['scheduler'] ) {
			return array( 'reason' => 'off' ) + $none;
		}
		if ( ! self::lock() ) {
			return array( 'reason' => 'locked' ) + $none;
		}
		$deadline = microtime( true ) + self::BUDGET;
		$state    = self::state();
		$plan     = self::plan();
		$done     = array(
			'transients' => 0,
			'scheduler'  => 0,
		);
		$skipped  = array();
		foreach ( array( 'transients', 'scheduler' ) as $key ) {
			if ( ! $plan[ $key ]['on'] ) {
				continue;
			}
			$state['prev'][ $key ] = $plan[ $key ]['candidates'];
			if ( $plan[ $key ]['tripped'] ) {
				$skipped[ $key ] = $plan[ $key ]['candidates'];
				continue;
			}
			if ( 0 === $plan[ $key ]['candidates'] || microtime( true ) > $deadline ) {
				continue;
			}
			$done[ $key ] = 'scheduler' === $key
				? ActionSchedulerCleanup::purgeOldest( ActionSchedulerCleanup::cutoff( (int) $set['scheduler_days'] ), self::CAP )
				: self::purgeTransients( self::CAP );
		}
		$state['time']    = time();
		$state['done']    = $done;
		$state['skipped'] = $skipped;
		update_option( self::STATE, $state, false );
		if ( $done['transients'] || $done['scheduler'] ) {
			ActionLog::add( 'auto_cleanup', $done['transients'] + $done['scheduler'], sprintf( 'Automatic cleanup: %1$d expired transients and %2$d Action Scheduler rows.', $done['transients'], $done['scheduler'] ) );
		}
		foreach ( $skipped as $key => $n ) {
			ActionLog::add( 'auto_cleanup_skipped', 0, sprintf( 'Automatic cleanup skipped %1$s: %2$d candidates is more than the safety limit allows. Review and run it by hand.', 'scheduler' === $key ? 'Action Scheduler history' : 'expired transients', $n ) );
		}
		self::unlock();
		return array(
			'ran'        => true,
			'reason'     => '',
			'transients' => $done['transients'],
			'scheduler'  => $done['scheduler'],
		);
	}

	/** @return array{time:int,prev:array<string,int>,done:array<string,int>,skipped:array<string,int>} */
	public static function state(): array {
		$s = get_option( self::STATE, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'time'    => (int) ( $s['time'] ?? 0 ),
			'prev'    => array_map( 'intval', (array) ( $s['prev'] ?? array() ) ),
			'done'    => array_map( 'intval', (array) ( $s['done'] ?? array() ) ),
			'skipped' => array_map( 'intval', (array) ( $s['skipped'] ?? array() ) ),
		);
	}

	/** add_option fails when the row exists, so two runs can't both pass. A lock older than ten minutes is a crashed run. */
	public static function lock( string $name = self::LOCK ): bool {
		if ( add_option( $name, (string) time(), '', false ) ) {
			return true;
		}
		if ( time() - (int) get_option( $name, 0 ) > self::LOCK_SECONDS ) {
			delete_option( $name );
			return add_option( $name, (string) time(), '', false );
		}
		return false;
	}

	public static function unlock( string $name = self::LOCK ): void {
		delete_option( $name );
	}

	private static function purgeTransients( int $limit ): int {
		global $wpdb;
		$names = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND CAST(option_value AS UNSIGNED) < %d ORDER BY option_id ASC LIMIT %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
				time(),
				$limit
			)
		);
		$n     = 0;
		foreach ( $names as $name ) {
			$name = (string) $name;
			if ( str_starts_with( $name, '_site_transient_timeout_' ) ) {
				$ok = delete_site_transient( substr( $name, strlen( '_site_transient_timeout_' ) ) );
			} else {
				$ok = delete_transient( substr( $name, strlen( '_transient_timeout_' ) ) );
			}
			// A timeout row without a value row is still expired debris.
			if ( ! $ok ) {
				delete_option( $name );
			}
			++$n;
		}
		return $n;
	}
}
