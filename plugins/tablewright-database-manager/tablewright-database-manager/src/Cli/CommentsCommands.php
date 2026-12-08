<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Comments\CommentCleaner;
use Tablewright\DatabaseManager\Comments\Rules;
use WP_CLI;

/**
 * Deletes old spam and trashed comments for good. Without --yes it only says what it would do.
 * Approved, pending and held comments can't be chosen.
 */
final class CommentsCommands {
	/**
	 * Deletes spam and trashed comments that are old enough, for good. This can not be undone.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : spam, trash or both (default).
	 *
	 * [--older-than=<days>]
	 * : Age in days, counted from when the comment was marked as spam or trashed. At least 7. Default is the saved choice for each kind.
	 *
	 * [--yes]
	 * : Really do it.
	 *
	 * [--confirm=<word>]
	 * : Required with --yes: DELETE.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright comments --status=spam --older-than=30
	 *     wp tablewright comments --status=spam --older-than=30 --yes --confirm=DELETE
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function __invoke( array $args, array $assoc ): void {
		$status = $assoc['status'] ?? 'both';
		if ( ! in_array( $status, array( 'spam', 'trash', 'both' ), true ) ) {
			WP_CLI::error( '--status must be spam, trash or both. Approved, pending and held comments can not be cleaned.' );
		}
		$saved = CommentCleaner::choices();
		$days  = array();
		foreach ( Rules::KINDS as $kind => $k ) {
			if ( 'both' !== $status && $status !== $kind ) {
				continue;
			}
			$age = isset( $assoc['older-than'] ) ? (int) $assoc['older-than'] : $saved[ $kind ];
			if ( $age < $k['min'] ) {
				WP_CLI::error( sprintf( '--older-than must be at least %d days.', $k['min'] ) );
			}
			$days[ $kind ] = $age;
		}
		$p = CommentCleaner::preview( $days );
		foreach ( $p['kinds'] as $kind => $row ) {
			WP_CLI::log( sprintf( '%s older than %d days: %d', $kind, $row['days'], $row['count'] ) );
		}
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( sprintf( 'Would delete %d comments for good. This can not be undone. Re-run with --yes --confirm=%s.', $p['total'], Rules::confirmWord() ) );
			return;
		}
		if ( Rules::confirmWord() !== ( $assoc['confirm'] ?? '' ) ) {
			WP_CLI::error( sprintf( 'Deleting comments for good needs --confirm=%s.', Rules::confirmWord() ) );
		}
		$deleted = 0;
		while ( true ) {
			$left = CommentCleaner::preview( $days )['total'];
			if ( 0 === $left ) {
				break;
			}
			$r = CommentCleaner::apply( $left, 60.0, $days );
			if ( ! $r['ok'] ) {
				WP_CLI::error( 'The number of comments changed while it was running. Try again.' );
			}
			$deleted += $r['deleted'];
			if ( 0 === $r['deleted'] ) {
				break;
			}
		}
		WP_CLI::success( sprintf( 'Deleted %d comments for good.', $deleted ) );
	}
}
