<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Alerts;

defined( 'ABSPATH' ) || exit;

/** The decisions behind the growth alerts. No WordPress calls, so they are easy to test. */
final class Rules {
	public const REFIRE_RATIO = 1.2;  // The number has to grow another 20% before the same alert speaks again.
	public const REFIRE_DAYS  = 30;   // Or this many days have to pass.
	public const EMAIL_DAYS   = 7;    // At most one email per alert per week.
	public const SNOOZE_DAYS  = 7;

	public static function autoloadOver( int $bytes, int $limitKb ): bool {
		return $bytes > $limitKb * 1024;
	}

	/**
	 * Growth in percent between the newest snapshot at least $days old and the latest one.
	 *
	 * @param list<array{day:string,db_bytes:int}> $series Oldest first.
	 */
	public static function growthPercent( array $series, int $days, string $today ): ?float {
		if ( count( $series ) < 2 ) {
			return null;
		}
		$latest = $series[ count( $series ) - 1 ];
		$cut    = gmdate( 'Y-m-d', strtotime( $today . ' UTC' ) - $days * 86400 );
		$base   = null;
		foreach ( $series as $row ) {
			if ( $row['day'] <= $cut ) {
				$base = $row;
			}
		}
		if ( null === $base || $base['db_bytes'] <= 0 ) {
			return null;
		}
		return ( $latest['db_bytes'] - $base['db_bytes'] ) / $base['db_bytes'] * 100;
	}

	public static function growthOver( ?float $percent, int $limitPercent ): bool {
		return null !== $percent && $percent > $limitPercent;
	}

	/**
	 * Whether an alert that is over its limit should speak now. It speaks the first time, again when the number
	 * grew another 20%, or again after 30 days. Otherwise it stays quiet, so the same warning is not repeated daily.
	 *
	 * @param array{notified_value?:float,notified_at?:int}|null $last
	 */
	public static function shouldNotify( ?array $last, float $value, int $now ): bool {
		if ( null === $last || empty( $last['notified_at'] ) ) {
			return true;
		}
		return $value >= ( (float) ( $last['notified_value'] ?? 0 ) ) * self::REFIRE_RATIO
			|| $now - (int) $last['notified_at'] >= self::REFIRE_DAYS * 86400;
	}

	public static function mayEmail( ?int $lastEmailAt, int $now ): bool {
		return null === $lastEmailAt || 0 === $lastEmailAt || $now - $lastEmailAt >= self::EMAIL_DAYS * 86400;
	}

	public static function snoozed( ?int $until, int $now ): bool {
		return null !== $until && $until > $now;
	}
}
