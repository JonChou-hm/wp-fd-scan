<?php
/**
 * The work queue. Uploads never wait for Proofestry beyond the small inline calls: bigger files, bulk runs, link snapshots and the optional checks are queued
 * here and worked off by WP-Cron (or `wp proofestry queue run`), a little at a time, paced to the plan's rate limit. Nothing in the queue holds a file or a key.
 *
 * @package Proofestry
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Proofestry_Queue {

	const OPTION   = 'proofestry_queue';
	const HOOK     = 'proofestry_tick';
	const MAX      = 100000;
	const LOCK     = 'proofestry_tick_lock';
	const MAX_TRIES = 4;

	/**
	 * @return void
	 */
	public static function hooks() {
		add_action( self::HOOK, array( __CLASS__, 'tick' ) );
	}

	/**
	 * @return array Queue entries keyed 'type:id:kind'.
	 */
	public static function all() {
		$q = get_option( self::OPTION, array() );
		return is_array( $q ) ? $q : array();
	}

	/**
	 * @param string $type 'attachment' or 'post'.
	 * @param int    $id   Id.
	 * @param string $kind Kind.
	 * @return string
	 */
	private static function key( $type, $id, $kind ) {
		return $type . ':' . (int) $id . ':' . $kind;
	}

	/**
	 * Queue a task (once). Returns false when the queue is full.
	 *
	 * @param string $type 'attachment' or 'post'.
	 * @param int    $id   Id.
	 * @param string $kind Kind (see Proofestry_Tasks::WEIGHTS).
	 * @param array  $opts Options kept with the entry (mark: profile).
	 * @param int    $delay Seconds before it is due.
	 * @return bool
	 */
	public static function add( $type, $id, $kind, array $opts = array(), $delay = 0 ) {
		return self::add_many( array( array( $type, $id, $kind, $opts ) ), $delay ) > 0;
	}

	/**
	 * Queue many tasks with one write.
	 *
	 * @param array[] $items Each array( type, id, kind, opts ).
	 * @param int     $delay Seconds before the first is due.
	 * @return int How many were added (those already queued are not repeated).
	 */
	public static function add_many( array $items, $delay = 0 ) {
		$q     = self::all();
		$added = 0;
		foreach ( $items as $item ) {
			$key = self::key( $item[0], $item[1], $item[2] );
			if ( isset( $q[ $key ] ) ) {
				continue;
			}
			if ( count( $q ) >= self::MAX ) {
				break;
			}
			$q[ $key ] = array( 't' => $item[0], 'i' => (int) $item[1], 'k' => $item[2], 'o' => isset( $item[3] ) ? $item[3] : array(), 'due' => time() + (int) $delay, 'n' => 0 );
			++$added;
		}
		if ( $added ) {
			update_option( self::OPTION, $q, false );
			self::kick( 3 );
		}
		return $added;
	}

	/**
	 * Make sure a tick is scheduled soon.
	 *
	 * @param int $in Seconds from now.
	 * @return void
	 */
	public static function kick( $in = 30 ) {
		$next = wp_next_scheduled( self::HOOK );
		if ( ! $next || $next > time() + max( 1, (int) $in ) + 60 ) {
			wp_schedule_single_event( time() + max( 1, (int) $in ), self::HOOK );
		}
	}

	/**
	 * Remove tasks from the queue.
	 *
	 * @param string|null $kind Only this kind (null: everything).
	 * @return int Removed.
	 */
	public static function clear( $kind = null ) {
		$q = self::all();
		$n = 0;
		foreach ( $q as $key => $item ) {
			if ( null === $kind || $item['k'] === $kind ) {
				unset( $q[ $key ] );
				++$n;
			}
		}
		update_option( self::OPTION, $q, false );
		return $n;
	}

	/**
	 * @return array Counts by kind and the total waiting.
	 */
	public static function summary() {
		$by = array();
		foreach ( self::all() as $item ) {
			$by[ $item['k'] ] = ( $by[ $item['k'] ] ?? 0 ) + 1;
		}
		return array( 'total' => array_sum( $by ), 'by_kind' => $by, 'paused_until' => (int) get_option( 'proofestry_pause_until', 0 ) );
	}

	/**
	 * Units left on the plan right now (cached for a few seconds). Null when unknown.
	 *
	 * @return int|null
	 */
	private static function units_left() {
		$cached = get_transient( 'proofestry_units' );
		if ( is_array( $cached ) ) {
			return $cached['left'];
		}
		$usage = ( new Proofestry_Client( Proofestry_Settings::key() ) )->usage();
		$left  = ! is_wp_error( $usage ) && isset( $usage['bucket']['remaining'] ) ? (int) $usage['bucket']['remaining'] : null;
		set_transient( 'proofestry_units', array( 'left' => $left ), 10 );
		return $left;
	}

	/**
	 * Work off due tasks for up to `$budget` seconds (a step may run longer when it uploads a big file). Safe to call from several processes at once.
	 *
	 * @param int $budget Seconds.
	 * @return array Counts: done, failed, waiting.
	 */
	public static function tick( $budget = 40 ) {
		$stats = array( 'done' => 0, 'failed' => 0, 'skipped' => 0, 'waiting' => 0 );
		if ( get_transient( self::LOCK ) ) {
			return $stats;
		}
		set_transient( self::LOCK, 1, 300 );
		if ( function_exists( 'ignore_user_abort' ) ) {
			ignore_user_abort( true );
		}
		$start = time();
		try {
			$q = (int) get_option( 'proofestry_pause_until', 0 ) > time() ? array() : self::all(); // paused (rate limited or the key was refused): do nothing, but still reschedule below
			uasort(
				$q,
				static function ( $a, $b ) {
					return $a['due'] <=> $b['due'];
				}
			);
			foreach ( $q as $key => $item ) {
				if ( time() - $start >= $budget ) {
					break;
				}
				if ( $item['due'] > time() ) {
					continue;
				}
				$weight = Proofestry_Tasks::WEIGHTS[ $item['k'] ] ?? 1;
				$left   = self::units_left();
				if ( null !== $left && $left < $weight + 2 ) {                     // the plan's bucket is empty: wait for it to refill
					self::update( $key, array( 'due' => time() + 30 ) );
					++$stats['waiting'];
					break;
				}
				$r = Proofestry_Tasks::step( $item['t'], $item['i'], $item['k'], is_array( $item['o'] ) ? $item['o'] : array() );
				delete_transient( 'proofestry_units' );
				switch ( $r['state'] ) {
					case 'done':
					case 'skip':
						self::remove( $key );
						if ( 'done' === $r['state'] ) {
							++$stats['done'];
						} else {
							++$stats['skipped'];
							self::skipped( $item, $r );
						}
						Proofestry_Log::add( $item['k'], $item['i'], $r['state'] );
						break;
					case 'wait':
						self::update( $key, array( 'due' => time() + max( 1, (int) $r['seconds'] ) ) );
						++$stats['waiting'];
						break;
					case 'defer':
						self::update( $key, array( 'due' => time() + (int) $r['seconds'] ) );
						update_option( 'proofestry_pause_until', time() + min( (int) $r['seconds'], 120 ), false );
						++$stats['waiting'];
						break 2;
					case 'halt':
						update_option( 'proofestry_pause_until', time() + 900, false );
						update_option( 'proofestry_key_problem', sanitize_text_field( isset( $r['message'] ) ? $r['message'] : '' ), false );
						Proofestry_Log::add( $item['k'], $item['i'], 'halt', isset( $r['message'] ) ? $r['message'] : '' );
						break 2;
					default:
						$tries = (int) $item['n'] + 1;
						if ( ! empty( $r['retry'] ) && $tries < self::MAX_TRIES ) {
							self::update( $key, array( 'n' => $tries, 'due' => time() + 60 * $tries ) );
							++$stats['waiting'];
						} else {
							self::remove( $key );
							++$stats['failed'];
							Proofestry_Log::add( $item['k'], $item['i'], 'fail', isset( $r['message'] ) ? $r['message'] : '' );
							self::failed( $item, $r );
						}
				}
			}
			if ( $stats['done'] ) {
				delete_option( 'proofestry_key_problem' );
			}
		} finally {
			delete_transient( self::LOCK );
		}
		$left = self::all();
		if ( $left ) {
			$soonest = min( array_column( $left, 'due' ) );
			$pause   = (int) get_option( 'proofestry_pause_until', 0 );
			self::kick( max( 5, max( $soonest, $pause ) - time() ) );
		}
		return $stats;
	}

	/**
	 * Run the queue until it is empty or `$timeout` seconds pass (WP-CLI and tests).
	 *
	 * @param int      $timeout  Seconds.
	 * @param callable $progress Called with the stats after each tick.
	 * @return array Totals.
	 */
	public static function run_all( $timeout = 600, $progress = null ) {
		$totals = array( 'done' => 0, 'failed' => 0, 'skipped' => 0 );
		$start  = time();
		delete_option( 'proofestry_pause_until' );
		while ( self::all() && time() - $start < $timeout ) {
			$r = self::tick( 25 );
			foreach ( $totals as $k => $v ) {
				$totals[ $k ] += $r[ $k ];
			}
			if ( $progress ) {
				call_user_func( $progress, $r, count( self::all() ) );
			}
			if ( ! $r['done'] && ! $r['failed'] && ! $r['skipped'] ) {
				sleep( 2 );
				delete_option( 'proofestry_pause_until' );
				foreach ( self::all() as $key => $item ) {   // in a foreground run waiting is just sleeping: make everything due
					self::update( $key, array( 'due' => time() ) );
				}
			}
		}
		return $totals;
	}

	/**
	 * @param string $key Entry key.
	 * @return void
	 */
	private static function remove( $key ) {
		$q = self::all();
		unset( $q[ $key ] );
		update_option( self::OPTION, $q, false );
	}

	/**
	 * @param string $key   Entry key.
	 * @param array  $patch Fields to change.
	 * @return void
	 */
	private static function update( $key, array $patch ) {
		$q = self::all();
		if ( isset( $q[ $key ] ) ) {
			$q[ $key ] = array_merge( $q[ $key ], $patch );
			update_option( self::OPTION, $q, false );
		}
	}

	/**
	 * A task was skipped: leave a visible mark where the reason matters.
	 *
	 * @param array $item Queue entry.
	 * @param array $r    Step result.
	 * @return void
	 */
	private static function skipped( $item, $r ) {
		if ( 'attachment' === $item['t'] && 'clean' === $item['k'] && isset( $r['reason'] ) && 'credentials' === $r['reason'] ) {
			update_post_meta( $item['i'], '_proofestry_clean', array( 'status' => 'skipped', 'reason' => 'credentials', 'at' => time() ) );
		}
	}

	/**
	 * A task failed for good: record it on the attachment so it shows in the Media Library, and in the log.
	 *
	 * @param array $item Queue entry.
	 * @param array $r    Step result.
	 * @return void
	 */
	private static function failed( $item, $r ) {
		if ( 'attachment' === $item['t'] ) {
			update_post_meta( $item['i'], '_proofestry_failed_' . $item['k'], array( 'message' => isset( $r['message'] ) ? sanitize_text_field( $r['message'] ) : '', 'at' => time() ) );
		}
	}
}

/**
 * A short log of what the plugin did (kinds and ids only, never file content, names or keys), for the dashboard widget.
 */
class Proofestry_Log {

	const OPTION = 'proofestry_log';

	/**
	 * @param string $kind    Kind.
	 * @param int    $id      Attachment or post id.
	 * @param string $result  done, skip, fail or halt.
	 * @param string $message Optional short reason.
	 * @return void
	 */
	public static function add( $kind, $id, $result, $message = '' ) {
		$log   = get_option( self::OPTION, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array( 'at' => time(), 'kind' => $kind, 'id' => (int) $id, 'result' => $result, 'message' => substr( sanitize_text_field( $message ), 0, 160 ) );
		update_option( self::OPTION, array_slice( $log, -40 ), false );
	}

	/**
	 * @return array Newest first.
	 */
	public static function recent() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? array_reverse( $log ) : array();
	}
}
