<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Embeds\Embeds;
use Tablewright\DatabaseManager\Embeds\TermCleaner;
use WP_CLI;

/**
 * Deletes term relationships that point at posts that no longer exist, then lets WordPress recount the terms.
 * Without --yes it only says what it would do.
 */
final class TermsCommands {
	/**
	 * Deletes term relationships whose post is gone.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Really do it.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright terms
	 *     wp tablewright terms --yes
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function __invoke( array $args, array $assoc ): void {
		$p = TermCleaner::preview();
		WP_CLI::log( sprintf( 'Term relationships without a post: %d (%d terms to recount)', $p['rows'], $p['terms'] ) );
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( 'Would delete them. Re-run with --yes.' );
			return;
		}
		$deleted = 0;
		while ( true ) {
			$left = TermCleaner::preview()['rows'];
			if ( 0 === $left ) {
				break;
			}
			$r = TermCleaner::apply( $left );
			if ( ! $r['ok'] ) {
				WP_CLI::error( 'The number of rows changed while it was running. Try again.' );
			}
			$deleted += $r['deleted'];
			if ( 0 === $r['deleted'] ) {
				break;
			}
		}
		delete_transient( Embeds::CACHE );
		WP_CLI::success( sprintf( 'Deleted %d rows.', $deleted ) );
	}
}
