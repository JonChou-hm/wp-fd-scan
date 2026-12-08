<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\OptionGroup;
use Tablewright\DatabaseManager\OwnerResolver;

/** Turns autoload off for one scanned group. Only a flag changes. The data is never touched. */
final class AutoloadToggle {
	/** The group must come from the last scan, and must not be core or ours. @return array<string,mixed>|null */
	public static function allowedGroup( string $prefix ): ?array {
		$row = OptionGroup::fromReport( $prefix );
		if ( null === $row || 'core' === $row['owner']['kind'] || OwnerResolver::isOwn( $prefix ) ) {
			return null;
		}
		return $row;
	}

	/** @return list<string> Names in the group that autoload right now. */
	public static function names( string $prefix, bool $grouped ): array {
		return array_keys( OptionGroup::names( $prefix, $grouped, true ) );
	}

	/** @return array{ok:bool,count:int,reason?:string} */
	public static function apply( string $prefix, int $expected ): array {
		$group = self::allowedGroup( $prefix );
		if ( null === $group ) {
			return array(
				'ok'     => false,
				'count'  => 0,
				'reason' => 'not_allowed',
			);
		}
		$names = self::names( $prefix, (bool) $group['grouped'] );
		if ( count( $names ) !== $expected ) {
			return array(
				'ok'    => false,
				'count' => count( $names ),
			);
		}
		wp_set_option_autoload_values( array_fill_keys( $names, false ) );
		ActionLog::add( 'autoload_off', count( $names ), 'Turned off autoload for ' . $prefix . '…', $names );
		return array(
			'ok'    => true,
			'count' => count( $names ),
		);
	}

	/** Turns autoload back on for everything the log entry changed. */
	public static function undo( int $index ): bool {
		$entry = ActionLog::all()[ $index ] ?? null;
		if ( ! $entry || 'autoload_off' !== $entry['action'] || empty( $entry['undo'] ) || $entry['undone'] ) {
			return false;
		}
		wp_set_option_autoload_values( array_fill_keys( (array) $entry['undo'], true ) );
		ActionLog::markUndone( $index );
		return true;
	}
}
