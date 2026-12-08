<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Postmeta;

defined( 'ABSPATH' ) || exit;

/** Pure rules for edit locks and duplicate meta. No WordPress calls, so they are easy to test. */
final class Rules {
	public const LOCK_MIN_DAYS  = 2;
	public const LOCK_DEF_DAYS  = 7;
	public const MAX_DAYS       = 3650;
	public const LOCK_PER_CLICK = 2000;

	public const DUPE_CHUNK     = 5000;     // Posts (by id range) checked in one query.
	public const DUPE_BUDGET    = 15.0;     // Seconds one admin click may spend checking.
	public const DUPE_PER_CLICK = 1000;     // Rows moved in one click.
	public const DUPE_MAX_BYTES = 20971520; // Or this many bytes of values, whichever comes first.
	public const DUPE_KEYS      = 10;       // Keys offered on the screen.

	/** A WordPress edit lock is "timestamp:user_id". Anything else is not ours to judge. */
	public static function lockTime( string $value ): ?int {
		return 1 === preg_match( '/^(\d{1,12}):\d{1,12}$/D', $value, $m ) ? (int) $m[1] : null;
	}

	public static function lockDays( int $days ): int {
		return max( self::LOCK_MIN_DAYS, min( self::MAX_DAYS, $days ) );
	}

	/**
	 * Which keys of the last scan are offered for a duplicate check: keys and prefix groups ("prefix*") with more than
	 * one row, biggest first, as the scan listed them.
	 *
	 * @param list<array<string,mixed>> $rows The scan's post meta rows.
	 * @return list<string>
	 */
	public static function pickKeys( array $rows ): array {
		$out = array();
		foreach ( $rows as $r ) {
			if ( count( $out ) >= self::DUPE_KEYS ) {
				break;
			}
			if ( (int) ( $r['rows'] ?? 0 ) < 2 || '' === (string) ( $r['prefix'] ?? '' ) ) {
				continue;
			}
			$out[] = (string) $r['prefix'] . ( ! empty( $r['grouped'] ) ? '*' : '' );
		}
		return $out;
	}
}
