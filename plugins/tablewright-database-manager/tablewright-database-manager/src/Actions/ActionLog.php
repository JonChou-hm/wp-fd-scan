<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

/** A short local record of what the plugin changed, with undo data where undo is possible. */
final class ActionLog {
	public const OPTION = 'tablewright_dm_log';
	private const MAX   = 100;

	/** Set to 'CLI' for command line runs, so the log says where a change came from. */
	private static ?string $source = null;

	public static function setSource( ?string $source ): void {
		self::$source = $source;
	}

	/** @param list<string>|null $undoNames Option names whose autoload can be turned back on. */
	public static function add( string $action, int $count, string $detail, ?array $undoNames = null ): void {
		$log = self::all();
		array_unshift(
			$log,
			array(
				'time'   => time(),
				'user'   => get_current_user_id(),
				'action' => $action,
				'count'  => $count,
				'detail' => null === self::$source ? $detail : $detail . ' (' . self::$source . ')',
				'undo'   => $undoNames,
				'undone' => false,
			)
		);
		update_option( self::OPTION, array_slice( $log, 0, self::MAX ), false );
	}

	/** @return list<array<string,mixed>> */
	public static function all(): array {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? array_values( $log ) : array();
	}

	public static function markUndone( int $index ): void {
		$log = self::all();
		if ( isset( $log[ $index ] ) ) {
			$log[ $index ]['undone'] = true;
			$log[ $index ]['undo']   = null;
			update_option( self::OPTION, $log, false );
		}
	}
}
