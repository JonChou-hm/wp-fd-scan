<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Embeds\EmbedCleaner;
use Tablewright\DatabaseManager\Embeds\Embeds;
use Tablewright\DatabaseManager\Embeds\Keys;
use WP_CLI;

/**
 * Clears the oEmbed cache. WordPress rebuilds it when a page is viewed, unless the original is gone.
 * Without --yes it only says what it would do.
 */
final class EmbedsCommands {
	/**
	 * Moves old oEmbed cache entries to this plugin's trash, and optionally deletes old cache posts for good.
	 *
	 * ## OPTIONS
	 *
	 * [--older-than=<days>]
	 * : Age in days. At least 30. Default is the saved choice.
	 *
	 * [--yes]
	 * : Really do it. Cache entries go to the trash, where they can be restored.
	 *
	 * [--confirm=<word>]
	 * : DELETE. Also deletes old oEmbed cache posts for good, which can not be undone.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright embeds
	 *     wp tablewright embeds --older-than=60 --yes
	 *     wp tablewright embeds --yes --confirm=DELETE
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function __invoke( array $args, array $assoc ): void {
		$days = isset( $assoc['older-than'] ) ? (int) $assoc['older-than'] : Embeds::days();
		if ( $days < Keys::MIN_DAYS ) {
			WP_CLI::error( sprintf( '--older-than must be at least %d days.', Keys::MIN_DAYS ) );
		}
		$meta  = EmbedCleaner::previewMeta( $days );
		$posts = EmbedCleaner::previewPosts( $days );
		WP_CLI::log( sprintf( 'Cache entries in post meta older than %d days: %d', $days, $meta['entries'] ) );
		WP_CLI::log( sprintf( 'oEmbed cache posts older than %d days: %d', $days, $posts['entries'] ) );
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( 'Would move the cache entries to the trash. Re-run with --yes. Add --confirm=DELETE to also delete the cache posts for good.' );
			return;
		}
		$moved = 0;
		while ( true ) {
			$left = EmbedCleaner::previewMeta( $days )['entries'];
			if ( 0 === $left ) {
				break;
			}
			$r = EmbedCleaner::trashMeta( $left, $days );
			if ( ! $r['ok'] ) {
				WP_CLI::error( 'The number of entries changed while it was running, or the trash could not store them. Try again.' );
			}
			$moved += $r['moved'];
			if ( 0 === $r['moved'] ) {
				break;
			}
		}
		WP_CLI::log( sprintf( 'Moved %d cache entries to the trash. Restore them with: wp tablewright trash restore', $moved ) );
		$deleted = 0;
		if ( 'DELETE' === ( $assoc['confirm'] ?? '' ) ) {
			while ( true ) {
				$left = EmbedCleaner::previewPosts( $days )['entries'];
				if ( 0 === $left ) {
					break;
				}
				$r = EmbedCleaner::deletePosts( $left, $days, 60.0 );
				if ( ! $r['ok'] || 0 === $r['deleted'] ) {
					break;
				}
				$deleted += $r['deleted'];
			}
		} elseif ( $posts['entries'] > 0 ) {
			WP_CLI::log( sprintf( 'Left %d cache posts alone. Add --confirm=DELETE to delete them for good.', $posts['entries'] ) );
		}
		delete_transient( Embeds::CACHE );
		WP_CLI::success( sprintf( 'Moved %d cache entries to the trash, deleted %d cache posts.', $moved, $deleted ) );
	}
}
