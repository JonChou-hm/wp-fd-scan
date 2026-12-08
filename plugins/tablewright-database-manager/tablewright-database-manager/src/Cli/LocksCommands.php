<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Postmeta\Locks;
use Tablewright\DatabaseManager\Postmeta\Rules;
use WP_CLI;

/** Moves stale edit locks to the plugin trash, where they can be restored. Without --yes it only says what it would do. */
final class LocksCommands {
	/**
	 * Moves stale edit locks to the trash.
	 *
	 * ## OPTIONS
	 *
	 * [--older-than=<days>]
	 * : Age in days. At least 2. Default is the saved choice (7).
	 *
	 * [--yes]
	 * : Really do it.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright locks
	 *     wp tablewright locks --older-than=30 --yes
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function __invoke( array $args, array $assoc ): void {
		$days = isset( $assoc['older-than'] ) ? (int) $assoc['older-than'] : Locks::days();
		if ( $days < Rules::LOCK_MIN_DAYS ) {
			WP_CLI::error( sprintf( '--older-than must be at least %d days.', Rules::LOCK_MIN_DAYS ) );
		}
		$p = Locks::preview( $days );
		WP_CLI::log( sprintf( '%d edit locks older than %d days%s.', $p['count'], $days, $p['count'] > 0 ? ', the oldest from ' . $p['oldest'] : '' ) );
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( sprintf( 'Would move %d edit locks to the trash. Re-run with --yes.', $p['count'] ) );
			return;
		}
		$moved = 0;
		while ( true ) {
			$left = Locks::preview( $days )['count'];
			if ( 0 === $left ) {
				break;
			}
			$r = Locks::apply( $left, $days );
			if ( ! $r['ok'] ) {
				WP_CLI::error( 'The number of locks changed while it was running. Try again.' );
			}
			$moved += $r['moved'];
			if ( 0 === $r['moved'] ) {
				break;
			}
		}
		WP_CLI::success( sprintf( 'Moved %d edit locks to the trash.', $moved ) );
	}
}
