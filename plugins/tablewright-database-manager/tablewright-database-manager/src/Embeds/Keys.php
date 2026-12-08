<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Embeds;

defined( 'ABSPATH' ) || exit;

/**
 * The meta keys WordPress uses for its oEmbed cache: `_oembed_<md5>` holds the HTML and `_oembed_time_<md5>` holds when
 * it was fetched. No WordPress calls, so it is easy to test. Only keys of exactly this shape are ever handled.
 */
final class Keys {
	public const MIN_DAYS = 30;
	public const MAX_DAYS = 3650;

	public static function isTimeKey( string $key ): bool {
		return 1 === preg_match( '/^_oembed_time_[0-9a-f]{32}$/D', $key );
	}

	public static function isValueKey( string $key ): bool {
		return 1 === preg_match( '/^_oembed_[0-9a-f]{32}$/D', $key );
	}

	/** The key that holds the HTML for a time key, or null when it is not a time key. */
	public static function valueKeyFor( string $timeKey ): ?string {
		return self::isTimeKey( $timeKey ) ? '_oembed_' . substr( $timeKey, strlen( '_oembed_time_' ) ) : null;
	}

	public static function days( int $days ): int {
		return max( self::MIN_DAYS, min( self::MAX_DAYS, $days ) );
	}

	/** Whether a stored time is a real timestamp that is old enough. A blank or non-numeric value is never old enough. */
	public static function oldEnough( string $stored, int $now, int $days ): bool {
		return 1 === preg_match( '/^[0-9]{1,12}$/D', $stored ) && (int) $stored > 0 && (int) $stored < $now - self::days( $days ) * 86400;
	}
}
