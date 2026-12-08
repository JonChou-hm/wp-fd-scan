<?php
/**
 * WP-CLI commands for IndexNow.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Cli;

use UPGeoSEO\IndexNow\Eligibility;
use UPGeoSEO\IndexNow\Key;
use UPGeoSEO\IndexNow\Log;
use UPGeoSEO\IndexNow\Queue;
use UPGeoSEO\IndexNow\Result;
use UPGeoSEO\Rest\IndexNowController;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Submits URLs to IndexNow and shows the key, the queue and the log.
 */
final class Command {

	/**
	 * Registers `wp upgeoseo indexnow`.
	 */
	public static function register(): void {
		WP_CLI::add_command( 'upgeoseo indexnow', self::class );
	}

	/**
	 * Submits URLs of this site, or every published post, to IndexNow now.
	 *
	 * ## OPTIONS
	 *
	 * [<url>...]
	 * : URLs on this site.
	 *
	 * [--all]
	 * : Every published, indexable post of the enabled post types.
	 *
	 * ## EXAMPLES
	 *
	 *     wp upgeoseo indexnow submit https://example.com/hello-world/
	 *     wp upgeoseo indexnow submit --all
	 *
	 * @param string[]             $args       URLs.
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	public function submit( $args, $assoc_args ): void {
		if ( ! Eligibility::enabled() ) {
			WP_CLI::error( 'IndexNow is off, or the site asks search engines not to index it (Settings > Reading).' );
		}
		$urls = empty( $assoc_args['all'] ) ? array() : IndexNowController::all_published();
		foreach ( $args as $url ) {
			$urls[ $url ] = 0;
		}
		if ( ! $urls ) {
			WP_CLI::error( 'Nothing to submit: pass URLs of this site, or --all.' );
		}
		Queue::add( $urls );
		self::report( Queue::flush() );
	}

	/**
	 * Shows whether IndexNow is on, the key file, the queue and the last submissions.
	 *
	 * @subcommand status
	 */
	public function status(): void {
		$next = wp_next_scheduled( Queue::EVENT );
		WP_CLI::log( 'Enabled:   ' . ( Eligibility::enabled() ? 'yes' : 'no (off, or the site discourages search engines)' ) );
		WP_CLI::log( 'Key file:  ' . Key::url() );
		WP_CLI::log( 'Queue:     ' . count( Queue::all() ) . ' URLs' . ( false === $next ? '' : ', sending at ' . gmdate( 'Y-m-d H:i:s', (int) $next ) . ' UTC' ) );
		WP_CLI::log( 'Last submissions:' );
		foreach ( array_slice( Log::entries(), 0, 10 ) as $entry ) {
			WP_CLI::log(
				sprintf(
					'  %s UTC  HTTP %d  %d URLs  %s',
					gmdate( 'Y-m-d H:i:s', (int) $entry['time'] ),
					(int) $entry['status'],
					(int) $entry['count'],
					(string) $entry['message']
				)
			);
		}
	}

	/**
	 * Prints the key, or replaces it.
	 *
	 * ## OPTIONS
	 *
	 * [--regenerate]
	 * : Replace the key with a new random one.
	 *
	 * @param string[]             $args       Unused.
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	public function key( $args, $assoc_args ): void {
		$key = empty( $assoc_args['regenerate'] ) ? Key::get() : Key::regenerate();
		WP_CLI::log( $key );
		WP_CLI::log( Key::url() );
	}

	/**
	 * Sends the queue now instead of waiting for WP-Cron.
	 */
	public function flush(): void {
		self::report( Queue::flush() );
	}

	/**
	 * Prints one line per request, then success or failure.
	 *
	 * @param Result[] $results Results.
	 */
	private static function report( array $results ): void {
		if ( ! $results ) {
			WP_CLI::success( 'Nothing to send: the queue is empty.' );
			return;
		}
		$failed = 0;
		foreach ( $results as $result ) {
			WP_CLI::log( sprintf( '%d URLs: HTTP %d, %s', $result->count, $result->status, $result->message ) );
			$failed += $result->ok() ? 0 : 1;
		}
		if ( $failed > 0 ) {
			WP_CLI::error( sprintf( '%d of %d requests failed. See `wp upgeoseo indexnow status`.', $failed, count( $results ) ) );
		}
		WP_CLI::success( 'Submitted.' );
	}
}
