<?php

namespace Neuroon\Connector\Backfill;

defined( 'ABSPATH' ) || exit;

final class Pace {
	public const DEFAULT_RATE     = 60;
	public const MIN_DELAY        = 60;
	public const MAX_DELAY        = 1800;
	public const SCAN_PER_RATE    = 4;
	public const BACKLOG_PER_RATE = 3;

	public static function rate( ?int $rate ): int {
		$value = null === $rate ? (int) apply_filters( 'nrn_connector_backfill_rate', self::DEFAULT_RATE ) : $rate;
		return max( 1, min( 600, $value ) );
	}

	public static function interval(): int {
		return max( 5, min( 3600, (int) apply_filters( 'nrn_connector_backfill_interval', self::MIN_DELAY ) ) );
	}

	public static function budget( int $rate, int $interval ): int {
		return max( 1, (int) round( $rate * $interval / 60 ) );
	}

	public static function backoff( int $delay ): int {
		return min( self::MAX_DELAY, max( self::MIN_DELAY * 2, $delay * 2 ) );
	}
}
