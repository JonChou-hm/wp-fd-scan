<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\ActionSchedulerCleanup;
use Tablewright\DatabaseManager\Actions\RevisionTrimmer;
use Tablewright\DatabaseManager\Actions\TransientCleaner;
use Tablewright\DatabaseManager\Settings;
use WP_CLI;

/**
 * The three cleanups that have no trash: expired transients, old revisions, finished Action Scheduler history.
 * Each says what it would delete and does nothing until you pass --yes. The count is read again before deleting.
 */
final class CleanupCommands {
	/**
	 * Deletes expired transients.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Really delete them.
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function transients( array $args, array $assoc ): void {
		$n = TransientCleaner::preview();
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( sprintf( 'Would delete %d expired transients. Re-run with --yes.', $n ) );
			return;
		}
		$res = TransientCleaner::apply( $n );
		$this->finish( $res, 'expired transients' );
	}

	/**
	 * Deletes old revisions beyond the newest few per post. This can't be undone.
	 *
	 * ## OPTIONS
	 *
	 * [--keep=<n>]
	 * : Revisions to keep per post, 1 to 50. Default is the setting (5 unless changed).
	 *
	 * [--yes]
	 * : Really delete them.
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function revisions( array $args, array $assoc ): void {
		$keep = isset( $assoc['keep'] ) ? (int) $assoc['keep'] : Settings::revisionsKeep();
		if ( $keep < 1 || $keep > 50 ) {
			WP_CLI::error( '--keep must be between 1 and 50.' );
		}
		$n = RevisionTrimmer::preview( $keep );
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( sprintf( 'Would delete %d old revisions, keeping the newest %d per post. This can not be undone. Re-run with --yes.', $n, $keep ) );
			return;
		}
		$this->finish( RevisionTrimmer::apply( $keep, $n ), 'old revisions' );
	}

	/**
	 * Deletes finished Action Scheduler history older than N days. This can't be undone.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<n>]
	 * : Age in days, 7 to 3650. Default is the automatic cleanup setting (90 unless changed).
	 *
	 * [--yes]
	 * : Really delete it.
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function scheduler( array $args, array $assoc ): void {
		$days = isset( $assoc['days'] ) ? (int) $assoc['days'] : (int) Settings::autoCleanup()['scheduler_days'];
		if ( $days < 7 || $days > 3650 ) {
			WP_CLI::error( '--days must be between 7 and 3650.' );
		}
		if ( ! ActionSchedulerCleanup::available() ) {
			WP_CLI::error( 'Action Scheduler is not installed on this site.' );
		}
		$cutoff = ActionSchedulerCleanup::cutoff( $days );
		$n      = ActionSchedulerCleanup::preview( $cutoff );
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( sprintf( 'Would delete %d finished Action Scheduler rows older than %d days. This can not be undone. Re-run with --yes.', $n, $days ) );
			return;
		}
		$this->finish( ActionSchedulerCleanup::apply( $cutoff, $n ), 'Action Scheduler rows' );
	}

	/** @param array<string,mixed> $res */
	private function finish( array $res, string $what ): void {
		if ( empty( $res['ok'] ) ) {
			WP_CLI::error( sprintf( 'Nothing was deleted. The number of %s changed while it was running. Try again.', $what ) );
		}
		WP_CLI::success( sprintf( 'Deleted %d %s.', (int) $res['count'], $what ) );
	}
}
