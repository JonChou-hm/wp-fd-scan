<?php
/**
 * Opt-in timing log for measuring where processing time goes (M5b).
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * Writes `[tagduck-timing] {json}` lines through error_log() when the constant
 * `TAGDUCK_DEBUG_TIMING` is true (wp-config.php; not an option, not in the UI).
 * Disabled: every call returns after one cheap check and nothing is built or
 * logged. No network calls are ever made here.
 *
 * Privacy (best effort): only whitelisted field names are written, and only
 * numbers, bools, short identifier-like strings (no spaces, no slashes, not
 * starting with `td_`) or lists/maps of those pass. Callers must still not
 * hand over content on purpose.
 */
final class Timing {

	public const PREFIX = '[tagduck-timing] ';

	/** Fields that may appear in a line (besides `event` and `t`). */
	private const ALLOWED = array(
		'hook',
		'job',
		'remote_job',
		'import',
		'item',
		'items',
		'count',
		'scheduled_for',
		'ran_at',
		'lag',
		'delay',
		'status',
		'api_status',
		'poll_after',
		'last_progress_at',
		'counts',
		'delayed',
		'jobs',
		'uploaded',
		'total',
		'failures',
		'reason',
		'ensured',
	);

	/**
	 * Test seam: forced on/off (null = read the constant).
	 *
	 * @var bool|null
	 */
	private static ?bool $forced = null;

	/**
	 * Test seam: replaces error_log().
	 *
	 * @var callable|null
	 */
	private static $sink = null;

	/**
	 * Test seam. Call with (null, null) to reset.
	 *
	 * @param bool|null     $enabled Forced state.
	 * @param callable|null $sink    Receives the finished line.
	 * @return void
	 */
	public static function configure( ?bool $enabled, ?callable $sink = null ): void {
		self::$forced = $enabled;
		self::$sink   = $sink;
	}

	/**
	 * Whether the log is on.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		if ( null !== self::$forced ) {
			return self::$forced;
		}

		return defined( 'TAGDUCK_DEBUG_TIMING' ) && true === constant( 'TAGDUCK_DEBUG_TIMING' );
	}

	/**
	 * Logs one event.
	 *
	 * @param string              $event  Event name.
	 * @param array<string,mixed> $fields Whitelisted fields (others are dropped).
	 * @return void
	 */
	public static function event( string $event, array $fields = array() ): void {
		if ( ! self::enabled() ) {
			return;
		}
		$line = array(
			'event' => $event,
			't'     => round( microtime( true ), 4 ),
		);
		foreach ( $fields as $key => $value ) {
			if ( ! in_array( $key, self::ALLOWED, true ) ) {
				continue;
			}
			$clean = self::clean( $value );
			if ( null !== $clean ) {
				$line[ $key ] = $clean;
			}
		}
		$json = wp_json_encode( $line );
		if ( ! is_string( $json ) ) {
			return;
		}
		if ( null !== self::$sink ) {
			( self::$sink )( self::PREFIX . $json );
			return;
		}
		error_log( self::PREFIX . $json ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * Keeps numbers, bools, short identifier-like strings, and lists / maps of those.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Nesting depth.
	 * @return mixed|null Null = drop.
	 */
	private static function clean( $value, int $depth = 0 ) {
		if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			if ( 0 === stripos( $value, 'td_' ) ) {
					return null;
			}
				return 1 === preg_match( '/^[A-Za-z0-9_:.\-+]{1,64}$/', $value ) ? $value : null;
		}
		if ( is_array( $value ) && $depth < 1 ) {
			$out = array();
			foreach ( array_slice( $value, 0, 200, true ) as $k => $v ) {
				$c = self::clean( $v, $depth + 1 );
				if ( null !== $c && ( is_int( $k ) || 1 === preg_match( '/^[A-Za-z0-9_\-]{1,32}$/', $k ) ) ) {
					$out[ $k ] = $c;
				}
			}
			return $out;
		}

		return null;
	}
}
