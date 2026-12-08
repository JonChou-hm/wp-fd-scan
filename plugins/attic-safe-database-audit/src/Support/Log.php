<?php
namespace Attic\Support;

defined( 'ABSPATH' ) || exit;

/**
 * In-memory scan log.  Entries accumulate during a single tick, get
 * returned in the AJAX response, then are cleared.  The frontend
 * accumulates them in the DOM across ticks.
 */
final class Log {

	private const MAX_ENTRIES = 200;

	/** @var array<int,array{time:string,level:string,message:string}> */
	private static array $entries = [];

	public static function clear(): void {
		self::$entries = [];
	}

	/**
	 * @param string $level  info | warn | error | ok
	 */
	public static function add( string $level, string $message ): void {
		if ( count( self::$entries ) >= self::MAX_ENTRIES ) {
			array_shift( self::$entries );
		}
		self::$entries[] = [
			'time'    => gmdate( 'H:i:s' ),
			'level'   => $level,
			'message' => $message,
		];
	}

	/** @return array<int,array{time:string,level:string,message:string}> */
	public static function get(): array {
		return self::$entries;
	}
}
