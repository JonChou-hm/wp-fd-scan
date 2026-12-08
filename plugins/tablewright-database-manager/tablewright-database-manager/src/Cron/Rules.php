<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cron;

defined( 'ABSPATH' ) || exit;

/**
 * Pure rules for the cron array WordPress keeps in the "cron" option: timestamp => hook => md5 of the arguments => event.
 * No WordPress calls, so they are easy to test. Arguments are carried but never read or shown.
 */
final class Rules {
	public const PER_CLICK    = 5000;
	public const LATE_SECONDS = 3600; // Overdue means more than an hour late.
	public const TOP          = 15;

	/**
	 * Every event in the array, flattened. The "version" entry and anything that is not an event are skipped.
	 *
	 * @param array<mixed> $cron
	 * @return list<array{ts:int,hook:string,key:string,schedule:string,interval:int}> Schedule is '' for a single event.
	 */
	public static function events( array $cron ): array {
		$out = array();
		foreach ( $cron as $ts => $hooks ) {
			if ( ! is_int( $ts ) || ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $instances ) {
				if ( ! is_array( $instances ) ) {
					continue;
				}
				foreach ( $instances as $key => $e ) {
					if ( ! is_array( $e ) ) {
						continue;
					}
					$out[] = array(
						'ts'       => $ts,
						'hook'     => (string) $hook,
						'key'      => (string) $key,
						'schedule' => isset( $e['schedule'] ) && is_string( $e['schedule'] ) ? $e['schedule'] : '',
						'interval' => isset( $e['interval'] ) ? (int) $e['interval'] : 0,
					);
				}
			}
		}
		return $out;
	}

	/**
	 * The extra copies of a recurring event: the same hook, the same arguments (the key), the same schedule and the same
	 * interval. The one due soonest stays. A single event is never a duplicate, however many there are.
	 *
	 * @param array<mixed> $cron
	 * @return list<array{ts:int,hook:string,key:string}> Earliest first.
	 */
	public static function duplicates( array $cron ): array {
		$keep = array();
		$all  = array();
		foreach ( self::events( $cron ) as $e ) {
			if ( '' === $e['schedule'] ) {
				continue;
			}
			$id = $e['hook'] . "\0" . $e['key'] . "\0" . $e['schedule'] . "\0" . $e['interval'];
			if ( ! isset( $keep[ $id ] ) || $e['ts'] < $keep[ $id ] ) {
				$keep[ $id ] = $e['ts'];
			}
			$all[] = array( $id, $e );
		}
		$out = array();
		foreach ( $all as [ $id, $e ] ) {
			if ( $e['ts'] !== $keep[ $id ] ) {
				$out[] = array(
					'ts'   => $e['ts'],
					'hook' => $e['hook'],
					'key'  => $e['key'],
				);
			}
		}
		usort( $out, static fn( array $a, array $b ): int => array( $a['ts'], $a['hook'], $a['key'] ) <=> array( $b['ts'], $b['hook'], $b['key'] ) );
		return $out;
	}

	/**
	 * The array without these events. Empty hooks and empty timestamps go too, the way core's own unschedule does, and
	 * every other entry (including "version") is left exactly as it was.
	 *
	 * @param array<mixed>                                  $cron
	 * @param list<array{ts:int,hook:string,key:string}> $items
	 * @return array<mixed>
	 */
	public static function remove( array $cron, array $items ): array {
		foreach ( $items as $i ) {
			unset( $cron[ $i['ts'] ][ $i['hook'] ][ $i['key'] ] );
			if ( isset( $cron[ $i['ts'] ][ $i['hook'] ] ) && array() === $cron[ $i['ts'] ][ $i['hook'] ] ) {
				unset( $cron[ $i['ts'] ][ $i['hook'] ] );
			}
			if ( isset( $cron[ $i['ts'] ] ) && array() === $cron[ $i['ts'] ] ) {
				unset( $cron[ $i['ts'] ] );
			}
		}
		return $cron;
	}

	/**
	 * Counts and the busiest hooks. Hook names, counts and times only.
	 *
	 * @param array<mixed> $cron
	 * @return array{events:int,hooks:int,recurring:int,single:int,overdue:int,top:list<array{hook:string,events:int,recurring:bool,next:int}>}
	 */
	public static function summary( array $cron, int $now ): array {
		$by        = array();
		$recurring = 0;
		$overdue   = 0;
		$events    = self::events( $cron );
		foreach ( $events as $e ) {
			if ( ! isset( $by[ $e['hook'] ] ) ) {
				$by[ $e['hook'] ] = array(
					'hook'      => $e['hook'],
					'events'    => 0,
					'recurring' => false,
					'next'      => $e['ts'],
				);
			}
			++$by[ $e['hook'] ]['events'];
			$by[ $e['hook'] ]['next'] = min( $by[ $e['hook'] ]['next'], $e['ts'] );
			if ( '' !== $e['schedule'] ) {
				$by[ $e['hook'] ]['recurring'] = true;
				++$recurring;
			}
			if ( $e['ts'] < $now - self::LATE_SECONDS ) {
				++$overdue;
			}
		}
		usort( $by, static fn( array $a, array $b ): int => 0 !== ( $b['events'] <=> $a['events'] ) ? $b['events'] <=> $a['events'] : strcmp( $a['hook'], $b['hook'] ) );
		return array(
			'events'    => count( $events ),
			'hooks'     => count( $by ),
			'recurring' => $recurring,
			'single'    => count( $events ) - $recurring,
			'overdue'   => $overdue,
			'top'       => array_slice( $by, 0, self::TOP ),
		);
	}
}
