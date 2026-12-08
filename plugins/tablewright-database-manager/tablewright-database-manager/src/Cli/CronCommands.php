<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Cron\Events;
use WP_CLI;

/** Reads the cron option, and with --yes moves duplicate recurring events to the plugin trash. Event arguments are never printed. */
final class CronCommands {
	/**
	 * Shows what fills the cron option and moves duplicate recurring events to the trash.
	 *
	 * A copy counts only when another event has the same hook, arguments, schedule and interval. The one due soonest
	 * stays. Single events are never touched. Without --yes it only reports.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Really move the duplicates.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright cron
	 *     wp tablewright cron --yes
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function __invoke( array $args, array $assoc ): void {
		if ( ! Events::available() ) {
			WP_CLI::error( 'This WordPress does not offer the cron functions this command needs.' );
		}
		$r = Events::report();
		WP_CLI::log( sprintf( 'The cron option is %d bytes: %d events for %d hooks (%d recurring, %d single), %d more than an hour overdue.', $r['bytes'], $r['events'], $r['hooks'], $r['recurring'], $r['single'], $r['overdue'] ) );
		if ( $r['disabled'] ) {
			WP_CLI::log( 'WP-Cron is switched off (DISABLE_WP_CRON), so events only run from a real cron job.' );
		}
		foreach ( $r['top'] as $t ) {
			WP_CLI::log( sprintf( '  %s: %d events, %s', $t['hook'], $t['events'], $t['recurring'] ? 'recurring' : 'single' ) );
		}
		$p = Events::preview();
		WP_CLI::log( sprintf( '%d extra copies of recurring events for %d hooks.', $p['count'], $p['hooks'] ) );
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( sprintf( 'Would move %d duplicate events to the trash. Re-run with --yes.', $p['count'] ) );
			return;
		}
		$moved = 0;
		while ( true ) {
			$left = Events::preview()['count'];
			if ( 0 === $left ) {
				break;
			}
			$x = Events::apply( $left );
			if ( ! $x['ok'] ) {
				WP_CLI::error( 'changed' === ( $x['reason'] ?? '' ) ? 'The cron events changed while it was running. Try again.' : 'The events could not be moved (' . ( $x['reason'] ?? 'unknown' ) . ').' );
			}
			$moved += $x['moved'];
			if ( 0 === $x['moved'] ) {
				break;
			}
		}
		WP_CLI::success( sprintf( 'Moved %d duplicate events to the trash.', $moved ) );
	}
}
