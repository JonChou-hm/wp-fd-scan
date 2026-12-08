<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cron;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery

use Tablewright\DatabaseManager\Actions\ActionLog;
use Tablewright\DatabaseManager\Postmeta\Dupes;
use Tablewright\DatabaseManager\Trash\Trash;

/**
 * The scheduled events WordPress keeps in the "cron" option, and the extra copies of recurring ones. The option is
 * read once and written once per click, with core's own _get_cron_array() and _set_cron_array(). Whatever is removed
 * goes to the plugin trash first. Event arguments are kept for a restore and are never shown.
 */
final class Events {
	public static function available(): bool {
		return function_exists( '_get_cron_array' ) && function_exists( '_set_cron_array' );
	}

	/** @return array<mixed> */
	public static function read(): array {
		if ( ! self::available() ) {
			return array();
		}
		$c = _get_cron_array();
		return is_array( $c ) ? $c : array();
	}

	/** Size of the stored option, in bytes. */
	public static function bytes(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT LENGTH( option_value ) FROM %i WHERE option_name = %s', $wpdb->options, 'cron' ) );
	}

	/**
	 * @return array{events:int,hooks:int,recurring:int,single:int,overdue:int,bytes:int,disabled:bool,top:list<array{hook:string,events:int,recurring:bool,next:int,handler:bool}>}
	 */
	public static function report(): array {
		$s   = Rules::summary( self::read(), time() );
		$top = array();
		foreach ( $s['top'] as $t ) {
			$top[] = $t + array( 'handler' => (bool) has_action( $t['hook'] ) );
		}
		return array(
			'bytes'    => self::bytes(),
			'disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'top'      => $top,
		) + $s;
	}

	/** @return array{count:int,hooks:int,top:list<array{hook:string,count:int}>} The extra copies of recurring events. */
	public static function preview(): array {
		$d  = Rules::duplicates( self::read() );
		$by = array();
		foreach ( $d as $i ) {
			$by[ $i['hook'] ] = ( $by[ $i['hook'] ] ?? 0 ) + 1;
		}
		arsort( $by );
		$top = array();
		foreach ( array_slice( $by, 0, 5, true ) as $hook => $n ) {
			$top[] = array(
				'hook'  => (string) $hook,
				'count' => $n,
			);
		}
		return array(
			'count' => count( $d ),
			'hooks' => count( $by ),
			'top'   => $top,
		);
	}

	/**
	 * Moves up to PER_CLICK extra copies to the trash and writes the cron array once, after counting again.
	 *
	 * @return array{ok:bool,reason?:string,moved:int,left:int,group_key?:string}
	 */
	public static function apply( int $expected ): array {
		if ( ! self::available() ) {
			return array(
				'ok'     => false,
				'reason' => 'unavailable',
				'moved'  => 0,
				'left'   => 0,
			);
		}
		$cron = self::read();
		$dups = Rules::duplicates( $cron );
		if ( count( $dups ) !== $expected ) {
			return array(
				'ok'     => false,
				'reason' => 'changed',
				'moved'  => 0,
				'left'   => count( $dups ),
			);
		}
		// Keep the batch small enough for the trash to copy in one insert. An event whose arguments can't be encoded stays put.
		$cap   = Dupes::byteCap();
		$pack  = array();
		$bytes = 0;
		foreach ( array_slice( $dups, 0, Rules::PER_CLICK ) as $d ) {
			$row  = array(
				'ts'    => $d['ts'],
				'hook'  => $d['hook'],
				'key'   => $d['key'],
				'entry' => $cron[ $d['ts'] ][ $d['hook'] ][ $d['key'] ],
			);
			$json = wp_json_encode( $row );
			if ( false === $json ) {
				continue;
			}
			if ( $pack && $bytes + strlen( $json ) > $cap ) {
				break;
			}
			$pack[] = $row;
			$bytes += strlen( $json );
		}
		if ( ! $pack ) {
			return array(
				'ok'    => true,
				'moved' => 0,
				'left'  => count( $dups ),
			);
		}
		$groupKey = 'c' . bin2hex( random_bytes( 8 ) );
		if ( 0 === Trash::add( 'cron', 'Duplicate cron events', $groupKey, count( $pack ), array( 'rows' => $pack ) ) ) {
			return array(
				'ok'     => false,
				'reason' => 'trash_failed',
				'moved'  => 0,
				'left'   => count( $dups ),
			);
		}
		// Read again right before the write, so what WP-Cron did meanwhile is kept, and remove only what is still there.
		$fresh = self::read();
		$items = array();
		foreach ( $pack as $p ) {
			if ( isset( $fresh[ $p['ts'] ][ $p['hook'] ][ $p['key'] ] ) ) {
				$items[] = array(
					'ts'   => $p['ts'],
					'hook' => $p['hook'],
					'key'  => $p['key'],
				);
			}
		}
		$res = $items ? _set_cron_array( Rules::remove( $fresh, $items ), true ) : true;
		if ( true !== $res ) {
			Trash::purgeGroup( $groupKey );
			return array(
				'ok'     => false,
				'reason' => 'write_failed',
				'moved'  => 0,
				'left'   => count( $dups ),
			);
		}
		ActionLog::add( 'cron_dupes', count( $items ), 'Moved duplicate cron events to the trash.' );
		return array(
			'ok'        => true,
			'moved'     => count( $items ),
			'left'      => count( Rules::duplicates( self::read() ) ),
			'group_key' => $groupKey,
		);
	}
}
