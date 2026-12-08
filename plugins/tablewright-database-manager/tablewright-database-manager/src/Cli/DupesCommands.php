<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Postmeta\Dupes;
use WP_CLI;

/** Moves exact duplicate post meta of one key to the plugin trash. Without --yes it only counts. No web time limit here. */
final class DupesCommands {
	/**
	 * Counts, and with --yes moves, exact duplicates of one post meta key to the trash.
	 *
	 * Only rows with the same post, the same key and exactly the same value (compared as binary). The oldest row stays.
	 *
	 * ## OPTIONS
	 *
	 * --key=<key>
	 * : The post meta key, or a start followed by a star (my_plugin_*) for every key that starts with it. It must exist.
	 *
	 * [--yes]
	 * : Really do it.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright dupes --key=_my_plugin_data
	 *     wp tablewright dupes --key=_my_plugin_data --yes
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function __invoke( array $args, array $assoc ): void {
		$key = $assoc['key'] ?? '';
		if ( ! Dupes::exists( $key ) ) {
			WP_CLI::error( '--key must be a post meta key that exists.' );
		}
		$n = Dupes::count( $key, 86400.0 )['count'];
		WP_CLI::log( sprintf( '%d duplicate rows of %s.', $n, $key ) );
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( sprintf( 'Would move %d rows to the trash. Re-run with --yes.', $n ) );
			return;
		}
		$moved = 0;
		$left  = $n;
		$first = true;
		while ( $left > 0 ) {
			$r = Dupes::apply( $key, $left, 86400.0, $first );
			if ( ! $r['ok'] ) {
				WP_CLI::error( 'The number of duplicates changed while it was running. Try again.' );
			}
			$first = false;
			if ( 0 === $r['moved'] ) {
				break;
			}
			$moved += $r['moved'];
			$left   = $r['left'];
		}
		WP_CLI::success( sprintf( 'Moved %d duplicate rows to the trash.', $moved ) );
	}
}
