<?php
/**
 * WP-CLI: wp upgeoseo visibility.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Cli;

use UPGeoSEO\Google\Api;
use UPGeoSEO\Google\Connection;
use UPGeoSEO\Google\Sync;
use UPGeoSEO\Visibility\Store;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the latest AI visibility run and asks for a snapshot.
 */
final class VisibilityCommand {

	/**
	 * Seconds between polls of a running snapshot.
	 */
	const POLL = 15;

	/**
	 * Polls before giving up (6 minutes).
	 */
	const MAX_POLLS = 24;

	/**
	 * Registers `wp upgeoseo visibility`.
	 */
	public static function register(): void {
		WP_CLI::add_command( 'upgeoseo visibility', self::class );
	}

	/**
	 * Shows the latest run: citation rate, cited and mentioned prompts, engines, and the next run or snapshot date.
	 *
	 * ## EXAMPLES
	 *
	 *     wp upgeoseo visibility status
	 */
	public function status(): void {
		if ( ! Connection::is_usable() ) {
			WP_CLI::log( 'Not connected. Connect in Settings → UPGeoSEO → Connection.' );
			return;
		}
		$run = Store::get()['run'];
		if ( null === $run ) {
			WP_CLI::log( 'No AI visibility run yet. Run: wp upgeoseo visibility snapshot' );
		} else {
			self::print_run( $run );
		}
		$next = Sync::cache()['site']['visibility'] ?? array();
		foreach ( array(
			'next_run_at'      => 'Next run:',
			'next_snapshot_at' => 'Next snapshot:',
		) as $key => $label ) {
			if ( ! empty( $next[ $key ] ) ) {
				WP_CLI::log( sprintf( '%-15s %s', $label, $next[ $key ] ) );
			}
		}
	}

	/**
	 * Asks UPGeoSEO for an AI visibility snapshot and waits for it (up to 6 minutes).
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Pro: skip the 7-day cache.
	 *
	 * ## EXAMPLES
	 *
	 *     wp upgeoseo visibility snapshot
	 *
	 * @param string[]             $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	public function snapshot( $args, $assoc_args ): void {
		if ( ! Connection::is_usable() ) {
			WP_CLI::error( 'Not connected.' );
		}
		$result = Api::visibility_snapshot( ! empty( $assoc_args['force'] ) );
		if ( is_wp_error( $result ) ) {
			$details = Api::error_details( $result );
			WP_CLI::error( $result->get_error_message() . ( ! empty( $details['next_available_at'] ) ? ' Next snapshot: ' . $details['next_available_at'] . '.' : '' ) );
		}
		$run  = Store::run( $result['body'] );
		$poll = 0;
		while ( null !== $run && in_array( $run['status'], array( 'queued', 'running' ), true ) && $poll < self::MAX_POLLS ) {
			++$poll;
			sleep( self::POLL );
			$next = Api::visibility_run( $run['id'] );
			if ( is_wp_error( $next ) ) {
				WP_CLI::error( $next->get_error_message() );
			}
			$run    = Store::run( $next['body'] );
			$result = $next;
		}
		if ( null === $run ) {
			WP_CLI::error( 'UPGeoSEO answered without a run.' );
		}
		if ( 'failed' === $run['status'] ) {
			WP_CLI::error( 'The snapshot failed on UPGeoSEO. Try again later.' );
		}
		if ( in_array( $run['status'], array( 'queued', 'running' ), true ) ) {
			WP_CLI::error( 'The snapshot is still running; see it later with: wp upgeoseo visibility status' );
		}
		Store::save_run( $result['body'] );
		self::print_run( $run );
		WP_CLI::success( $run['cached'] ? 'Snapshot from the last 7 days.' : 'Snapshot done.' );
	}

	/**
	 * Prints a run's summary.
	 *
	 * @param array<string, mixed> $run Run from Store.
	 */
	private static function print_run( array $run ): void {
		WP_CLI::log( sprintf( '%-15s %s (%s, %s)', 'Run:', $run['id'], $run['kind'], $run['status'] ) );
		WP_CLI::log( sprintf( '%-15s %s', 'Finished:', '' !== $run['finished_at'] ? $run['finished_at'] : '—' ) );
		WP_CLI::log( sprintf( '%-15s %d%%', 'Citation rate:', (int) round( $run['summary']['citation_rate'] * 100 ) ) );
		WP_CLI::log( sprintf( '%-15s %d of %d prompts cited, %d mentioned', 'Prompts:', $run['summary']['cited'], $run['summary']['prompts'], $run['summary']['mentioned'] ) );
		$engines = array();
		foreach ( $run['engines'] as $engine ) {
			$engines[] = $engine['engine'] . ' ' . $engine['status'];
		}
		WP_CLI::log( sprintf( '%-15s %s', 'Engines:', $engines ? implode( ', ', $engines ) : '—' ) );
	}
}
