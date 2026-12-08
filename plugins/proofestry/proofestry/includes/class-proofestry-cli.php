<?php
/**
 * WP-CLI commands: `wp proofestry usage`, `status`, `bulk`, `queue`, `report`. Loaded only under WP-CLI.
 *
 * @package Proofestry
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Work with Proofestry from the command line: process the media library in bulk, run the background queue, and export the compliance report.
 */
class Proofestry_CLI {

	/**
	 * Show the plan and the units left.
	 *
	 * ## EXAMPLES
	 *
	 *     wp proofestry usage
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function usage( $args, $assoc_args ) {
		unset( $args, $assoc_args );
		$u = ( new Proofestry_Client( Proofestry_Settings::key() ) )->usage();
		if ( is_wp_error( $u ) ) {
			WP_CLI::error( $u->get_error_message() );
		}
		WP_CLI::line(
			sprintf(
				'Plan %s, %s. Units left %d, refilling at %d a minute.',
				isset( $u['tier'] ) ? $u['tier'] : '?',
				isset( $u['status'] ) ? $u['status'] : '?',
				isset( $u['bucket']['remaining'] ) ? (int) $u['bucket']['remaining'] : 0,
				isset( $u['limits']['units_per_min'] ) ? (int) $u['limits']['units_per_min'] : 0
			)
		);
	}

	/**
	 * Show what Proofestry recorded for one attachment.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Attachment id.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		unset( $assoc_args );
		$lines = ( new Proofestry_Media() )->status_lines( (int) $args[0] );
		WP_CLI::line( $lines ? implode( "\n", $lines ) : 'Nothing recorded.' );
	}

	/**
	 * Queue work for the existing media library. Files already processed are skipped.
	 *
	 * ## OPTIONS
	 *
	 * <kind>
	 * : What to do: clean, privacy, provenance, scan_file, redactions or timestamp.
	 *
	 * [--scope=<scope>]
	 * : all (default) or products (WooCommerce product images).
	 *
	 * [--limit=<n>]
	 * : At most this many files (default 1000).
	 *
	 * [--run]
	 * : Also work the queue off now, in this process, until it is empty.
	 *
	 * ## EXAMPLES
	 *
	 *     wp proofestry bulk clean --limit=500 --run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function bulk( $args, $assoc_args ) {
		$kind = $args[0];
		if ( ! isset( Proofestry_Tools::BULK[ $kind ] ) ) {
			WP_CLI::error( 'Kinds: ' . implode( ', ', array_keys( Proofestry_Tools::BULK ) ) );
		}
		$n = Proofestry_Tools::enqueue_bulk( $kind, isset( $assoc_args['scope'] ) && 'products' === $assoc_args['scope'] ? 'products' : 'all', isset( $assoc_args['limit'] ) ? (int) $assoc_args['limit'] : 1000 );
		WP_CLI::success( $n . ' queued.' );
		if ( $n && ! empty( $assoc_args['run'] ) ) {
			$this->run_queue();
		}
	}

	/**
	 * Work with the background queue.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : status, run (work it off now) or clear.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function queue( $args, $assoc_args ) {
		unset( $assoc_args );
		switch ( $args[0] ) {
			case 'status':
				$s = Proofestry_Queue::summary();
				WP_CLI::line( $s['total'] . ' waiting. ' . wp_json_encode( $s['by_kind'] ) );
				break;
			case 'run':
				$this->run_queue();
				break;
			case 'clear':
				WP_CLI::success( Proofestry_Queue::clear() . ' removed.' );
				break;
			default:
				WP_CLI::error( 'Actions: status, run, clear.' );
		}
	}

	/**
	 * @return void
	 */
	private function run_queue() {
		$totals = Proofestry_Queue::run_all(
			1800,
			static function ( $r, $left ) {
				WP_CLI::line( sprintf( 'done %d, failed %d, skipped %d, %d left in the queue', $r['done'], $r['failed'], $r['skipped'], $left ) );
			}
		);
		WP_CLI::success( sprintf( 'Finished: %d done, %d failed, %d skipped.', $totals['done'], $totals['failed'], $totals['skipped'] ) );
	}

	/**
	 * Export the compliance report (every image marked through this site) as CSV. Each page of 5,000 images uses 170 units.
	 *
	 * ## OPTIONS
	 *
	 * [--file=<path>]
	 * : Write to this file instead of standard output.
	 *
	 * [--max-pages=<n>]
	 * : Stop after this many pages (default 200).
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function report( $args, $assoc_args ) {
		unset( $args );
		$rows = Proofestry_Tools::report_rows( new Proofestry_Client( Proofestry_Settings::key() ), isset( $assoc_args['max-pages'] ) ? max( 1, (int) $assoc_args['max-pages'] ) : 200 );
		if ( is_wp_error( $rows ) ) {
			WP_CLI::error( $rows->get_error_message() );
		}
		$csv = Proofestry_Tools::csv( $rows );
		if ( ! empty( $assoc_args['file'] ) ) {
			if ( false === file_put_contents( $assoc_args['file'], $csv ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				WP_CLI::error( 'Could not write the file.' );
			}
			WP_CLI::success( ( count( $rows ) - 1 ) . ' images written.' );
			return;
		}
		WP_CLI::line( rtrim( $csv ) );
	}
}
