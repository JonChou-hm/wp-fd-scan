<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\RevisionTrimmer;
use Tablewright\DatabaseManager\Trash\Trash;

/** The two things an owner can tune. Each is clamped on the way in and on the way out. */
final class Settings {
	public const OPTION_REVISIONS = 'tablewright_dm_revisions_keep';
	public const OPTION_ABILITIES = 'tablewright_dm_abilities';
	public const OPTION_AUTO      = 'tablewright_dm_auto';
	public const OPTION_ALERTS    = 'tablewright_dm_alerts';
	public const MIN_DAYS         = 7;
	public const MAX_DAYS         = 90;
	public const MIN_REVISIONS    = 1;
	public const MAX_REVISIONS    = 50;

	public static function trashDays(): int {
		return Trash::days();
	}

	public static function revisionsKeep(): int {
		return max( self::MIN_REVISIONS, min( self::MAX_REVISIONS, (int) get_option( self::OPTION_REVISIONS, RevisionTrimmer::DEFAULT_KEEP ) ) );
	}

	/** @return array{transients:bool,scheduler:bool,scheduler_days:int} Both switches are off until the owner turns them on. */
	public static function autoCleanup(): array {
		$v = get_option( self::OPTION_AUTO, array() );
		$v = is_array( $v ) ? $v : array();
		return array(
			'transients'     => ! empty( $v['transients'] ),
			'scheduler'      => ! empty( $v['scheduler'] ),
			'scheduler_days' => max( 30, min( 365, (int) ( $v['scheduler_days'] ?? 90 ) ) ),
		);
	}

	public static function saveAutoCleanup( bool $transients, bool $scheduler, int $days ): void {
		update_option(
			self::OPTION_AUTO,
			array(
				'transients'     => $transients,
				'scheduler'      => $scheduler,
				'scheduler_days' => max( 30, min( 365, $days ) ),
			),
			false
		);
	}

	/** @return array{autoload:bool,growth:bool,email:bool,autoload_kb:int,growth_pct:int} Everything is off until the owner turns it on. */
	public static function alerts(): array {
		$v = get_option( self::OPTION_ALERTS, array() );
		$v = is_array( $v ) ? $v : array();
		return array(
			'autoload'    => ! empty( $v['autoload'] ),
			'growth'      => ! empty( $v['growth'] ),
			'email'       => ! empty( $v['email'] ),
			'autoload_kb' => max( 200, min( 10000, (int) ( $v['autoload_kb'] ?? 1000 ) ) ),
			'growth_pct'  => max( 5, min( 200, (int) ( $v['growth_pct'] ?? 20 ) ) ),
		);
	}

	public static function saveAlerts( bool $autoload, bool $growth, bool $email, int $autoloadKb, int $growthPct ): void {
		update_option(
			self::OPTION_ALERTS,
			array(
				'autoload'    => $autoload,
				'growth'      => $growth,
				'email'       => $email,
				'autoload_kb' => max( 200, min( 10000, $autoloadKb ) ),
				'growth_pct'  => max( 5, min( 200, $growthPct ) ),
			),
			false
		);
	}

	/** Off unless the owner turned it on. */
	public static function abilitiesOn(): bool {
		return '1' === (string) get_option( self::OPTION_ABILITIES, '0' );
	}

	/**
	 * Out-of-range numbers are pulled into range, not rejected.
	 *
	 * @param bool|null $abilities Null leaves the abilities switch as it is.
	 */
	public static function save( int $days, int $keep, ?bool $abilities = null ): void {
		if ( null !== $abilities ) {
			update_option( self::OPTION_ABILITIES, $abilities ? '1' : '0', false );
		}
		update_option( Trash::OPTION_DAYS, max( self::MIN_DAYS, min( self::MAX_DAYS, $days ) ), false );
		update_option( self::OPTION_REVISIONS, max( self::MIN_REVISIONS, min( self::MAX_REVISIONS, $keep ) ), false );
	}
}
