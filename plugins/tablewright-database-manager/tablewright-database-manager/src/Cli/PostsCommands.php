<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Posts\PostCleaner;
use Tablewright\DatabaseManager\Posts\Rules;
use WP_CLI;

/**
 * Deletes old auto-drafts and trashed posts for good. Without --yes it only says what it would do.
 * Drafts, pending, private, scheduled and published posts can't be chosen.
 */
final class PostsCommands {
	/**
	 * Deletes auto-drafts and trashed posts that are old enough, for good. This can not be undone.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : auto-draft, trash or both (default).
	 *
	 * [--older-than=<days>]
	 * : Age in days. Trashed posts are counted from the day they were trashed. At least 7 for auto-drafts and 30 for trash. Default is the saved choice for each kind.
	 *
	 * [--post-type=<type>]
	 * : Only this post type. It must be a public type with an admin screen, and not attachment.
	 *
	 * [--yes]
	 * : Really do it.
	 *
	 * [--confirm=<word>]
	 * : Required with --yes: DELETE.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright posts --status=trash --older-than=60
	 *     wp tablewright posts --status=trash --post-type=page --yes --confirm=DELETE
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function __invoke( array $args, array $assoc ): void {
		$status = $assoc['status'] ?? 'both';
		$map    = array(
			'auto-draft' => 'draft',
			'trash'      => 'trash',
		);
		if ( 'both' !== $status && ! isset( $map[ $status ] ) ) {
			WP_CLI::error( '--status must be auto-draft, trash or both. Drafts, pending, private, scheduled and published posts can not be cleaned.' );
		}
		$only = $assoc['post-type'] ?? null;
		if ( null !== $only && ! in_array( $only, PostCleaner::types(), true ) ) {
			WP_CLI::error( '--post-type must be a public post type with an admin screen. Media files, orders and internal types can not be cleaned.' );
		}
		$saved = PostCleaner::choices();
		$days  = array();
		foreach ( Rules::KINDS as $kind => $k ) {
			if ( 'both' !== $status && $map[ $status ] !== $kind ) {
				continue;
			}
			$age = isset( $assoc['older-than'] ) ? (int) $assoc['older-than'] : $saved[ $kind ];
			if ( $age < $k['min'] ) {
				WP_CLI::error( sprintf( '--older-than must be at least %1$d days for %2$s.', $k['min'], 'draft' === $kind ? 'auto-drafts' : 'trashed posts' ) );
			}
			$days[ $kind ] = $age;
		}
		$p = PostCleaner::preview( $days, $only );
		foreach ( $p['kinds'] as $kind => $row ) {
			WP_CLI::log( sprintf( '%s older than %d days: %d', 'draft' === $kind ? 'auto-draft' : 'trash', $row['days'], $row['count'] ) );
		}
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( sprintf( 'Would delete %d posts for good. This can not be undone. Re-run with --yes --confirm=%s.', $p['total'], Rules::confirmWord() ) );
			return;
		}
		if ( Rules::confirmWord() !== ( $assoc['confirm'] ?? '' ) ) {
			WP_CLI::error( sprintf( 'Deleting posts for good needs --confirm=%s.', Rules::confirmWord() ) );
		}
		$deleted = 0;
		while ( true ) {
			$left = PostCleaner::preview( $days, $only )['total'];
			if ( 0 === $left ) {
				break;
			}
			$r = PostCleaner::apply( $left, 60.0, $days, $only );
			if ( ! $r['ok'] ) {
				WP_CLI::error( 'The number of posts changed while it was running. Try again.' );
			}
			$deleted += $r['deleted'];
			if ( 0 === $r['deleted'] ) {
				break;
			}
		}
		WP_CLI::success( sprintf( 'Deleted %d posts for good.', $deleted ) );
	}
}
