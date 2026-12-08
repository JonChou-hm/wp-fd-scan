<?php
/**
 * WP-CLI commands:
 *   wp substack import /path/to/export.zip   Run the whole export queue in one process.
 *   wp substack refile                       Re-run filing rules over imported posts.
 *
 * @package toposeo-importer-for-substack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	return;
}

/**
 * Manage the Substack import from the command line.
 */
class TOPOSUB_CLI {

	/**
	 * Import an export .zip to completion.
	 *
	 * ## OPTIONS
	 *
	 * <zip>
	 * : Path to the Substack export .zip.
	 *
	 * @param array $args Positional args.
	 */
	public function import( $args ) {
		list( $zip ) = $args;
		if ( ! file_exists( $zip ) ) {
			WP_CLI::error( "File not found: {$zip}" );
		}
		$prepared = toposub_prepare_import( $zip );
		if ( is_wp_error( $prepared ) ) {
			WP_CLI::error( $prepared->get_error_message() );
		}
		$total = (int) get_option( 'toposub_import_total', 0 );
		WP_CLI::log( "Queued {$total} post(s). Importing…" );

		while ( get_option( 'toposub_import_queue', array() ) ) {
			toposub_run_import_batch( 20 );
			$remaining = count( get_option( 'toposub_import_queue', array() ) );
			WP_CLI::log( sprintf( '… %d of %d done', $total - $remaining, $total ) );
		}

		$stats = get_option( 'toposub_import_stats', array() );
		WP_CLI::success(
			sprintf(
				'Added %d, updated %d, skipped %d.',
				(int) ( $stats['added'] ?? 0 ),
				(int) ( $stats['updated'] ?? 0 ),
				(int) ( $stats['skipped'] ?? 0 )
			)
		);
	}

	/**
	 * Re-run the filing rules over previously imported posts.
	 */
	public function refile() {
		$count = toposub_refile_posts();
		WP_CLI::success( sprintf( '%d post(s) re-filed.', (int) $count ) );
	}
}

WP_CLI::add_command( 'substack', 'TOPOSUB_CLI' );
