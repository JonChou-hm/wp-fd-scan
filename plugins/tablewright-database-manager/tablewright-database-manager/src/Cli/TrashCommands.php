<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Trash\Trash;
use WP_CLI;

/** What has been moved to the trash. Listing and restoring are safe. Purging needs --yes. */
final class TrashCommands {
	/**
	 * Lists trashed groups. No stored values.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table (default), json or csv.
	 *
	 * @subcommand list
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function list_( array $args, array $assoc ): void {
		$rows = array();
		foreach ( Trash::groups() as $g ) {
			$rows[] = array(
				'group_key'  => (string) $g['group_key'],
				'kind'       => (string) $g['kind'],
				'label'      => (string) $g['label'],
				'rows'       => (int) $g['items'],
				'bytes'      => (int) $g['bytes'],
				'created_at' => (string) $g['created_at'],
				'expires_at' => (string) $g['expires_at'],
			);
		}
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'group_key', 'kind', 'label', 'rows', 'bytes', 'created_at', 'expires_at' ) );
	}

	/**
	 * Puts a trashed group back exactly as it was. Safe to run twice.
	 *
	 * ## OPTIONS
	 *
	 * <group_key>
	 * : The group_key from `wp tablewright trash list`.
	 *
	 * @param list<string> $args
	 */
	public function restore( array $args ): void {
		$res = Trash::restoreGroup( sanitize_key( $args[0] ) );
		if ( empty( $res['ok'] ) ) {
			WP_CLI::error( 'Not restored: ' . (string) ( $res['reason'] ?? 'unknown' ) . '.' );
		}
		if ( ! empty( $res['kept'] ) ) {
			WP_CLI::warning( sprintf( '%d item(s) stay in the trash. The site holds different data under the same name now.', (int) $res['kept'] ) );
		}
		WP_CLI::success( sprintf( 'Restored %d.', (int) ( $res['restored'] ?? 0 ) ) );
	}

	/**
	 * Deletes a trashed group for good. Without --yes it only says what it would do.
	 *
	 * ## OPTIONS
	 *
	 * <group_key>
	 * : The group_key from `wp tablewright trash list`.
	 *
	 * [--yes]
	 * : Really delete it.
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function purge( array $args, array $assoc ): void {
		$key   = sanitize_key( $args[0] );
		$match = array_filter( Trash::groups(), static fn( array $g ): bool => $g['group_key'] === $key );
		if ( ! $match ) {
			WP_CLI::error( 'No trashed group with that key.' );
		}
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( 'Would delete the trashed group ' . $key . ' for good. Re-run with --yes.' );
			return;
		}
		Trash::purgeGroup( $key );
		WP_CLI::success( 'Deleted.' );
	}
}
